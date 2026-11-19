<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\HandlesAttendancePunches;
use Filament\Widgets\Widget;

/**
 * Personal punch clock on the dashboard: clock in (with work mode), start /
 * end a break, clock out. Same logic and records as the My Attendance page.
 */
class AttendanceClockWidget extends Widget
{
    use HandlesAttendancePunches;

    protected static string $view = 'filament.widgets.attendance-clock';

    protected static ?int $sort = -3;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 1;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->roles()->where('name', '!=', 'client')->exists();
    }

    public function mount(): void
    {
        $this->bootAttendance();
    }
}
