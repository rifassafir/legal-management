<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HandlesAttendancePunches;
use App\Models\StaffAttendance;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Schema;

/**
 * Every staff member's personal punch clock. Work mode (Office / WFH /
 * Field) is chosen at clock-in; browser geolocation is captured for both
 * clock-in and clock-out (see the Blade view's Alpine.js handlers) and
 * stored so Admin > Staff Attendance can show where someone actually
 * punched in from, not just that they did.
 */
class MyAttendance extends Page
{
    use HandlesAttendancePunches;

    protected static ?string $navigationIcon = 'heroicon-o-finger-print';

    protected static ?string $navigationGroup = 'People';

    protected static ?string $navigationLabel = 'My Attendance';

    protected static string $view = 'filament.pages.my-attendance';

    protected function getHeaderWidgets(): array
    {
        return [\App\Filament\Widgets\LeaveBalanceWidget::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('apply_leave')->label('Apply for leave')->icon('heroicon-o-calendar-days')
                ->url(\App\Filament\Resources\LeaveRequestResource::getUrl('create')),
            \Filament\Actions\Action::make('my_leave')->label('My leave requests')->color('gray')
                ->url(\App\Filament\Resources\LeaveRequestResource::getUrl('index', ['activeTab' => 'mine'])),
        ];
    }

    public function mount(): void
    {
        $this->bootAttendance();
    }

    public function recentHistory()
    {
        return StaffAttendance::query()
            ->when(Schema::hasTable('staff_attendance_breaks'), fn ($q) => $q->with('breaks'))
            ->where('user_id', auth()->id())
            ->orderByDesc('work_date')
            ->limit(14)
            ->get();
    }
}
