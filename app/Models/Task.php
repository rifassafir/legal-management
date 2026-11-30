<?php

namespace App\Models;

use App\Models\Concerns\TracksUserStamps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Task extends Model
{
    use LogsActivity, TracksUserStamps;

    public const STATUSES = ['Pending' => 'Pending', 'In Progress' => 'In Progress', 'Paused' => 'Paused', 'Completed' => 'Completed'];

    public const PRIORITIES = ['Low' => 'Low', 'Medium' => 'Medium', 'High' => 'High'];

    protected $fillable = [
        'file_case_id', 'workflow_stage_id', 'title', 'notes', 'assignee_id', 'assigned_by', 'assigned_at',
        'created_by', 'updated_by', 'priority', 'status', 'due_date', 'started_at', 'completed_at', 'completed_by',
    ];

    /** Optional note recorded against the next assignment change (not persisted on the task). */
    public ?string $assignmentNote = null;

    /** Transient: why the timer is stopping (auto_paused, break, clock_out…) — set by TaskTimer. */
    public ?string $timerReason = null;

    /** Transient: the task whose start auto-paused this one. */
    public ?Task $timerCause = null;

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'assigned_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Task $task) {
            if ($task->assignee_id) {
                $task->assigned_at ??= now();
                $task->assigned_by ??= auth()->id() ?? $task->created_by;
            }
            static::stampStatusTimes($task);
        });

        static::created(function (Task $task) {
            if ($task->assignee_id) {
                $task->assignments()->create([
                    'from_user_id' => null,
                    'to_user_id' => $task->assignee_id,
                    'assigned_by' => $task->assigned_by,
                    'note' => $task->assignmentNote ?? 'Initial assignment',
                ]);

                \App\Services\Notifier::taskAssigned($task);
            }

            if ($task->status === 'In Progress') {
                app(\App\Services\TaskTimer::class)->start($task);
            }
        });

        static::updating(function (Task $task) {
            if ($task->isDirty('assignee_id')) {
                $task->assigned_at = now();
                $task->assigned_by = auth()->id() ?? $task->assigned_by;

                // A running task handed to someone else pauses for the old
                // assignee; the new one resumes it when they start.
                if ($task->getOriginal('status') === 'In Progress' && ! $task->isDirty('status')) {
                    $task->status = 'Paused';
                    $task->timerReason = 'reassigned';
                }
            }
            static::stampStatusTimes($task);
        });

        static::updated(function (Task $task) {
            if ($task->wasChanged('status')) {
                app(\App\Services\TaskTimer::class)->statusChanged($task, $task->getOriginal('status'));
                $task->timerReason = null;
                $task->timerCause = null;
            }

            if ($task->wasChanged('assignee_id')) {
                $task->assignments()->create([
                    'from_user_id' => $task->getOriginal('assignee_id'),
                    'to_user_id' => $task->assignee_id,
                    'assigned_by' => $task->assigned_by,
                    'note' => $task->assignmentNote,
                ]);
                $task->assignmentNote = null;

                if ($task->assignee_id) {
                    \App\Services\Notifier::taskAssigned($task, reassigned: true);
                }
            }
        });
    }

    protected static function stampStatusTimes(Task $task): void
    {
        if (! $task->isDirty('status') && $task->exists) {
            return;
        }

        if (in_array($task->status, ['In Progress', 'Paused'], true)) {
            $task->started_at ??= now();
            $task->completed_at = null;
            $task->completed_by = null;
        } elseif ($task->status === 'Completed') {
            $task->started_at ??= now();
            $task->completed_at ??= now();
            $task->completed_by ??= auth()->id() ?? $task->assignee_id;
        } else {
            $task->completed_at = null;
            $task->completed_by = null;
        }
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['title', 'status', 'priority', 'assignee_id', 'due_date', 'workflow_stage_id', 'file_case_id', 'notes'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('task');
    }

    public function fileCase(): BelongsTo
    {
        return $this->belongsTo(FileCase::class);
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(WorkflowStage::class, 'workflow_stage_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TaskTimeEntry::class)->orderBy('started_at');
    }

    public function runningEntry(): ?TaskTimeEntry
    {
        return $this->timeEntries()->whereNull('ended_at')->first();
    }

    public function activeSeconds(): int
    {
        return app(\App\Services\TaskTimer::class)->activeSeconds($this);
    }

    public function pausedSeconds(): int
    {
        return app(\App\Services\TaskTimer::class)->pausedSeconds($this);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TaskAssignment::class)->latest('id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', ['Pending', 'In Progress', 'Paused']);
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->open()->whereDate('due_date', '<', today());
    }

    public function isOverdue(): bool
    {
        return $this->status !== 'Completed' && $this->due_date && $this->due_date->lt(today());
    }

    /** Hours from (latest) assignment to completion — the task turnaround metric. */
    public function turnaroundHours(): ?float
    {
        $start = $this->assigned_at ?? $this->created_at;

        if (! $this->completed_at || ! $start) {
            return null;
        }

        return round($start->diffInMinutes($this->completed_at) / 60, 1);
    }

    /**
     * Whoever may change this task's status: the assignee, or anyone allowed
     * to assign tasks to other people.
     */
    public function canBeWorkedBy(User $user): bool
    {
        return $this->assignee_id === $user->id || $user->hasEffectivePermission('tasks.assign');
    }
}
