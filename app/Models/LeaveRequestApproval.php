<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role;

/** One level of a request's approval chain (snapshotted from the rule at submission). */
class LeaveRequestApproval extends Model
{
    protected $fillable = [
        'leave_request_id', 'level', 'approver_type', 'approver_role_id', 'approver_user_id',
        'status', 'acted_by', 'comment', 'was_override', 'acted_at',
    ];

    protected function casts(): array
    {
        return ['acted_at' => 'datetime', 'was_override' => 'boolean'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(LeaveRequest::class, 'leave_request_id');
    }

    public function approverRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'approver_role_id');
    }

    public function approverUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_user_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acted_by');
    }

    /** e.g. "Reporting manager (Kavya Manager)", "Role: manager", "Adv. Priya Mehta". */
    public function approverLabel(): string
    {
        return match ($this->approver_type) {
            'reporting_manager' => 'Reporting manager'.($this->request?->user?->manager ? ' ('.$this->request->user->manager->name.')' : ''),
            'role' => 'Any '.str_replace('_', ' ', $this->approverRole?->name ?? 'role'),
            'user' => $this->approverUser?->name ?? 'Removed user',
            'fallback_admin' => 'Administrator',
        };
    }
}
