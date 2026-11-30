<?php

namespace App\Filament\Resources\LeaveRequestResource\Pages;

use App\Filament\Resources\LeaveRequestResource;
use App\Filament\Widgets\LeaveBalanceWidget;
use App\Models\LeaveRequest;
use Filament\Actions\CreateAction;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListLeaveRequests extends ListRecords
{
    protected static string $resource = LeaveRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Apply for leave')->icon('heroicon-o-plus')];
    }

    protected function getHeaderWidgets(): array
    {
        return [LeaveBalanceWidget::class];
    }

    public function getTabs(): array
    {
        $me = auth()->user();
        $base = LeaveRequestResource::getEloquentQuery();

        $tabs = [
            'awaiting' => ['Awaiting My Approval', 'warning', fn (Builder $query) => $query->awaitingActionBy($me)],
            'mine' => ['My Requests', 'primary', fn (Builder $query) => $query->where('user_id', $me->id)],
            'cancellations' => ['Cancellation Requests', 'warning', fn (Builder $query) => $query->whereNotNull('cancellation_requested_at')
                ->whereIn('status', ['pending', 'approved'])],
        ];

        if ($me->hasEffectivePermission('staff.manage')) {
            $tabs['team_pending'] = ['Team — Pending', 'warning', fn (Builder $query) => $query->where('status', 'pending')->where('user_id', '!=', $me->id)];
            $tabs['on_leave_today'] = ['On Leave Today', 'info', fn (Builder $query) => $query->where('status', 'approved')
                ->whereDate('start_date', '<=', today())->whereDate('end_date', '>=', today())];
        }

        $tabs['all'] = ['All', 'gray', fn (Builder $query) => $query];

        return collect($tabs)->map(function (array $c, string $key) use ($base) {
            $count = $c[2](clone $base)->count();

            return Tab::make($c[0])->modifyQueryUsing($c[2])
                ->badge($key === 'all' || $count > 0 ? $count : null)
                ->badgeColor($c[1]);
        })->all();
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return LeaveRequest::query()->awaitingActionBy(auth()->user())->exists() ? 'awaiting' : 'mine';
    }
}
