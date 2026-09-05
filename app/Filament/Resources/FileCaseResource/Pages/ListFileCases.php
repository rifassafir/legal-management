<?php

namespace App\Filament\Resources\FileCaseResource\Pages;

use App\Filament\Resources\FileCaseResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListFileCases extends ListRecords
{
    protected static string $resource = FileCaseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
