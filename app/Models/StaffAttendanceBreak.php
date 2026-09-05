<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffAttendanceBreak extends Model
{
    protected $fillable = [
        'staff_attendance_id', 'started_at', 'ended_at', 'duration_minutes',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(StaffAttendance::class, 'staff_attendance_id');
    }

    public function isOpen(): bool
    {
        return $this->ended_at === null;
    }

    public function getTimesLabelAttribute(): string
    {
        $start = $this->started_at?->format('H:i') ?? '—';
        $end = $this->ended_at?->format('H:i') ?? 'now';

        return "{$start}–{$end}";
    }
}
