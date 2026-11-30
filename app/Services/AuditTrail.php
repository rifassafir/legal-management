<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\FileCase;
use App\Models\FileDocument;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkflowStage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/**
 * Read-only presenter over the activity log. Turns raw spatie diffs
 * ({"attributes": {"advocate_id": 5}, "old": {...}}) into lines a person can
 * read ("Advocate: Unassigned → Adv. Priya Mehta"). Nothing here writes to
 * or deletes from the log.
 */
class AuditTrail
{
    /** Foreign keys we resolve to a display name. */
    protected const LOOKUPS = [
        'advocate_id' => [User::class, 'name'],
        'paralegal_id' => [User::class, 'name'],
        'case_worker_id' => [User::class, 'name'],
        'assignee_id' => [User::class, 'name'],
        'staff_id' => [User::class, 'name'],
        'reports_to_id' => [User::class, 'name'],
        'client_id' => [Client::class, 'name'],
        'current_stage_id' => [WorkflowStage::class, 'name'],
        'workflow_stage_id' => [WorkflowStage::class, 'name'],
        'file_case_id' => [FileCase::class, 'case_no'],
        'branch_id' => [\App\Models\Branch::class, 'name'],
    ];

    protected const LABELS = [
        'current_stage_id' => 'Stage',
        'workflow_stage_id' => 'Stage',
        'assignee_id' => 'Assigned to',
        'case_worker_id' => 'Case worker',
        'staff_id' => 'Meeting with',
        'file_case_id' => 'File',
        'is_received' => 'Received',
        'scheduled_at' => 'Scheduled for',
    ];

    /** Everything that happened to a file and to its tasks, appointments and documents. */
    public static function forFileCase(FileCase $file, int $limit = 150): Collection
    {
        return Activity::query()
            ->where(function (Builder $q) use ($file) {
                $q->where(fn ($q) => $q->where('subject_type', $file->getMorphClass())->where('subject_id', $file->id))
                    ->orWhere(fn ($q) => $q->where('subject_type', (new Task)->getMorphClass())
                        ->whereIn('subject_id', $file->tasks()->select('id')))
                    ->orWhere(fn ($q) => $q->where('subject_type', (new Appointment)->getMorphClass())
                        ->whereIn('subject_id', $file->appointments()->select('id')))
                    ->orWhere(fn ($q) => $q->where('subject_type', (new FileDocument)->getMorphClass())
                        ->whereIn('subject_id', $file->documents()->select('id')));
            })
            ->with(['causer', 'subject'])
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    public static function forSubject($model, int $limit = 100): Collection
    {
        return Activity::query()
            ->where('subject_type', $model->getMorphClass())
            ->where('subject_id', $model->getKey())
            ->with('causer')
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    public static function byCauser(User $user, int $limit = 100): Collection
    {
        return Activity::query()
            ->where('causer_type', $user->getMorphClass())
            ->where('causer_id', $user->id)
            ->with('subject')
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /** e.g. "Task · Extract EC from Sub-Registrar" */
    public static function subjectLabel(Activity $activity): string
    {
        $subject = $activity->subject;

        return match (true) {
            $subject instanceof FileCase => 'File '.$subject->case_no,
            $subject instanceof Task => 'Task · '.$subject->title,
            $subject instanceof Appointment => 'Appointment · '.($subject->scheduled_at?->format('d M Y H:i') ?? ''),
            $subject instanceof FileDocument => 'Document · '.$subject->name,
            $subject instanceof User => 'User · '.$subject->name,
            $subject === null && $activity->subject_type => class_basename($activity->subject_type).' #'.$activity->subject_id.' (deleted)',
            default => '—',
        };
    }

    public static function headline(Activity $activity): string
    {
        return match ($activity->description) {
            'created' => 'Created',
            'updated' => 'Updated',
            'deleted' => 'Deleted',
            default => $activity->description,
        };
    }

    /**
     * @return array<int, array{field: string, old: string, new: string}>
     */
    public static function changes(Activity $activity): array
    {
        $new = (array) ($activity->properties['attributes'] ?? []);
        $old = (array) ($activity->properties['old'] ?? []);

        $rows = [];
        foreach ($new as $field => $value) {
            $rows[] = [
                'field' => static::LABELS[$field] ?? Str::of($field)->replace('_id', '')->replace('_', ' ')->ucfirst()->toString(),
                'old' => array_key_exists($field, $old) ? static::display($field, $old[$field]) : null,
                'new' => static::display($field, $value),
            ];
        }

        return $rows;
    }

    /** Extra, non-diff context written by workflow/security events (comment, IP…). */
    public static function context(Activity $activity): array
    {
        return collect($activity->properties ?? [])
            ->except(['attributes', 'old', 'user_agent'])
            ->filter(fn ($v) => is_scalar($v) && $v !== '')
            ->mapWithKeys(fn ($v, $k) => [Str::of($k)->replace('_', ' ')->ucfirst()->toString() => (string) $v])
            ->all();
    }

    protected static function display(string $field, mixed $value): string
    {
        if ($value === null || $value === '') {
            return in_array($field, ['advocate_id', 'paralegal_id', 'case_worker_id', 'assignee_id', 'staff_id'], true) ? 'Unassigned' : '—';
        }

        if (isset(static::LOOKUPS[$field])) {
            [$model, $column] = static::LOOKUPS[$field];

            return (string) ($model::whereKey($value)->value($column) ?? "#{$value} (removed)");
        }

        if (is_bool($value) || $field === 'is_received') {
            return $value ? 'Yes' : 'No';
        }

        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}(T|\s)\d{2}:\d{2}/', $value)) {
            return Carbon::parse($value)->timezone(config('app.timezone'))->format('d M Y, H:i');
        }

        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return Carbon::parse($value)->format('d M Y');
        }

        if (in_array($field, ['type', 'status'], true) && is_string($value)) {
            return Appointment::TYPES[$value] ?? Appointment::STATUSES[$value] ?? $value;
        }

        return is_scalar($value) ? Str::limit((string) $value, 120) : json_encode($value);
    }
}
