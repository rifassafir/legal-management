<?php

namespace App\Providers;

use App\Models\FileCase;
use App\Models\Task;
use App\Models\User;
use App\Policies\FileCasePolicy;
use App\Policies\TaskPolicy;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(FileCase::class, FileCasePolicy::class);
        Gate::policy(Task::class, TaskPolicy::class);
        Gate::policy(\App\Models\LeaveRequest::class, \App\Policies\LeaveRequestPolicy::class);

        $this->registerSecurityAuditListeners();

        // Behind a TLS-terminating proxy / load balancer, make every
        // generated link https when the app is configured for https.
        if ($this->app->isProduction() && str_starts_with((string) config('app.url'), 'https://')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }
    }

    /**
     * Sign-in history for the super-admin security view. Written straight to
     * the activity log (append-only from the UI — there is no edit/delete
     * screen for it anywhere in the panel).
     */
    protected function registerSecurityAuditListeners(): void
    {
        Event::listen(Login::class, function (Login $event) {
            if (! $event->user instanceof User) {
                return;
            }

            // Quiet save: these columns aren't audited fields and we don't
            // want a "user updated" entry on every login.
            $event->user->forceFill([
                'last_login_at' => now(),
                'last_login_ip' => request()?->ip(),
            ])->saveQuietly();

            activity('security')
                ->performedOn($event->user)
                ->causedBy($event->user)
                ->event('login')
                ->withProperties(['ip' => request()?->ip(), 'user_agent' => request()?->userAgent()])
                ->log('Signed in');
        });

        Event::listen(Logout::class, function (Logout $event) {
            if (! $event->user instanceof User) {
                return;
            }

            activity('security')
                ->performedOn($event->user)
                ->causedBy($event->user)
                ->event('logout')
                ->withProperties(['ip' => request()?->ip()])
                ->log('Signed out');
        });

        Event::listen(Failed::class, function (Failed $event) {
            $logger = activity('security')
                ->event('login_failed')
                ->withProperties([
                    'email' => $event->credentials['email'] ?? null,
                    'ip' => request()?->ip(),
                    'user_agent' => request()?->userAgent(),
                ]);

            if ($event->user instanceof User) {
                $logger->performedOn($event->user);
            }

            $logger->log('Failed sign-in attempt');
        });
    }
}
