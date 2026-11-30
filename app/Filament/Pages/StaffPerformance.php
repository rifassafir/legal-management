<?php

namespace App\Filament\Pages;

use App\Models\FileCase;
use App\Models\FileStageHistory;
use App\Models\Task;
use App\Models\User;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/**
 * "How is my team doing" in one screen, for a chosen period:
 *  - per person: open workload, completion rate, on-time rate, average task
 *    turnaround (assignment → completion), average file turnaround
 *    (created → completed) and hands-on hours per stage;
 *  - per workflow stage: how long files actually sit there vs. the SLA.
 * All derived from Task / FileCase / FileStageHistory rows.
 */
class StaffPerformance extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static ?string $navigationGroup = 'Case Management';

    protected static ?string $navigationLabel = 'Staff Performance';

    protected static string $view = 'filament.pages.staff-performance';

    public const PERIODS = ['30' => 'Last 30 days', '90' => 'Last 90 days', '365' => 'Last 12 months', 'all' => 'All time'];

    #[Url]
    public string $period = '90';

    /** Staff member whose tasks & files are expanded (kept in the URL so it can be shared). */
    #[Url]
    public ?int $person = null;

    #[Url]
    public string $taskView = 'open';

    #[Url]
    public string $fileView = 'active';

    public const TASK_VIEWS = ['open' => 'Open', 'overdue' => 'Overdue', 'completed' => 'Completed', 'all' => 'All'];

    public const FILE_VIEWS = ['active' => 'Active', 'completed' => 'Completed', 'all' => 'All'];

    public static function shouldRegisterNavigation(): bool
    {
        $user = auth()->user();

        return $user && ($user->hasEffectivePermission('staff.manage') || $user->hasEffectivePermission('analytics.view'));
    }

    public static function canAccess(): bool
    {
        return static::shouldRegisterNavigation();
    }

    public function updatedPeriod(): void
    {
        if (! array_key_exists($this->period, self::PERIODS)) {
            $this->period = '90';
        }
    }

    protected function since(): ?Carbon
    {
        return $this->period === 'all' ? null : now()->subDays((int) $this->period)->startOfDay();
    }

    public function togglePerson(int $id): void
    {
        $this->person = $this->person === $id ? null : $id;
        $this->taskView = 'open';
        $this->fileView = 'active';
    }

    public function updatedTaskView(): void
    {
        $this->taskView = array_key_exists($this->taskView, self::TASK_VIEWS) ? $this->taskView : 'open';
    }

    public function updatedFileView(): void
    {
        $this->fileView = array_key_exists($this->fileView, self::FILE_VIEWS) ? $this->fileView : 'active';
    }

    /** The expanded person — only if they're on this (branch-scoped) list. */
    public function selectedPerson(): ?User
    {
        return $this->person ? $this->staff()->firstWhere('id', $this->person) : null;
    }

    /** Counts per task status for the expanded person (all time — it's their current workload). */
    public function personTaskCounts(User $person): array
    {
        $base = Task::where('assignee_id', $person->id);

        return [
            'Pending' => (clone $base)->where('status', 'Pending')->count(),
            'In Progress' => (clone $base)->where('status', 'In Progress')->count(),
            'Paused' => (clone $base)->where('status', 'Paused')->count(),
            'Overdue' => (clone $base)->overdue()->count(),
            'Completed' => (clone $base)->where('status', 'Completed')
                ->when($this->since(), fn ($q, $since) => $q->where('completed_at', '>=', $since))->count(),
        ];
    }

    public function personTasks(User $person): Collection
    {
        $since = $this->since();

        return Task::where('assignee_id', $person->id)
            ->with(['fileCase.client', 'stage', 'timeEntries', 'assigner'])
            ->when($this->taskView === 'open', fn ($q) => $q->open())
            ->when($this->taskView === 'overdue', fn ($q) => $q->overdue())
            ->when($this->taskView === 'completed', fn ($q) => $q->where('status', 'Completed')
                ->when($since, fn ($q) => $q->where('completed_at', '>=', $since)))
            // Running first, then overdue / soonest due, undated last.
            ->orderByRaw("CASE status WHEN 'In Progress' THEN 0 WHEN 'Paused' THEN 1 WHEN 'Pending' THEN 2 ELSE 3 END")
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_date')
            ->latest('completed_at')
            ->limit(50)
            ->get();
    }

    /** Files the person is on, with their role(s) on each. Branch-scoped like the registry. */
    public function personFiles(User $person): Collection
    {
        $since = $this->since();

        return \App\Filament\Resources\FileCaseResource::getEloquentQuery()
            ->assignedTo($person->id)
            ->with(['client', 'currentStage', 'template'])
            ->withCount(['tasks as open_tasks_count' => fn ($q) => $q->open()->where('assignee_id', $person->id)])
            ->when($this->fileView === 'active', fn ($q) => $q->active())
            ->when($this->fileView === 'completed', fn ($q) => $q->where('status', 'Completed')
                ->when($since, fn ($q) => $q->where('completed_at', '>=', $since)))
            ->orderByRaw("CASE status WHEN 'Pending Clarification' THEN 0 WHEN 'Pending Approval' THEN 1 WHEN 'Completed' THEN 3 ELSE 2 END")
            ->latest('updated_at')
            ->limit(50)
            ->get()
            ->each(function (FileCase $f) use ($person) {
                $f->setAttribute('person_roles', array_values(array_filter([
                    $f->case_worker_id === $person->id ? 'Case Worker' : null,
                    $f->advocate_id === $person->id ? 'Advocate' : null,
                    $f->paralegal_id === $person->id ? 'Paralegal' : null,
                ])));
            });
    }

    protected function staff(): Collection
    {
        $user = auth()->user();

        return User::staff()
            ->when($user->isScoped(), fn ($q) => $q->whereIn('branch_id', $user->scopedBranchIds()))
            ->with('roles')
            ->orderBy('name')
            ->get();
    }

    public function getRows(): Collection
    {
        $since = $this->since();
        $staff = $this->staff();
        $ids = $staff->pluck('id');

        // One query per source, grouped in PHP — fine at office scale and
        // avoids N+1 per person.
        $tasks = Task::whereIn('assignee_id', $ids)
            ->get(['id', 'assignee_id', 'status', 'due_date', 'assigned_at', 'created_at', 'completed_at'])
            ->groupBy('assignee_id');

        $files = FileCase::where(fn ($q) => $q->whereIn('advocate_id', $ids)->orWhereIn('paralegal_id', $ids))
            ->orWhereIn('case_worker_id', $ids)
            ->get(['id', 'advocate_id', 'paralegal_id', 'case_worker_id', 'status', 'created_at', 'completed_at']);

        $history = FileStageHistory::whereIn('handled_by', $ids)
            ->whereNotNull('duration_minutes')
            ->when($since, fn ($q) => $q->where('left_at', '>=', $since))
            ->get(['handled_by', 'duration_minutes'])
            ->groupBy('handled_by');

        $inPeriod = fn (?Carbon $date) => $date !== null && ($since === null || $date->gte($since));

        // Hands-on task time from timers (sessions never overlap per person,
        // and paused time isn't in a session — so no double counting).
        $taskSeconds = \App\Services\TaskTimer::secondsBy('user_id', $since, []);

        return $staff->map(function (User $person) use ($tasks, $files, $history, $inPeriod, $taskSeconds) {
            /** @var Collection $mine */
            $mine = $tasks->get($person->id, collect());

            $open = $mine->whereIn('status', ['Pending', 'In Progress', 'Paused']);
            $overdue = $open->filter(fn (Task $t) => $t->due_date && $t->due_date->lt(today()));

            $assignedInPeriod = $mine->filter(fn (Task $t) => $inPeriod($t->assigned_at ?? $t->created_at));
            $completedInPeriod = $mine->filter(fn (Task $t) => $t->status === 'Completed' && $inPeriod($t->completed_at));

            $completedOfAssigned = $assignedInPeriod->where('status', 'Completed')->count();
            $withDue = $completedInPeriod->filter(fn (Task $t) => $t->due_date !== null);
            $onTime = $withDue->filter(fn (Task $t) => $t->completed_at->lte($t->due_date->copy()->endOfDay()));

            $taskTurnaround = $completedInPeriod
                ->map(fn (Task $t) => $t->turnaroundHours())
                ->filter(fn ($h) => $h !== null);

            $myFiles = $files->filter(fn (FileCase $f) => $f->advocate_id === $person->id || $f->paralegal_id === $person->id || $f->case_worker_id === $person->id);
            $filesCompleted = $myFiles->filter(fn (FileCase $f) => $f->status === 'Completed' && $inPeriod($f->completed_at));
            $fileTurnaround = $filesCompleted->map(fn (FileCase $f) => $f->created_at->diffInHours($f->completed_at) / 24);

            $stageRows = $history->get($person->id, collect());

            return [
                'user' => $person,
                'role' => $person->roles->first()?->name,
                'files_open' => $myFiles->where('status', '!=', 'Completed')->count(),
                'files_completed' => $filesCompleted->count(),
                'tasks_assigned' => $assignedInPeriod->count(),
                'tasks_completed' => $completedInPeriod->count(),
                'tasks_open' => $open->count(),
                'tasks_overdue' => $overdue->count(),
                'completion_rate' => $assignedInPeriod->count() > 0 ? (int) round($completedOfAssigned / $assignedInPeriod->count() * 100) : null,
                'on_time_rate' => $withDue->count() > 0 ? (int) round($onTime->count() / $withDue->count() * 100) : null,
                'avg_task_hours' => $taskTurnaround->isNotEmpty() ? round($taskTurnaround->avg(), 1) : null,
                'avg_file_days' => $fileTurnaround->isNotEmpty() ? round($fileTurnaround->avg(), 1) : null,
                'task_seconds' => (int) ($taskSeconds[$person->id] ?? 0),
                'case_files' => $myFiles->where('case_worker_id', $person->id)->where('status', '!=', 'Completed')->count(),
                'stages_handled' => $stageRows->count(),
                'avg_hours_per_stage' => $stageRows->isNotEmpty() ? round($stageRows->avg('duration_minutes') / 60, 1) : null,
            ];
        })->sortByDesc('tasks_overdue')->values();
    }

    /**
     * Average time files spend in each workflow stage (closed visits in the
     * period), against that stage's SLA, plus how many files sit there now.
     */
    public function getStageRows(): Collection
    {
        $since = $this->since();
        $user = auth()->user();
        $branchIds = $user->isScoped() ? $user->scopedBranchIds() : null;

        $visits = FileStageHistory::query()
            ->with('stage.template')
            ->when($branchIds, fn ($q) => $q->whereHas('fileCase', fn ($f) => $f->whereIn('branch_id', $branchIds)))
            ->where(fn ($q) => $q->whereNull('left_at')->when($since, fn ($q) => $q->orWhere('left_at', '>=', $since), fn ($q) => $q->orWhereNotNull('left_at')))
            ->get()
            ->groupBy('workflow_stage_id');

        return $visits->map(function (Collection $rows) {
            $stage = $rows->first()->stage;
            $closed = $rows->whereNotNull('duration_minutes');
            $openNow = $rows->whereNull('left_at');
            $slaMinutes = $stage?->sla_hours ? $stage->sla_hours * 60 : null;

            return [
                'template' => $stage?->template?->name ?? '—',
                'order' => $stage?->order ?? 0,
                'stage' => $stage?->name ?? 'Deleted stage',
                'sla_hours' => $stage?->sla_hours,
                'visits' => $closed->count(),
                'avg_hours' => $closed->isNotEmpty() ? round($closed->avg('duration_minutes') / 60, 1) : null,
                'max_hours' => $closed->isNotEmpty() ? round($closed->max('duration_minutes') / 60, 1) : null,
                'within_sla' => $slaMinutes && $closed->isNotEmpty()
                    ? (int) round($closed->filter(fn ($r) => $r->duration_minutes <= $slaMinutes)->count() / $closed->count() * 100)
                    : null,
                'open_now' => $openNow->count(),
                'oldest_open_hours' => $openNow->isNotEmpty() ? round($openNow->max(fn ($r) => $r->entered_at->diffInMinutes(now())) / 60, 1) : null,
            ];
        })->sortBy([['template', 'asc'], ['order', 'asc']])->values();
    }

    public function getTotals(Collection $rows): array
    {
        $assigned = $rows->sum('tasks_assigned');

        return [
            'tasks_open' => $rows->sum('tasks_open'),
            'tasks_overdue' => $rows->sum('tasks_overdue'),
            'tasks_completed' => $rows->sum('tasks_completed'),
            'files_completed' => $rows->sum('files_completed'),
            'task_seconds' => $rows->sum('task_seconds'),
            'avg_task_hours' => ($h = $rows->pluck('avg_task_hours')->filter()) ->isNotEmpty() ? round($h->avg(), 1) : null,
            'completion_rate' => $assigned > 0
                ? (int) round($rows->sum(fn ($r) => ($r['completion_rate'] ?? 0) * $r['tasks_assigned']) / $assigned)
                : null,
        ];
    }
}
