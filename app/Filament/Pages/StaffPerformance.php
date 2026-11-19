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
            ->get(['id', 'advocate_id', 'paralegal_id', 'status', 'created_at', 'completed_at']);

        $history = FileStageHistory::whereIn('handled_by', $ids)
            ->whereNotNull('duration_minutes')
            ->when($since, fn ($q) => $q->where('left_at', '>=', $since))
            ->get(['handled_by', 'duration_minutes'])
            ->groupBy('handled_by');

        $inPeriod = fn (?Carbon $date) => $date !== null && ($since === null || $date->gte($since));

        return $staff->map(function (User $person) use ($tasks, $files, $history, $inPeriod) {
            /** @var Collection $mine */
            $mine = $tasks->get($person->id, collect());

            $open = $mine->whereIn('status', ['Pending', 'In Progress']);
            $overdue = $open->filter(fn (Task $t) => $t->due_date && $t->due_date->lt(today()));

            $assignedInPeriod = $mine->filter(fn (Task $t) => $inPeriod($t->assigned_at ?? $t->created_at));
            $completedInPeriod = $mine->filter(fn (Task $t) => $t->status === 'Completed' && $inPeriod($t->completed_at));

            $completedOfAssigned = $assignedInPeriod->where('status', 'Completed')->count();
            $withDue = $completedInPeriod->filter(fn (Task $t) => $t->due_date !== null);
            $onTime = $withDue->filter(fn (Task $t) => $t->completed_at->lte($t->due_date->copy()->endOfDay()));

            $taskTurnaround = $completedInPeriod
                ->map(fn (Task $t) => $t->turnaroundHours())
                ->filter(fn ($h) => $h !== null);

            $myFiles = $files->filter(fn (FileCase $f) => $f->advocate_id === $person->id || $f->paralegal_id === $person->id);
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
            'avg_task_hours' => ($h = $rows->pluck('avg_task_hours')->filter()) ->isNotEmpty() ? round($h->avg(), 1) : null,
            'completion_rate' => $assigned > 0
                ? (int) round($rows->sum(fn ($r) => ($r['completion_rate'] ?? 0) * $r['tasks_assigned']) / $assigned)
                : null,
        ];
    }
}
