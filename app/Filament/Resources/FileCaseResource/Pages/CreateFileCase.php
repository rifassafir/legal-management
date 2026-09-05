<?php

namespace App\Filament\Resources\FileCaseResource\Pages;

use App\Filament\Resources\FileCaseResource;
use App\Models\WorkflowTemplate;
use Filament\Resources\Pages\CreateRecord;

class CreateFileCase extends CreateRecord
{
    protected static string $resource = FileCaseResource::class;

    /**
     * Auto-generate the case number and drop the file onto the first stage
     * of whichever workflow template was selected — this is what makes the
     * "stage list" dynamic per case rather than a hardcoded starting point.
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['case_no'] = 'LXT-'.now()->format('Y').'-'.str_pad(
            (string) (\App\Models\FileCase::count() + 1), 4, '0', STR_PAD_LEFT
        );

        $template = WorkflowTemplate::findOrFail($data['workflow_template_id']);
        $data['current_stage_id'] = $template->firstStage()->id;
        $data['status'] = 'New';
        $data['branch_id'] = auth()->user()->branch_id;
        $data['created_by'] = auth()->id();
        $data['front_desk_user_id'] = auth()->id();
        $data['stage_entered_at'] = now();

        return $data;
    }

    protected function afterCreate(): void
    {
        app(\App\Services\WorkflowEngine::class)->openInitialStage($this->record, auth()->user());
    }
}
