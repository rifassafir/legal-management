<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;

/**
 * Strict assignment model:
 *  - Anyone on staff can see and work the tasks assigned to them.
 *  - Only holders of `tasks.assign` (admin, sub-admin, manager, advocate by
 *    default) can assign work to someone else, reassign it, see the whole
 *    team's tasks, or delete tasks.
 *  - Everyone else can still create a task, but it is always assigned to
 *    themselves (enforced in CreateTask, not just hidden in the UI).
 */
class TaskPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->roles()->where('name', '!=', 'client')->exists();
    }

    public function view(User $user, Task $task): bool
    {
        return $this->isInvolved($user, $task) || ($user->canAssignTasks() && $this->inScope($user, $task));
    }

    public function create(User $user): bool
    {
        return $user->hasEffectivePermission('tasks.manage') || $user->canAssignTasks();
    }

    public function update(User $user, Task $task): bool
    {
        return $this->view($user, $task);
    }

    public function delete(User $user, Task $task): bool
    {
        return $user->canAssignTasks() && $this->inScope($user, $task);
    }

    public function reassign(User $user, Task $task): bool
    {
        return $user->canAssignTasks() && $this->inScope($user, $task);
    }

    protected function isInvolved(User $user, Task $task): bool
    {
        return $task->assignee_id === $user->id || $task->created_by === $user->id;
    }

    protected function inScope(User $user, Task $task): bool
    {
        if (! $user->isScoped()) {
            return true;
        }

        $branches = $user->scopedBranchIds();

        return in_array($task->fileCase?->branch_id, $branches, true)
            || in_array($task->assignee?->branch_id, $branches, true);
    }
}
