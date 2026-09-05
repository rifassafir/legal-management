<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class FileCase extends Model
{
    use LogsActivity;

    protected $fillable = [
        'case_no', 'branch_id', 'client_id', 'workflow_template_id', 'current_stage_id',
        'property_type', 'loan_type', 'sourcing_channel', 'sourced_by',
        'property_address', 'district', 'pincode', 'bank_name', 'loan_amount',
        'priority', 'status', 'advocate_id', 'paralegal_id', 'created_by', 'front_desk_user_id',
        'notes', 'stage_entered_at',
    ];

    protected function casts(): array
    {
        return [
            'loan_amount' => 'decimal:2',
            'stage_entered_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'current_stage_id', 'priority', 'advocate_id', 'notes'])
            ->logOnlyDirty()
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

    public function pendingApproval(): ?FileApproval
    {
        return $this->approvals()->where('decision', 'pending')->latest()->first();
    }
}
