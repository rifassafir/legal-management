<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Super-admin account controls. Every action here:
 *  - is attributed to the acting admin in the activity log (never to the
 *    target user — there is deliberately no impersonation feature, so a
 *    user's own trail only ever contains what that user really did);
 *  - never records a password or token value;
 *  - leaves existing audit entries untouched.
 */
class AccountSecurity
{
    public function resetPassword(User $admin, User $target, string $newPassword, bool $signOutEverywhere = true, ?string $reason = null): void
    {
        $this->guard($admin, $target);

        // The User model's updated hook logs "Password reset by administrator"
        // with the admin as causer.
        $target->password = $newPassword;
        $target->save();

        if (filled($reason)) {
            $this->log($admin, $target, 'password_reset_reason', 'Password reset reason recorded', ['reason' => $reason]);
        }

        if ($signOutEverywhere) {
            $this->terminateSessions($admin, $target, 'Signed out after password reset');
        }
    }

    public function terminateSessions(User $admin, User $target, string $description = 'Signed out of all devices by administrator'): int
    {
        $this->guard($admin, $target, allowSelf: true);

        $count = $target->terminateAllSessions();

        $this->log($admin, $target, 'sessions_terminated', $description, ['sessions_ended' => $count]);

        return $count;
    }

    public function suspend(User $admin, User $target, string $reason): void
    {
        $this->guard($admin, $target);

        $target->update(['status' => 'suspended']);
        $target->terminateAllSessions();

        $this->log($admin, $target, 'account_suspended', 'Account suspended', ['reason' => $reason]);
    }

    public function reactivate(User $admin, User $target, ?string $reason = null): void
    {
        $this->guard($admin, $target);

        $target->update(['status' => 'active']);

        $this->log($admin, $target, 'account_reactivated', 'Account reactivated', array_filter(['reason' => $reason]));
    }

    protected function guard(User $admin, User $target, bool $allowSelf = false): void
    {
        if (! $admin->isSuperAdmin()) {
            throw ValidationException::withMessages(['user' => 'Only a super admin can do this.']);
        }

        if (! $allowSelf && $admin->is($target)) {
            throw ValidationException::withMessages(['user' => 'Use your own profile for your account — admins cannot lock themselves out here.']);
        }
    }

    protected function log(User $admin, User $target, string $event, string $description, array $properties = []): void
    {
        activity('security')
            ->performedOn($target)
            ->causedBy($admin)
            ->event($event)
            ->withProperties($properties + ['ip' => request()?->ip()])
            ->log($description);
    }
}
