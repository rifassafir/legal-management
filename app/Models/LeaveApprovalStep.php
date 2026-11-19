<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role;

class LeaveApprovalStep extends Model
{
    public const APPROVER_TYPES = [
        'reporting_manager' => 'Reporting manager (Reports To)',
        'role' => 'Anyone with a role',
        'user' => 'A specific person',
    ];

    protected $fillable = ['leave_approval_rule_id', 'level', 'approver_type', 'approver_role_id', 'approver_user_id'];

    public function rule(): BelongsTo
    {
        return $this->belongsTo(LeaveApprovalRule::class, 'leave_approval_rule_id');
    }

    public function approverRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'approver_role_id');
    }

    public function approverUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_user_id');
    }
}
