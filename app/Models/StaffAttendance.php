<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StaffAttendance extends Model
{
    protected $fillable = [
        'user_id', 'work_date', 'work_mode', 'clock_in', 'clock_out',
        'clock_in_lat', 'clock_in_lng', 'clock_in_label',
        'clock_out_lat', 'clock_out_lng',
        'worked_minutes', 'break_minutes', 'status', 'notes', 'leave_request_id',
    ];

    public const STATUSES = [
        'present' => 'Present', 'late' => 'Late', 'half_day' => 'Half Day', 'absent' => 'Absent', 'on_leave' => 'On Leave',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'clock_in' => 'datetime',
            'clock_out' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function leaveRequest(): BelongsTo
    {
        return $this->belongsTo(LeaveRequest::class);
    }

    public function isOnLeave(): bool
    {
        return $this->status === 'on_leave' && ! $this->clock_in;
    }

    public function breaks(): HasMany
    {
        return $this->hasMany(StaffAttendanceBreak::class)->orderBy('started_at');
    }

    /**
     * Anything clocked in after this time (relative to work_date) is "late".
     * A real deployment would pull this from branch-level settings; kept as
     * a constant here to stay dependency-free.
     */
    public const LATE_AFTER = '09:15:00';

    public function markClockIn(array $data): void
    {
        // Same-day restart after clock-out: the gap is stored as a break.
        if ($this->clock_in && $this->clock_out) {
            $resumedAt = now();
            $this->breaks()->create([
                'started_at' => $this->clock_out,
                'ended_at' => $resumedAt,
                'duration_minutes' => max(0, (int) $this->clock_out->diffInMinutes($resumedAt)),
            ]);

            $this->fill([
                'work_mode' => $data['work_mode'] ?? $this->work_mode,
                'clock_out' => null,
                'clock_out_lat' => null,
                'clock_out_lng' => null,
                'worked_minutes' => 0,
                'break_minutes' => (int) $this->breaks()->sum('duration_minutes'),
                'status' => in_array($this->status, ['half_day', 'absent'], true) ? 'present' : $this->status,
            ])->save();

            return;
        }

        $clockIn = now();

        $this->fill([
            'clock_in' => $clockIn,
            'work_mode' => $data['work_mode'],
            'clock_in_lat' => $data['lat'] ?? null,
            'clock_in_lng' => $data['lng'] ?? null,
            'clock_in_label' => $data['label'] ?? null,
            'status' => $clockIn->format('H:i:s') > self::LATE_AFTER ? 'late' : 'present',
        ])->save();
    }

    public function markClockOut(array $data = []): void
    {
        $this->endOpenBreak();

        // Clocking out stops any task timer so overnight isn't counted as work.
        app(\App\Services\TaskTimer::class)->pauseRunningFor($this->user_id, 'clock_out');

        $clockOut = now();
        $gross = $this->clock_in ? $this->clock_in->diffInMinutes($clockOut) : 0;
        $breakMinutes = (int) $this->breaks()->sum('duration_minutes');
        $minutes = max(0, $gross - $breakMinutes);

        $this->fill([
            'clock_out' => $clockOut,
            'clock_out_lat' => $data['lat'] ?? null,
            'clock_out_lng' => $data['lng'] ?? null,
            'break_minutes' => $breakMinutes,
            'worked_minutes' => $minutes,
            'status' => $minutes < 240 ? 'half_day' : $this->status, // < 4 hrs net
        ])->save();
    }

    public function openBreak(): ?StaffAttendanceBreak
    {
        if (! $this->exists) {
            return null;
        }

        return $this->breaks()
            ->reorder()
            ->whereNull('ended_at')
            ->latest('id')
            ->first();
    }

    public function startBreak(): StaffAttendanceBreak
    {
        // Breaks aren't task time: pause whatever task is running.
        app(\App\Services\TaskTimer::class)->pauseRunningFor($this->user_id, 'break');

        return $this->breaks()->create(['started_at' => now()]);
    }

    public function endOpenBreak(): ?StaffAttendanceBreak
    {
        $open = $this->breaks()->whereNull('ended_at')->latest('started_at')->first();

        if (! $open) {
            return null;
        }

        $endedAt = now();
        $open->fill([
            'ended_at' => $endedAt,
            'duration_minutes' => max(0, (int) $open->started_at->diffInMinutes($endedAt)),
        ])->save();

        $this->update([
            'break_minutes' => (int) $this->breaks()->sum('duration_minutes'),
        ]);

        return $open;
    }

    public static function formatMinutes(?int $minutes): string
    {
        if (! $minutes) {
            return '—';
        }

        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return $h > 0 ? "{$h}h {$m}m" : "{$m}m";
    }

    public function getWorkedHoursLabelAttribute(): string
    {
        if (! $this->worked_minutes) {
            return $this->clock_in && ! $this->clock_out ? 'In progress' : '—';
        }

        return self::formatMinutes($this->worked_minutes);
    }

    public function getBreakHoursLabelAttribute(): string
    {
        return self::formatMinutes($this->break_minutes);
    }

    public function getBreakTimesLabelAttribute(): string
    {
        $breaks = $this->relationLoaded('breaks') ? $this->breaks : $this->breaks()->get();

        if ($breaks->isEmpty()) {
            return '—';
        }

        return $breaks->map(fn (StaffAttendanceBreak $break) => $break->times_label)->implode(', ');
    }
}
