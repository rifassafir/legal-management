<?php

namespace App\Policies;

use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\LeaveService;

/** Requests are never edited or deleted — they're approved, rejected or cancelled (all logged). */
class LeaveRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->roles()->where('name', '!=', 'client')->exists();
    }

    public function view(User $user, LeaveRequest $leave): bool
    {
        if ($leave->user_id === $user->id || $leave->approvals()->where('acted_by', $user->id)->exists()) {
            return true;
        }

        if ($user->hasEffectivePermission('staff.manage')) {
            return ! $user->isScoped() || in_array($leave->user->branch_id, $user->scopedBranchIds(), true);
        }

        return app(LeaveService::class)->canAct($user, $leave);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, LeaveRequest $leave): bool
    {
        return false;
    }

    public function delete(User $user, LeaveRequest $leave): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
