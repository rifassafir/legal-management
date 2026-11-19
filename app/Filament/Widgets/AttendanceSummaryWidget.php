<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\StaffAttendanceResource;
use App\Models\StaffAttendance;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;

/** Office-wide attendance for today — managers only; each tile opens the matching records. */
class AttendanceSummaryWidget extends BaseWidget
{
    protected static bool $isLazy = false;

    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        return auth()->user()?->hasEffectivePermission('staff.manage') ?? false;
    }

    protected function getStats(): array
    {
        $user = auth()->user();
        $today = Carbon::today()->toDateString();

        $staff = User::staff()->where('status', 'active')
            ->when($user->isScoped(), fn ($q) => $q->whereIn('branch_id', $user->scopedBranchIds()));
        $staffIds = (clone $staff)->pluck('id');

        $todayRows = StaffAttendance::whereDate('work_date', $today)->whereIn('user_id', $staffIds);
        $presentToday = (clone $todayRows)->whereIn('status', ['present', 'late'])->count();
        $lateToday = (clone $todayRows)->where('status', 'late')->count();
        $onBreak = (clone $todayRows)->whereNull('clock_out')
            ->whereHas('breaks', fn ($q) => $q->whereNull('ended_at'))->count();

        $onLeave = (clone $todayRows)->where('status', 'on_leave')->whereNull('clock_in')->with('user')->get()->pluck('user.name');

        // Approved leave isn't "absent": only people with no row at all.
        $absent = (clone $staff)->whereDoesntHave('attendances', fn ($q) => $q->whereDate('work_date', $today))->pluck('name');

        $dateFilter = ['work_date' => ['from' => $today, 'until' => $today]];
        $url = fn (array $filters) => StaffAttendanceResource::getUrl('index', ['tableFilters' => $filters]);

        return [
            Stat::make('Present Today', $presentToday)->color('success')->icon('heroicon-o-user-plus')
                ->description($onBreak ? "{$onBreak} on break now" : 'Clocked in today')
                ->url($url($dateFilter)),
            Stat::make('Late Today', $lateToday)->color('warning')->icon('heroicon-o-clock')
                ->description('After '.substr(StaffAttendance::LATE_AFTER, 0, 5))
                ->url($url($dateFilter + ['status' => ['value' => 'late']])),
            Stat::make('On Leave', $onLeave->count())->color('info')->icon('heroicon-o-calendar-days')
                ->description($onLeave->isEmpty() ? 'Nobody on approved leave' : $onLeave->take(3)->implode(', ').($onLeave->count() > 3 ? ' +'.($onLeave->count() - 3).' more' : ''))
                ->url(\App\Filament\Resources\LeaveRequestResource::getUrl('index', ['activeTab' => 'on_leave_today'])),
            Stat::make('Not Clocked In', $absent->count())->color('danger')->icon('heroicon-o-user-minus')
                ->description($absent->isEmpty() ? 'Everyone is in' : $absent->take(3)->implode(', ').($absent->count() > 3 ? ' +'.($absent->count() - 3).' more' : '')),
        ];
    }
}
