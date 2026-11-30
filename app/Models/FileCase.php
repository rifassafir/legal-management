<?php

namespace App\Models;

use App\Models\Concerns\TracksUserStamps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class FileCase extends Model
{
    use LogsActivity, TracksUserStamps;

    public const STATUSES = [
        'New' => 'New',
        'On Track' => 'On Track',
        'Pending Approval' => 'Pending Approval',
        'Pending Clarification' => 'Pending Clarification',
        'Under Review' => 'Under Review',
        'Completed' => 'Completed',
    ];

    protected $fillable = [
        'case_no', 'branch_id', 'client_id', 'workflow_template_id', 'current_stage_id',
        'property_type', 'loan_type', 'sourcing_channel', 'sourced_by',
        'property_address', 'district', 'pincode', 'bank_name', 'loan_amount',
        'priority', 'status', 'advocate_id', 'paralegal_id', 'case_worker_id', 'created_by', 'updated_by', 'front_desk_user_id',
        'notes', 'stage_entered_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'loan_amount' => 'decimal:2',
            'stage_entered_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Tell people when they're put on a file (at creation or later).
        static::created(function (FileCase $file) {
            \App\Services\Notifier::fileAssigned($file, $file->advocate, 'advocate');
            \App\Services\Notifier::fileAssigned($file, $file->paralegal, 'paralegal');
            \App\Services\Notifier::fileAssigned($file, $file->caseWorker, 'case worker');
        });

        static::updated(function (FileCase $file) {
            if ($file->wasChanged('advocate_id')) {
                \App\Services\Notifier::fileAssigned($file, $file->advocate()->first(), 'advocate');
            }
            if ($file->wasChanged('case_worker_id')) {
                \App\Services\Notifier::fileAssigned($file, $file->caseWorker()->first(), 'case worker');
            }
            if ($file->wasChanged('paralegal_id')) {
                \App\Services\Notifier::fileAssigned($file, $file->paralegal()->first(), 'paralegal');
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'status', 'current_stage_id', 'priority', 'advocate_id', 'paralegal_id', 'case_worker_id', 'client_id',
                'property_type', 'loan_type', 'sourcing_channel', 'sourced_by', 'property_address',
                'district', 'pincode', 'bank_name', 'loan_amount', 'notes',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('file_case');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(WorkflowTemplate::class, 'workflow_template_id');
    }

    public function currentStage(): BelongsTo
    {
        return $this->belongsTo(WorkflowStage::class, 'current_stage_id');
    }

    public function advocate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'advocate_id');
    }

    public function paralegal(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paralegal_id');
    }

    /** Owner of the file and the client's immediate point of contact. */
    public function caseWorker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'case_worker_id');
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TaskTimeEntry::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(FileDocument::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(FileApproval::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function stageHistory(): HasMany
    {
        return $this->hasMany(FileStageHistory::class)->orderByDesc('entered_at');
    }

    public function frontDeskUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'front_desk_user_id');
    }

    /**
     * Total hands-on minutes across the file's entire life so far — the
     * "how many hours are spent on each file" metric from the client brief.
     */
    public function totalMinutesSpent(): int
    {
        return $this->stageHistory()
            ->get()
            ->sum(fn (FileStageHistory $h) => $h->duration_minutes ?? $h->entered_at->diffInMinutes(now()));
    }

    public function slaBreaches(): HasMany
    {
        return $this->hasMany(StageSlaBreach::class);
    }

    /** Files still moving through the workflow. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', '!=', 'Completed');
    }

    /** Files with an unresolved SLA breach — same definition the dashboard counts. */
    public function scopeSlaBreached(Builder $query): Builder
    {
        return $query->whereHas('slaBreaches', fn (Builder $q) => $q->where('resolved', false));
    }

    public function scopeCompletedThisMonth(Builder $query): Builder
    {
        return $query->where('status', 'Completed')
            ->whereBetween('completed_at', [now()->startOfMonth(), now()->endOfMonth()]);
    }

    /** Files where the given user is the advocate, paralegal or case worker. */
    public function scopeAssignedTo(Builder $query, int $userId): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('advocate_id', $userId)
            ->orWhere('paralegal_id', $userId)
            ->orWhere('case_worker_id', $userId));
    }

    /**
     * Collision-safe case number: based on the highest existing sequence for
     * the year rather than a row count, so deleting a file can never cause
     * the next one to reuse an existing (unique) number.
     */
    public static function nextCaseNumber(): string
    {
        $prefix = 'LXT-'.now()->format('Y').'-';
        $last = static::where('case_no', 'like', $prefix.'%')->orderByDesc('case_no')->value('case_no');
        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    public function pendingApproval(): ?FileApproval
    {
        return $this->approvals()->where('decision', 'pending')->latest()->first();
    }
}
