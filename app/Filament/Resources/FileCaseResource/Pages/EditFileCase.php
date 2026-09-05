<?php

namespace App\Filament\Resources\FileCaseResource\Pages;

use App\Filament\Resources\FileCaseResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditFileCase extends EditRecord
{
    protected static string $resource = FileCaseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->visible(fn () => auth()->user()->hasEffectivePermission('settings.manage')),
        ];
    }
}
