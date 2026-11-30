<?php

namespace App\Services;

use App\Models\Task;
use App\Models\TaskTimeEntry;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Task time tracking without double counting.
 *
 * Rules (enforced from Task model events, so they hold for every path —
 * buttons, the edit form, bulk actions, the API):
 *  - Moving a task to "In Progress" opens a session for its assignee.
 *  - A person has at most ONE running session. Starting another task
 *    auto-pauses whatever they were running (status → Paused,
 *    session closed with reason "auto_paused").
 *  - Leaving "In Progress" (Pause, Complete, any other status) closes the
 *    session. Reassigning a running task pauses it for the old assignee.
 *  - Starting a break or clocking out pauses the running task.
 *  - Active time = sum of sessions. Paused/idle time = the gaps between a
 *    task's sessions. Both are written to the activity log.
 */
class TaskTimer
{
    /** Called by Task::updated / created when the status (or assignee) changed. */
    public function statusChanged(Task $task, ?string $from): void
    {
        if ($task->status === 'In Progress') {
            $this->start($task);

            return;
        }

        if ($from === 'In Progress') {
            $reason = $task->timerReason ?? match ($task->status) {
                'Paused' => 'paused',
                'Completed' => 'completed',
                default => 'status_changed',
            };
            $this->stop($task, $reason, $task->timerCause);
        }
    }

    public function start(Task $task): ?TaskTimeEntry
    {
        if (! $task->assignee_id) {
            return null; // nobody to time — strict assignment normally prevents this
        }

        return DB::transaction(function () use ($task) {
            // Lock this person's running sessions so two starts can't race.
            $running = TaskTimeEntry::where('user_id', $task->assignee_id)->running()->lockForUpdate()->get();

            if ($running->contains('task_id', $task->id)) {
                return $running->firstWhere('task_id', $task->id); // already running
            }

            foreach ($running as $entry) {
                $other = $entry->task;
                if ($other && $other->status === 'In Progress') {
                    $other->timerReason = 'auto_paused';
                    $other->timerCause = $task;
                    $other->update(['status' => 'Paused']); // → stop() via model event
                } else {
                    $this->closeEntry($entry, 'auto_paused');
                }
            }

            $lastEnd = TaskTimeEntry::where('task_id', $task->id)->whereNotNull('ended_at')->max('ended_at');
            $entry = TaskTimeEntry::create([
                'task_id' => $task->id,
                'user_id' => $task->assignee_id,
                'file_case_id' => $task->file_case_id,
                'started_at' => now(),
            ]);

            $pausedFor = $lastEnd ? (int) \Illuminate\Support\Carbon::parse($lastEnd)->diffInSeconds(now()) : null;
            $this->log($task, $pausedFor !== null ? 'timer_resumed' : 'timer_started',
                $pausedFor !== null ? 'Resumed work (paused '.TaskTimeEntry::human($pausedFor).')' : 'Started work',
                array_filter(['paused_for' => $pausedFor !== null ? TaskTimeEntry::human($pausedFor) : null]));

            return $entry;
        });
    }

    public function stop(Task $task, string $reason, ?Task $cause = null): void
    {
        $entries = TaskTimeEntry::where('task_id', $task->id)->running()->get();

        foreach ($entries as $entry) {
            $this->closeEntry($entry, $reason);

            $description = match ($reason) {
                'auto_paused' => 'Auto-paused'.($cause ? " — started \"{$cause->title}\"" : ''),
                'completed' => 'Completed',
                'reassigned' => 'Paused — task reassigned',
                'break' => 'Paused — break started',
                'clock_out' => 'Paused — clocked out',
                default => 'Paused',
            };

            $this->log($task, 'timer_'.$reason, $description, [
                'session' => TaskTimeEntry::human($entry->duration_seconds),
                'total_active' => TaskTimeEntry::human($this->activeSeconds($task)),
            ]);
        }
    }

    /** Break / clock-out: pause whatever this person has running. */
    public function pauseRunningFor(User|int $user, string $reason): void
    {
        $userId = $user instanceof User ? $user->id : $user;

        TaskTimeEntry::where('user_id', $userId)->running()->with('task')->get()->each(function (TaskTimeEntry $entry) use ($reason) {
            $task = $entry->task;
            if ($task && $task->status === 'In Progress') {
                $task->timerReason = $reason;
                $task->update(['status' => 'Paused']);
            } else {
                $this->closeEntry($entry, $reason);
            }
        });
    }

    public function runningFor(User|int $user): ?TaskTimeEntry
    {
        return TaskTimeEntry::where('user_id', $user instanceof User ? $user->id : $user)->running()->with('task')->first();
    }

    // ── Totals (no double counting: sessions never overlap per user) ──

    public function activeSeconds(Task $task): int
    {
        return (int) TaskTimeEntry::where('task_id', $task->id)->get()->sum(fn (TaskTimeEntry $e) => $e->seconds());
    }

    /** Time between sessions — i.e. paused/idle, not worked. */
    public function pausedSeconds(Task $task): int
    {
        $entries = TaskTimeEntry::where('task_id', $task->id)->orderBy('started_at')->get();
        $gaps = 0;
        for ($i = 1; $i < $entries->count(); $i++) {
            $prevEnd = $entries[$i - 1]->ended_at;
            if ($prevEnd) {
                $gaps += max(0, (int) $prevEnd->diffInSeconds($entries[$i]->started_at));
            }
        }
        // Currently paused: count up to now.
        $last = $entries->last();
        if ($last && $last->ended_at && $task->status === 'Paused') {
            $gaps += (int) $last->ended_at->diffInSeconds(now());
        }

        return $gaps;
    }

    /** @return Collection<int|string, int> seconds keyed by the given column, for sessions overlapping the period */
    public static function secondsBy(string $column, ?\Illuminate\Support\Carbon $since = null, array $where = []): Collection
    {
        return TaskTimeEntry::query()
            ->when($since, fn ($q) => $q->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $since)))
            ->where($where)
            ->get()
            ->groupBy($column)
            ->map(fn (Collection $rows) => (int) $rows->sum(fn (TaskTimeEntry $e) => $e->seconds()));
    }

    protected function closeEntry(TaskTimeEntry $entry, string $reason): void
    {
        $end = now();
        $entry->update([
            'ended_at' => $end,
            'duration_seconds' => max(0, (int) $entry->started_at->diffInSeconds($end)),
            'end_reason' => $reason,
            'ended_by' => auth()->id(),
        ]);
    }

    protected function log(Task $task, string $event, string $description, array $properties = []): void
    {
        activity('task')->performedOn($task)->causedBy(auth()->user())
            ->event($event)->withProperties($properties)->log($description);
    }
}
