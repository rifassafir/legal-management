<?php

namespace App\Filament\Resources\TaskResource\Pages;

use App\Filament\Resources\TaskResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/** The "main task page" linked from the task popup, notifications and the file's Tasks tab. */
class ViewTask extends ViewRecord
{
    protected static string $resource = TaskResource::class;

    protected function getHeaderActions(): array
    {
        return [EditAction::make()];
    }
}
