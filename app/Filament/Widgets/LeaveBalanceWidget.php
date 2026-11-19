<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\LeaveRequestResource;
use App\Services\LeaveService;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** "My leave balance" — one tile per active leave type, for the current year. */
class LeaveBalanceWidget extends BaseWidget
{
    protected static bool $isLazy = false;

    // Shown on the Leave Requests and My Attendance pages, not the dashboard.
    protected static bool $isDiscovered = false;

    protected function getHeading(): ?string
    {
        return 'My leave balance — '.now()->year;
    }

    protected function getStats(): array
    {
        $fmt = fn (?float $n) => LeaveRequestResource::fmt($n);

        return app(LeaveService::class)->balances(auth()->user())->map(function (array $b) use ($fmt) {
            $stat = $b['entitled'] === null
                ? Stat::make($b['type']->name, $fmt($b['used']).' taken')->description('Unpaid · no limit')
                : Stat::make($b['type']->name, $fmt($b['available']).' / '.$fmt($b['entitled']).' days left')
                    ->description($fmt($b['used']).' used · '.$fmt($b['pending']).' pending'
                        .($b['source'] !== 'default' ? ' · '.$b['source'].' allowance' : ''));

            return $stat->color($b['type']->color)->icon('heroicon-o-calendar-days')
                ->url(LeaveRequestResource::getUrl('create'));
        })->all();
    }
}
