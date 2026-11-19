<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role;

/** A role-wide or individual override of a leave type's yearly allowance. */
class LeaveEntitlement extends Model
{
    protected $fillable = ['leave_type_id', 'applies_to', 'role_id', 'user_id', 'days_per_year'];

    protected function casts(): array
    {
        return ['days_per_year' => 'float'];
    }

    protected static function booted(): void
    {
        // Keep exactly one target column set for the chosen mode.
        static::saving(function (LeaveEntitlement $e) {
            if ($e->applies_to === 'role') {
                $e->user_id = null;
            } else {
                $e->role_id = null;
            }
        });
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
