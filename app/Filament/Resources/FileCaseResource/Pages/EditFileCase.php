<?php

namespace App\Filament\Resources\FileCaseResource\Pages;

use App\Filament\Resources\FileCaseResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditFileCase extends EditRecord
{
    protected static string $resource = FileCaseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make()->visible(fn () => auth()->user()->hasEffectivePermission('settings.manage')),
        ];
    }

    /**
     * The template is locked on edit; never let a crafted request change it
     * (it would orphan current_stage_id from its workflow).
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        unset($data['workflow_template_id'], $data['case_no'], $data['current_stage_id'], $data['status']);

        if (! FileCaseResource::canReassignCaseWorker()) {
            unset($data['case_worker_id']);
        }

        return $data;
    }

    /** After saving, land on the freshly-loaded record so the saved values are what you see. */
    protected function getRedirectUrl(): ?string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
