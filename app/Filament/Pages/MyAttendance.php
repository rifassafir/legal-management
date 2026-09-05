<?php

namespace App\Filament\Pages;

use App\Models\StaffAttendance;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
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
    protected static ?string $navigationIcon = 'heroicon-o-finger-print';

    protected static ?string $navigationGroup = 'People';

    protected static ?string $navigationLabel = 'My Attendance';

    protected static string $view = 'filament.pages.my-attendance';

    public ?StaffAttendance $today = null;

    public string $workMode = 'office';

    public function mount(): void
    {
        $this->reloadToday();

        if ($this->today->work_mode) {
            $this->workMode = $this->today->work_mode;
        }
    }

    public function hydrate(): void
    {
        if ($this->today?->exists && Schema::hasTable('staff_attendance_breaks')) {
            $this->today->load('breaks');
        }
    }

    protected function reloadToday(): void
    {
        $query = StaffAttendance::query();

        if (Schema::hasTable('staff_attendance_breaks')) {
            $query->with('breaks');
        }

        $this->today = $query->firstOrNew([
            'user_id' => auth()->id(),
            'work_date' => Carbon::today()->toDateString(),
        ]);
    }

    public function clockIn(?float $lat = null, ?float $lng = null): void
    {
        if (! $this->today->exists) {
            $this->today->user_id = auth()->id();
            $this->today->work_date = Carbon::today()->toDateString();
        }

        if ($this->today->clock_in && ! $this->today->clock_out) {
            Notification::make()->title('Already clocked in')->warning()->send();

            return;
        }

        $label = match ($this->workMode) {
            'office' => auth()->user()->branch?->name ?? 'Office',
            'wfh' => 'Working from home',
            'field' => 'Field visit',
            default => null,
        };

        $this->today->markClockIn([
            'work_mode' => $this->workMode,
            'lat' => $lat,
            'lng' => $lng,
            'label' => $label,
        ]);

        $this->reloadToday();

        Notification::make()
            ->title($this->today->breaks->isNotEmpty() ? 'Back from break — welcome back' : 'Clocked in — have a good day!')
            ->success()
            ->send();
    }

    public function clockOut(?float $lat = null, ?float $lng = null): void
    {
        if (! $this->today->clock_in) {
            Notification::make()->title("You haven't clocked in yet")->warning()->send();

            return;
        }

        if ($this->today->clock_out) {
            Notification::make()->title('Already clocked out today')->warning()->send();

            return;
        }

        $this->today->markClockOut(['lat' => $lat, 'lng' => $lng]);
        $this->reloadToday();

        Notification::make()
            ->title('Clocked out')
            ->body("You worked {$this->today->worked_hours_label} today (breaks {$this->today->break_hours_label}).")
            ->success()
            ->send();
    }

    public function startBreak(): void
    {
        if (! $this->today->clock_in || $this->today->clock_out) {
            Notification::make()->title('Clock in first before taking a break')->warning()->send();

            return;
        }

        if ($this->today->openBreak()) {
            Notification::make()->title('You are already on a break')->warning()->send();

            return;
        }

        $this->today->startBreak();
        $this->reloadToday();

        Notification::make()->title('Break started')->success()->send();
    }

    public function endBreak(): void
    {
        if (! $this->today->openBreak()) {
            Notification::make()->title('No open break to end')->warning()->send();

            return;
        }

        $this->today->endOpenBreak();
        $this->reloadToday();

        Notification::make()
            ->title('Back from break')
            ->body("Breaks today: {$this->today->break_hours_label}")
            ->success()
            ->send();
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
