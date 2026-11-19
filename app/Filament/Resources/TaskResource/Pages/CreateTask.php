<?php

namespace App\Filament\Resources\TaskResource\Pages;

use App\Filament\Resources\TaskResource;
use App\Models\FileCase;
use Filament\Resources\Pages\CreateRecord;

class CreateTask extends CreateRecord
{
    protected static string $resource = TaskResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $user = auth()->user();

        // Strict assignment: without tasks.assign a task is always yours,
        // whatever the request contains.
        if (! $user->canAssignTasks() || blank($data['assignee_id'] ?? null)) {
            $data['assignee_id'] = $user->id;
        }

        if (! empty($data['file_case_id']) && empty($data['workflow_stage_id'])) {
            $data['workflow_stage_id'] = FileCase::whereKey($data['file_case_id'])->value('current_stage_id');
        }

        $data['created_by'] = $user->id;

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
