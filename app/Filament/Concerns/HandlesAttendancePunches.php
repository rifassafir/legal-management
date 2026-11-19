<?php

namespace App\Filament\Concerns;

use App\Models\StaffAttendance;
use Filament\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Clock-in / break / clock-out behaviour shared by the My Attendance page
 * and the dashboard attendance widget, so both always behave identically.
 */
trait HandlesAttendancePunches
{
    public ?StaffAttendance $today = null;

    public string $workMode = 'office';

    protected function bootAttendance(): void
    {
        $this->reloadToday();

        if ($this->today->work_mode) {
            $this->workMode = $this->today->work_mode;
        }
    }

    public function hydrateHandlesAttendancePunches(): void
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

    public function setWorkMode(string $mode): void
    {
        if (in_array($mode, ['office', 'wfh', 'field'], true)) {
            $this->workMode = $mode;
        }
    }

    public function clockIn(?float $lat = null, ?float $lng = null): void
    {
        $this->reloadToday();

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
        $this->reloadToday();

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
        $this->reloadToday();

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
        $this->reloadToday();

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
}
