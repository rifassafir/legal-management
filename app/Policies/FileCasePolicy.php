<?php

namespace App\Policies;

use App\Models\FileCase;
use App\Models\User;

/**
 * Every check here goes through the user's *effective* permission
 * (role-derived + per-user override), then — for scoped sub-admins —
 * confirms the file's branch is inside their delegated scope. This is the
 * enforcement point referenced throughout the architecture blueprint:
 * authorization never relies on the UI alone.
 */
class FileCasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasEffectivePermission('files.view');
    }

    public function view(User $user, FileCase $file): bool
    {
        return $user->hasEffectivePermission('files.view') && $this->inScope($user, $file);
    }

    public function create(User $user): bool
    {
        return $user->hasEffectivePermission('files.edit');
    }

    public function update(User $user, FileCase $file): bool
    {
        return $user->hasEffectivePermission('files.edit') && $this->inScope($user, $file);
    }

    public function delete(User $user, FileCase $file): bool
    {
        return $user->hasEffectivePermission('settings.manage');
    }

    public function approve(User $user, FileCase $file): bool
    {
        return $user->hasEffectivePermission('files.approve') && $this->inScope($user, $file);
    }

    protected function inScope(User $user, FileCase $file): bool
    {
        if (! $user->isScoped()) {
            return true;
        }

        return in_array($file->branch_id, $user->scopedBranchIds(), true);
    }
}
