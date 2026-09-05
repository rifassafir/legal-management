<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'branch_id',
        'reports_to_id',
        'status',
    ];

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
        ];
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
