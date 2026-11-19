<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, LogsActivity, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'branch_id',
        'reports_to_id',
        'status',
    ];

    // Not mass-assignable on purpose: only set by the login listener and
    // the password-change hook, never from a form.
    // last_login_at, last_login_ip, password_changed_at

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'tour_state' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Every password change — self-service or an admin reset — is
        // timestamped and written to the audit log under whoever made it.
        // The password itself is never logged.
        static::updating(function (User $user) {
            if ($user->isDirty('password')) {
                $user->password_changed_at = now();
            }
        });

        static::updated(function (User $user) {
            if ($user->wasChanged('password')) {
                activity('security')
                    ->performedOn($user)
                    ->causedBy(auth()->user())
                    ->event('password_changed')
                    ->withProperties(['ip' => request()?->ip()])
                    ->log(auth()->id() === $user->id ? 'Changed own password' : 'Password reset by administrator');
            }
        });
    }

    /**
     * Audit account changes but never credentials: password and
     * remember_token are deliberately absent from this list.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'phone', 'status', 'branch_id', 'reports_to_id'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('user');
    }

    public function hasSeenTour(string $tour): bool
    {
        return isset(($this->tour_state ?? [])[$tour]);
    }

    /** Record a tour as completed or dismissed (no audit entry — it's a UI preference). */
    public function markTour(string $tour, string $status): void
    {
        $state = $this->tour_state ?? [];
        $state[$tour] = ['status' => $status, 'at' => now()->toIso8601String()];
        $this->forceFill(['tour_state' => $state])->saveQuietly();
    }

    /** Super admin = the system "admin" role. */
    public function isSuperAdmin(): bool
    {
        return $this->hasRole('admin');
    }

    public function canAssignTasks(): bool
    {
        return $this->hasEffectivePermission('tasks.assign');
    }

    /** Anyone with a role other than "client" counts as staff. */
    public function scopeStaff($query)
    {
        return $query->whereHas('roles', fn ($q) => $q->where('name', '!=', 'client'));
    }

    public function assignedTasks(): HasMany
    {
        return $this->hasMany(Task::class, 'assignee_id');
    }

    /** Live database sessions for this user (SESSION_DRIVER=database). */
    public function activeSessions()
    {
        return DB::table(config('session.table', 'sessions'))
            ->where('user_id', $this->id)
            ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime', 120))->getTimestamp())
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity']);
    }

    /** Sign the user out everywhere by deleting their database sessions and API tokens. */
    public function terminateAllSessions(): int
    {
        $count = DB::table(config('session.table', 'sessions'))->where('user_id', $this->id)->delete();
        // Sanctum's personal_access_tokens migration may not be installed.
        if (\Illuminate\Support\Facades\Schema::hasTable('personal_access_tokens')) {
            $this->tokens()->delete();
        }

        return $count;
    }

    /**
     * Only active users with a role may log into the Filament admin panel.
     * Sub-admins and staff share the same panel; the sidebar and every
     * resource query are then filtered dynamically by their permissions
     * and scope (see BaseResource::getEloquentQuery()).
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->status === 'active' && $this->roles()->exists();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reports_to_id');
    }

    public function directReports(): HasMany
    {
        return $this->hasMany(User::class, 'reports_to_id');
    }

    public function scopes(): HasMany
    {
        return $this->hasMany(SubAdminScope::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(StaffAttendance::class);
    }

    public function permissionOverrides(): HasMany
    {
        return $this->hasMany(UserPermissionOverride::class);
    }

    /**
     * Final permission check: role-derived permission (Spatie) with an
     * explicit per-user override on top. Overrides let an admin grant or
     * revoke a single permission for one person without inventing a new role.
     */
    public function hasEffectivePermission(string $permission): bool
    {
        $override = $this->permissionOverrides()->where('permission_name', $permission)->first();
        if ($override) {
            return $override->allow;
        }

        return $this->can($permission);
    }

    /**
     * Whether this user is scoped (a delegated sub-admin) rather than
     * having org-wide visibility.
     */
    public function isScoped(): bool
    {
        return $this->scopes()->exists() && ! $this->hasRole('admin');
    }

    public function scopedBranchIds(): array
    {
        return $this->scopes()
            ->where('scope_type', 'branch')
            ->pluck('scope_value')
            ->map(fn ($v) => (int) $v)
            ->all();
    }
}
