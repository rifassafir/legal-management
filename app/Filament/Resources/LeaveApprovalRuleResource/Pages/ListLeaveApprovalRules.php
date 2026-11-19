<?php

namespace App\Filament\Resources\LeaveApprovalRuleResource\Pages;

use App\Filament\Resources\LeaveApprovalRuleResource;
use Filament\Resources\Pages\ListRecords;

class ListLeaveApprovalRules extends ListRecords
{
    protected static string $resource = LeaveApprovalRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [\Filament\Actions\CreateAction::make()];
    }
}
