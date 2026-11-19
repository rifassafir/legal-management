<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stamps created_by / updated_by from the authenticated user on every save,
 * no matter which screen, API endpoint, or service made the change. This is
 * the "Updated by" half of the audit trail; the full change history lives in
 * the activity log (spatie/laravel-activitylog).
 */
trait TracksUserStamps
{
    public static function bootTracksUserStamps(): void
    {
        static::creating(function ($model) {
            if (! auth()->check()) {
                return;
            }

            if (empty($model->created_by)) {
                $model->created_by = auth()->id();
            }

            $model->updated_by = auth()->id();
        });

        static::updating(function ($model) {
            if (auth()->check()) {
                $model->updated_by = auth()->id();
            }
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
