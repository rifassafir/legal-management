<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\AppointmentResource;
use App\Filament\Resources\FileCaseResource;
use App\Filament\Resources\TaskResource;
use App\Models\Appointment;
use App\Models\FileCase;
use App\Models\Task;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Every tile links to the list that produced its number. Counts are taken
 * from the same scoped queries (FileCaseResource::getEloquentQuery + the
 * model scopes) that the linked tab/filter applies, so the number on the
 * tile is the number of rows you land on.
 *
 * Managers / analysts get the office-wide picture; everyone else gets
 * their own workload.
 */
class DashboardStatsWidget extends BaseWidget
{
    // Filament's stat/chart widgets lazy-load via a follow-up AJAX call by
    // default. That second request can hit Livewire before the component's
    // snapshot is fully registered (auth/session timing), which surfaces as
    // "Public method [__lazyLoad] not found on component". Rendering these
    // eagerly with the rest of the page avoids the extra round-trip entirely.
    protected static bool $isLazy = false;

    protected static ?int $sort = -4;

    protected function getStats(): array
    {
        $user = auth()->user();

        return $user->hasEffectivePermission('staff.manage') || $user->hasEffectivePermission('analytics.view')
            ? $this->officeStats()
            : $this->personalStats();
    }

    protected function officeStats(): array
    {
        $files = fn () => FileCaseResource::getEloquentQuery();
        $registry = fn (string $tab, array $filters = []) => FileCaseResource::getUrl('index', array_filter([
            'activeTab' => $tab,
            'tableFilters' => $filters ?: null,
        ]));

        return [
            Stat::make('Active Case Files', $files()->active()->count())
                ->description('Currently in progress')
                ->descriptionIcon('heroicon-m-arrow-right')
                ->color('primary')
                ->icon('heroicon-o-folder-open')
                ->url($registry('active')),
            Stat::make('Awaiting Approval', $files()->where('status', 'Pending Approval')->count())
                ->description('Blocked on a decision')
                ->descriptionIcon('heroicon-m-arrow-right')
                ->color('warning')
                ->icon('heroicon-o-clock')
                ->url($registry('pending_approval')),
            Stat::make('SLA Breached', $files()->slaBreached()->count())
                ->description('Needs escalation')
                ->descriptionIcon('heroicon-m-arrow-right')
                ->color('danger')
                ->icon('heroicon-o-exclamation-triangle')
                ->url($registry('all', ['sla_breached' => ['isActive' => true]])),
            Stat::make('Completed (this month)', $files()->completedThisMonth()->count())
                ->description('Legal opinions issued')
                ->descriptionIcon('heroicon-m-arrow-right')
                ->color('success')
                ->icon('heroicon-o-check-circle')
                ->url($registry('completed', ['completed_this_month' => ['isActive' => true]])),
        ];
    }

    protected function personalStats(): array
    {
        $me = auth()->id();

        return [
            Stat::make('My Open Tasks', Task::where('assignee_id', $me)->open()->count())
                ->description('Pending + in progress')
                ->descriptionIcon('heroicon-m-arrow-right')
                ->color('primary')
                ->icon('heroicon-o-check-circle')
                ->url(TaskResource::getUrl('index', ['activeTab' => 'mine'])),
            Stat::make('My Overdue Tasks', Task::where('assignee_id', $me)->overdue()->count())
                ->description('Past due date')
                ->descriptionIcon('heroicon-m-arrow-right')
                ->color('danger')
                ->icon('heroicon-o-exclamation-triangle')
                ->url(TaskResource::getUrl('index', ['activeTab' => 'overdue'])),
            Stat::make('My Active Files', FileCaseResource::getEloquentQuery()->assignedTo($me)->active()->count())
                ->description('Where you are advocate / paralegal')
                ->descriptionIcon('heroicon-m-arrow-right')
                ->color('warning')
                ->icon('heroicon-o-folder-open')
                ->url(FileCaseResource::getUrl('index', ['activeTab' => 'active', 'tableFilters' => ['assigned_to_me' => ['isActive' => true]]])),
            Stat::make("Today's Appointments", Appointment::where('staff_id', $me)->whereDate('scheduled_at', today())->count())
                ->description('Assigned to you')
                ->descriptionIcon('heroicon-m-arrow-right')
                ->color('success')
                ->icon('heroicon-o-calendar-days')
                ->url(AppointmentResource::getUrl('index', ['activeTab' => 'today', 'tableFilters' => ['mine' => ['isActive' => true]]])),
        ];
    }
}
