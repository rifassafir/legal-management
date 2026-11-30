<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One working session on a task: started → ended. A row with ended_at = null
 * is the timer running right now; TaskTimer guarantees at most one per user.
 */
class TaskTimeEntry extends Model
{
    public const END_REASONS = [
        'paused' => 'Paused',
        'auto_paused' => 'Auto-paused (another task started)',
        'completed' => 'Completed',
        'reassigned' => 'Reassigned',
        'break' => 'Break started',
        'clock_out' => 'Clocked out',
        'status_changed' => 'Status changed',
    ];

    protected $fillable = ['task_id', 'user_id', 'file_case_id', 'started_at', 'ended_at', 'duration_seconds', 'end_reason', 'ended_by'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime', 'duration_seconds' => 'integer'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fileCase(): BelongsTo
    {
        return $this->belongsTo(FileCase::class);
    }

    public function scopeRunning(Builder $query): Builder
    {
        return $query->whereNull('ended_at');
    }

    /** Seconds worked in this session (live for a running one). */
    public function seconds(): int
    {
        return $this->duration_seconds ?? (int) $this->started_at->diffInSeconds(now());
    }

    /** "1h 05m", "12m", "45s" */
    public static function human(?int $seconds): string
    {
        if (! $seconds) {
            return '0m';
        }
        if ($seconds < 60) {
            return $seconds.'s';
        }
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);

        return $h ? sprintf('%dh %02dm', $h, $m) : $m.'m';
    }
}
