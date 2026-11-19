<?php

namespace App\Filament\Resources\TaskResource\Pages;

use App\Filament\Resources\TaskResource;
use App\Models\Task;
use Filament\Actions\CreateAction;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListTasks extends ListRecords
{
    protected static string $resource = TaskResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }

    public function getTabs(): array
    {
        $me = auth()->id();
        $canAssign = auth()->user()->canAssignTasks();

        $tabs = [
            'mine' => ['My Open Tasks', 'primary', fn (Builder $query) => $query->where('assignee_id', $me)->open()],
            'overdue' => ['Overdue', 'danger', fn (Builder $query) => $query->overdue()],
        ];

        if ($canAssign) {
            $tabs['assigned_by_me'] = ['Assigned by Me', 'info', fn (Builder $query) => $query->where('assigned_by', $me)->where('assignee_id', '!=', $me)->open()];
            $tabs['team_open'] = ['All Open', 'warning', fn (Builder $query) => $query->open()];
            $tabs['unassigned'] = ['Unassigned', 'danger', fn (Builder $query) => $query->whereNull('assignee_id')];
        }

        $tabs['completed'] = ['Completed', 'success', fn (Builder $query) => $query->where('status', 'Completed')];
        $tabs['all'] = ['All', 'gray', fn (Builder $query) => $query];

        $base = TaskResource::getEloquentQuery();

        return collect($tabs)->map(function (array $config, string $key) use ($base) {
            [$label, $color, $scope] = $config;
            $count = $scope(clone $base)->count();

            return Tab::make($label)
                ->modifyQueryUsing($scope)
                ->badge(in_array($key, ['all', 'completed'], true) || $count > 0 ? $count : null)
                ->badgeColor($color);
        })->all();
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'mine';
    }
}
