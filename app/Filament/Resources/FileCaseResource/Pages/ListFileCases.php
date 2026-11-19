<?php

namespace App\Filament\Resources\FileCaseResource\Pages;

use App\Filament\Resources\FileCaseResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListFileCases extends ListRecords
{
    protected static string $resource = FileCaseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    /**
     * Status tabs. Each tab's badge is counted from the same scoped query
     * the table uses, so the number on the tab always equals the rows shown
     * (and matches the dashboard tiles that link here via ?activeTab=...).
     */
    public function getTabs(): array
    {
        $tabs = [
            'all' => ['All', null, fn (Builder $query) => $query],
            'active' => ['Active', 'primary', fn (Builder $query) => $query->active()],
            'new' => ['New', 'gray', fn (Builder $query) => $query->where('status', 'New')],
            'on_track' => ['On Track', 'info', fn (Builder $query) => $query->where('status', 'On Track')],
            'pending_approval' => ['Pending Approval', 'warning', fn (Builder $query) => $query->where('status', 'Pending Approval')],
            'pending_clarification' => ['Pending Clarification', 'danger', fn (Builder $query) => $query->where('status', 'Pending Clarification')],
            'completed' => ['Completed', 'success', fn (Builder $query) => $query->where('status', 'Completed')],
        ];

        $base = FileCaseResource::getEloquentQuery();

        return collect($tabs)->map(function (array $config) use ($base) {
            [$label, $color, $scope] = $config;

            return Tab::make($label)
                ->modifyQueryUsing($scope)
                ->badge($scope(clone $base)->count())
                ->badgeColor($color ?? 'gray');
        })->all();
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'all';
    }
}
