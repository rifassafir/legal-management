<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Spatie\Permission\PermissionRegistrar;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make(), DeleteAction::make()];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Status changes are a super-admin action (logged via AccountSecurity).
        if (! auth()->user()->isSuperAdmin()) {
            unset($data['status']);
        }

        unset($data['password']);

        return $data;
    }

    protected function afterSave(): void
    {
        // Roles are synced through the relationship (not assignRole), so
        // flush Spatie's cache to make the change effective on every
        // session's very next request.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function getRedirectUrl(): ?string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
