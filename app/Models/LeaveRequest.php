<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class LeaveRequest extends Model
{
    use LogsActivity;

    public const PORTIONS = ['full' => 'Full day(s)', 'first_half' => 'First half', 'second_half' => 'Second half'];

    public const STATUSES = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'];

    protected $fillable = [
        'user_id', 'leave_type_id', 'start_date', 'end_date', 'day_portion', 'days', 'reason',
        'status', 'current_level', 'leave_approval_rule_id', 'decided_at', 'cancelled_by',
        'cancellation_requested_at', 'cancellation_reason',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'days' => 'float',
            'decided_at' => 'datetime',
            'cancellation_requested_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['leave_type_id', 'start_date', 'end_date', 'day_portion', 'days', 'reason', 'status', 'current_level'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('leave');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(LeaveApprovalRule::class, 'leave_approval_rule_id');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(LeaveRequestApproval::class)->orderBy('level');
    }

    public function currentApproval(): ?LeaveRequestApproval
    {
        return $this->approvals()->where('status', 'pending')->first();
    }

    /** Pending requests whose current level is waiting on $user. */
    public function scopeAwaitingActionBy(Builder $query, User $user): Builder
    {
        return app(\App\Services\LeaveService::class)->applyAwaitingActionBy($query, $user);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', ['pending', 'approved']);
    }

    public function scopeOverlapping(Builder $query, string $start, string $end): Builder
    {
        return $query->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start);
    }

    public function periodLabel(): string
    {
        $range = $this->start_date->equalTo($this->end_date)
            ? $this->start_date->format('d M Y')
            : $this->start_date->format('d M').' – '.$this->end_date->format('d M Y');

        return $range.($this->day_portion !== 'full' ? ' ('.self::PORTIONS[$this->day_portion].')' : '');
    }
}
