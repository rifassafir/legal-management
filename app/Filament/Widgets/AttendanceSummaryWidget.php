<?php

namespace App\Filament\Widgets;

use App\Models\StaffAttendance;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;

class AttendanceSummaryWidget extends BaseWidget
{
    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        $today = Carbon::today();
        $totalStaff = User::whereHas('roles', fn ($q) => $q->whereNotIn('name', ['client']))->count();
        $presentToday = StaffAttendance::whereDate('work_date', $today)->whereIn('status', ['present', 'late'])->count();
        $lateToday = StaffAttendance::whereDate('work_date', $today)->where('status', 'late')->count();
        $absentToday = max($totalStaff - $presentToday, 0);

        return [
            Stat::make('Present Today', $presentToday)->color('success')->icon('heroicon-o-user-plus'),
            Stat::make('Late Today', $lateToday)->color('warning')->icon('heroicon-o-clock'),
            Stat::make('Absent Today', $absentToday)->color('danger')->icon('heroicon-o-user-minus'),
        ];
    }
}
