<?php

namespace App\Filament\Resources\LeaveApprovalRuleResource\Pages;

use App\Filament\Resources\LeaveApprovalRuleResource;
use Filament\Resources\Pages\EditRecord;

class EditLeaveApprovalRule extends EditRecord
{
    protected static string $resource = LeaveApprovalRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [\Filament\Actions\DeleteAction::make()];
    }
}
