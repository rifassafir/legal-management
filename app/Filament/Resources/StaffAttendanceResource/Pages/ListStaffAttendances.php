<?php

namespace App\Filament\Resources\StaffAttendanceResource\Pages;

use App\Filament\Resources\StaffAttendanceResource;
use App\Filament\Widgets\AttendanceSummaryWidget;
use Filament\Resources\Pages\ListRecords;

class ListStaffAttendances extends ListRecords
{
    protected static string $resource = StaffAttendanceResource::class;

    protected function getHeaderWidgets(): array
    {
        return [AttendanceSummaryWidget::class];
    }
}
