<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeaveType extends Model
{
    protected $fillable = [
        'name', 'code', 'color', 'default_days_per_year', 'is_paid', 'allow_half_day', 'requires_reason', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'default_days_per_year' => 'float',
            'is_paid' => 'boolean',
            'allow_half_day' => 'boolean',
            'requires_reason' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function entitlements(): HasMany
    {
        return $this->hasMany(LeaveEntitlement::class);
    }

    public function requests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }
}
