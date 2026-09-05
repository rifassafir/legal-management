<?php

namespace App\Services;

use App\Models\FileApproval;
use App\Models\FileCase;
use App\Models\User;
use App\Models\WorkflowTransition;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Drives every stage transition for a FileCase. Stages, transitions, and the
 * role required to approve each gate are all rows in the database
 * (workflow_templates / workflow_stages / workflow_transitions) — this class
 * contains no hardcoded stage names, so a new case-type workflow with a
 * different number of stages needs zero code changes.
 */
class WorkflowEngine
{
    /**
     * Return the transitions available from the file's current stage.
     */
    public function availableTransitions(FileCase $file): \Illuminate\Support\Collection
    {
        return WorkflowTransition::where('workflow_template_id', $file->workflow_template_id)
            ->where('from_stage_id', $file->current_stage_id)
            ->with('toStage')
            ->get();
    }

    /**
     * Attempt to move a file along a named transition. If the transition
     * requires_approval, this only opens a pending FileApproval instead of
     * moving the stage — the actual move happens in decide().
     */
    public function requestTransition(FileCase $file, WorkflowTransition $transition, User $actor): FileApproval|FileCase
    {
        if ($transition->from_stage_id !== $file->current_stage_id) {
            throw ValidationException::withMessages(['stage' => 'That transition is no longer valid for this file\'s current stage.']);
        }

        return DB::transaction(function () use ($file, $transition, $actor) {
            if (! $transition->requires_approval) {
                return $this->moveStage($file, $transition->to_stage_id, $actor);
            }

            $approval = FileApproval::create([
                'file_case_id' => $file->id,
                'workflow_stage_id' => $transition->to_stage_id,
                'requested_by' => $actor->id,
                'decision' => 'pending',
            ]);

            $file->update(['status' => 'Pending Approval']);

            // In production: dispatch(new NotifyApprovers($file, $transition));
            return $approval;
        });
    }

    /**
     * An approver decides on a pending approval: approve, reject, or ask
     * for clarification. Approving actually moves the file's current_stage_id.
     */
    public function decide(FileApproval $approval, string $decision, User $approver, ?string $comment = null): FileCase
    {
        if ($approval->decision !== 'pending') {
            throw ValidationException::withMessages(['decision' => 'This approval has already been decided.']);
        }

        return DB::transaction(function () use ($approval, $decision, $approver, $comment) {
            $approval->update([
                'decision' => $decision,
                'approver_id' => $approver->id,
                'comment' => $comment,
                'decided_at' => now(),
            ]);

            $file = $approval->fileCase;

            if ($decision === 'approved') {
                $this->moveStage($file, $approval->workflow_stage_id, $approver);
            } elseif ($decision === 'clarification_requested') {
                $file->update(['status' => 'Pending Clarification']);
            } else { // rejected — stays on current stage
                $file->update(['status' => 'On Track']);
            }

            return $file->fresh();
        });
    }

    protected function moveStage(FileCase $file, int $toStageId, User $actor): FileCase
    {
        $toStage = $file->template->stages()->findOrFail($toStageId);
        $isFinal = $toStage->isFinal();

        $this->closeCurrentStageHistory($file);

        $file->update([
            'current_stage_id' => $toStageId,
            'status' => $isFinal ? 'Completed' : 'On Track',
            'stage_entered_at' => now(),
        ]);

        $this->openStageHistory($file->fresh(), $toStageId, $actor);

        return $file->fresh();
    }

    /**
     * Called once when a file is first created, so its very first stage
     * (usually "Intake") also gets a timed history row — otherwise the
     * clock wouldn't start until the FIRST transition, undercounting time
     * spent at intake.
     */
    public function openInitialStage(FileCase $file, ?User $actor = null): void
    {
        $this->openStageHistory($file, $file->current_stage_id, $actor);
    }

    protected function openStageHistory(FileCase $file, int $stageId, ?User $actor = null): void
    {
        \App\Models\FileStageHistory::create([
            'file_case_id' => $file->id,
            'workflow_stage_id' => $stageId,
            'handled_by' => $actor?->id,
            'entered_at' => now(),
        ]);
    }

    protected function closeCurrentStageHistory(FileCase $file): void
    {
        $open = \App\Models\FileStageHistory::where('file_case_id', $file->id)
            ->whereNull('left_at')
            ->latest('entered_at')
            ->first();

        if (! $open) {
            return;
        }

        $open->update([
            'left_at' => now(),
            'duration_minutes' => $open->entered_at->diffInMinutes(now()),
        ]);
    }

    /**
     * Called by a scheduled command (see app/Console/Kernel.php) to flag
     * any file that has sat in its current stage longer than that stage's
     * configured sla_hours.
     */
    public function checkSlaBreaches(): int
    {
        $breached = 0;

        FileCase::whereNotNull('stage_entered_at')
            ->where('status', '!=', 'Completed')
            ->with('currentStage')
            ->chunk(100, function ($files) use (&$breached) {
                foreach ($files as $file) {
                    $slaHours = $file->currentStage->sla_hours;
                    if ($file->stage_entered_at->diffInHours(now()) < $slaHours) {
                        continue;
                    }

                    $already = $file->approvals()
                        ->where('workflow_stage_id', $file->current_stage_id)
                        ->exists();

                    \App\Models\StageSlaBreach::firstOrCreate([
                        'file_case_id' => $file->id,
                        'workflow_stage_id' => $file->current_stage_id,
                        'resolved' => false,
                    ], [
                        'breached_at' => now(),
                        'escalated_to' => $file->advocate_id,
                    ]);

                    $breached++;
                }
            });

        return $breached;
    }
}
