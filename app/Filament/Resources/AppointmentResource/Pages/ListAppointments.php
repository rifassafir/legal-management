<?php

namespace App\Filament\Resources\AppointmentResource\Pages;

use App\Filament\Resources\AppointmentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListAppointments extends ListRecords
{
    protected static string $resource = AppointmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New appointment')->modalWidth('3xl'),
        ];
    }

    public function getTabs(): array
    {
        $tabs = [
            'upcoming' => ['Upcoming', fn (Builder $query) => $query->where('status', 'scheduled')->where('scheduled_at', '>=', now()->startOfDay())],
            'today' => ['Today', fn (Builder $query) => $query->whereDate('scheduled_at', today())],
            'mine' => ['Mine', fn (Builder $query) => $query->where('staff_id', auth()->id())->where('status', 'scheduled')],
            'all' => ['All', fn (Builder $query) => $query],
        ];

        $base = AppointmentResource::getEloquentQuery();

        return collect($tabs)->map(fn (array $c) => Tab::make($c[0])
            ->modifyQueryUsing($c[1])
            ->badge($c[1](clone $base)->count()))->all();
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'upcoming';
    }
}
