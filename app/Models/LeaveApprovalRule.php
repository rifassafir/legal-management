<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Permission\Models\Role;

/**
 * Who approves leave for whom. A rule covers everyone, one role, or one
 * individual; its steps form an ordered approval chain. When several rules
 * match, the most specific wins: individual > role > everyone.
 */
class LeaveApprovalRule extends Model
{
    protected $fillable = ['name', 'applies_to', 'role_id', 'user_id', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (LeaveApprovalRule $rule) {
            if ($rule->applies_to !== 'role') {
                $rule->role_id = null;
            }
            if ($rule->applies_to !== 'user') {
                $rule->user_id = null;
            }
        });
    }

    public function steps(): HasMany
    {
        return $this->hasMany(LeaveApprovalStep::class)->orderBy('level');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function targetLabel(): string
    {
        return match ($this->applies_to) {
            'role' => 'Role: '.str_replace('_', ' ', $this->role?->name ?? '—'),
            'user' => 'Person: '.($this->user?->name ?? '—'),
            default => 'Everyone',
        };
    }
}
