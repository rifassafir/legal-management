<?php

namespace App\Filament\Widgets;

use App\Models\FileCase;
use App\Models\FileApproval;
use App\Models\StageSlaBreach;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class DashboardStatsWidget extends BaseWidget
{
    // Filament's stat/chart widgets lazy-load via a follow-up AJAX call by
    // default. That second request can hit Livewire before the component's
    // snapshot is fully registered (auth/session timing), which surfaces as
    // "Public method [__lazyLoad] not found on component". Rendering these
    // eagerly with the rest of the page avoids the extra round-trip entirely.
    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        $scoped = fn ($query) => auth()->user()->isScoped()
            ? $query->whereIn('branch_id', auth()->user()->scopedBranchIds())
            : $query;

        $active = $scoped(FileCase::query())->where('status', '!=', 'Completed')->count();
        $pendingApproval = FileApproval::where('decision', 'pending')->count();
        $breached = StageSlaBreach::where('resolved', false)->count();
        $completedThisMonth = $scoped(FileCase::query())
            ->where('status', 'Completed')
            ->whereMonth('updated_at', now()->month)
            ->count();

        return [
            Stat::make('Active Case Files', $active)
                ->description('Currently in progress')
                ->color('primary')
                ->icon('heroicon-o-folder-open'),
            Stat::make('Awaiting Approval', $pendingApproval)
                ->description('Blocked on a decision')
                ->color('warning')
                ->icon('heroicon-o-clock'),
            Stat::make('SLA Breached', $breached)
                ->description('Needs escalation')
                ->color('danger')
                ->icon('heroicon-o-exclamation-triangle'),
            Stat::make('Completed (this month)', $completedThisMonth)
                ->description('Legal opinions issued')
                ->color('success')
                ->icon('heroicon-o-check-circle'),
        ];
    }
}
