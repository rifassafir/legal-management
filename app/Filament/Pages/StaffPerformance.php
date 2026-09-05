<?php

namespace App\Filament\Pages;

use App\Models\FileCase;
use App\Models\Task;
use App\Models\User;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;

/**
 * "How is my team doing" in one screen: for every staff member (advocate/
 * paralegal/manager), how many files and tasks are assigned to them, how
 * many they've closed, how many are overdue, and their average file
 * turnaround. Everything here is derived from FileCase/Task rows that
 * already exist — no separate tracking table needed.
 */
class StaffPerformance extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static ?string $navigationGroup = 'Case Management';

    protected static ?string $navigationLabel = 'Staff Performance';

    protected static string $view = 'filament.pages.staff-performance';

    public static function shouldRegisterNavigation(): bool
    {
        $user = auth()->user();

        return $user && ($user->hasEffectivePermission('staff.manage') || $user->hasEffectivePermission('analytics.view'));
    }

    public function getRows()
    {
        $user = auth()->user();

        $staff = User::whereHas('roles', fn ($q) => $q->whereNotIn('name', ['client']))
            ->when($user->isScoped(), fn ($q) => $q->whereIn('branch_id', $user->scopedBranchIds()))
            ->with('roles')
            ->get();

        return $staff->map(function (User $person) {
            $filesAssigned = FileCase::where('advocate_id', $person->id)->orWhere('paralegal_id', $person->id);
            $filesAssignedCount = (clone $filesAssigned)->count();
            $filesCompleted = (clone $filesAssigned)->where('status', 'Completed')->count();

            $tasksAssigned = Task::where('assignee_id', $person->id);
            $tasksAssignedCount = (clone $tasksAssigned)->count();
            $tasksCompleted = (clone $tasksAssigned)->where('status', 'Completed')->count();
            $tasksPending = (clone $tasksAssigned)->whereIn('status', ['Pending', 'In Progress'])->count();
            $tasksOverdue = (clone $tasksAssigned)
                ->whereIn('status', ['Pending', 'In Progress'])
                ->whereDate('due_date', '<', Carbon::today())
                ->count();

            $avgTurnaroundDays = FileCase::where(function ($q) use ($person) {
                $q->where('advocate_id', $person->id)->orWhere('paralegal_id', $person->id);
            })
                ->where('status', 'Completed')
                ->get()
                ->avg(fn (FileCase $f) => $f->created_at->diffInDays($f->updated_at));

            // Hands-on hours actually logged against this person via
            // FileStageHistory — the direct answer to "how many hours does
            // a person spend per file" from the client's brief.
            $totalMinutesHandled = \App\Models\FileStageHistory::where('handled_by', $person->id)
                ->whereNotNull('duration_minutes')
                ->sum('duration_minutes');
            $stagesHandled = \App\Models\FileStageHistory::where('handled_by', $person->id)
                ->whereNotNull('duration_minutes')
                ->count();
            $avgHoursPerStage = $stagesHandled > 0 ? round(($totalMinutesHandled / $stagesHandled) / 60, 1) : null;

            return [
                'user' => $person,
                'role' => $person->roles->first()?->name,
                'files_assigned' => $filesAssignedCount,
                'files_completed' => $filesCompleted,
                'tasks_assigned' => $tasksAssignedCount,
                'tasks_completed' => $tasksCompleted,
                'tasks_pending' => $tasksPending,
                'tasks_overdue' => $tasksOverdue,
                'completion_rate' => $tasksAssignedCount > 0 ? round(($tasksCompleted / $tasksAssignedCount) * 100) : 0,
                'avg_turnaround' => $avgTurnaroundDays ? round($avgTurnaroundDays, 1) : null,
                'avg_hours_per_stage' => $avgHoursPerStage,
            ];
        })->sortByDesc('tasks_overdue')->values();
    }
}
