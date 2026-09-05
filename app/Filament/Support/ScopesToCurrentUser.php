<?php

namespace App\Filament\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Applied to any Filament Resource that must respect sub-admin scoping.
 * Admins (and any role without a sub_admin_scopes row) see everything;
 * a scoped sub-admin only ever sees rows inside their assigned branch(es).
 * This enforces the restriction at the query layer, not just in the UI.
 */
trait ScopesToCurrentUser
{
    protected static function scopeQueryToCurrentUser(Builder $query, string $branchColumn = 'branch_id'): Builder
    {
        $user = auth()->user();

        if (! $user || ! $user->isScoped()) {
            return $query;
        }

        return $query->whereIn($branchColumn, $user->scopedBranchIds());
    }
}
