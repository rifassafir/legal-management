<?php

namespace App\Filament\Resources\LeaveRequestResource\Pages;

use App\Filament\Resources\LeaveRequestResource;
use App\Models\User;
use App\Services\LeaveService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateLeaveRequest extends CreateRecord
{
    protected static string $resource = LeaveRequestResource::class;

    protected static ?string $title = 'Apply for leave';

    protected static bool $canCreateAnother = false;

    /** All rules (balance, overlap, routing) live in LeaveService::submit(). */
    protected function handleRecordCreation(array $data): Model
    {
        $me = auth()->user();
        $applicant = $me->hasEffectivePermission('staff.manage') && ! empty($data['user_id'])
            ? User::findOrFail($data['user_id'])
            : $me;

        try {
            return app(LeaveService::class)->submit($applicant, $data, $me);
        } catch (ValidationException $e) {
            // Map service errors onto the form fields.
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($messages, $field) => ["data.{$field}" => $messages])->all()
            );
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Leave request submitted';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
