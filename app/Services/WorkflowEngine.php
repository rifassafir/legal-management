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
    public function requestTransition(FileCase $file, WorkflowTransition $transition, User $actor, ?string $comment = null): FileApproval|FileCase
    {
        if ($transition->from_stage_id !== $file->current_stage_id) {
            throw ValidationException::withMessages(['stage' => 'That transition is no longer valid for this file\'s current stage.']);
        }

        return DB::transaction(function () use ($file, $transition, $actor, $comment) {
            if (! $transition->requires_approval) {
                return $this->moveStage($file, $transition->to_stage_id, $actor);
            }

            $approval = FileApproval::create([
                'file_case_id' => $file->id,
                'workflow_stage_id' => $transition->to_stage_id,
                'requested_by' => $actor->id,
                'decision' => 'pending',
                'comment' => filled($comment) ? $comment : null,
            ]);

            $file->update(['status' => 'Pending Approval']);

            $this->audit($file, $actor, 'approval_requested', "Requested approval to move to {$transition->toStage->name}", [
                'from_stage' => $file->currentStage?->name,
                'to_stage' => $transition->toStage->name,
            ]);

            Notifier::approvalRequested($approval);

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

            $this->audit($file, $approver, 'approval_'.$decision, match ($decision) {
                'approved' => "Approved move to {$approval->stage->name}",
                'rejected' => "Rejected move to {$approval->stage->name}",
                default => "Requested clarification before {$approval->stage->name}",
            }, array_filter(['comment' => $comment, 'requested_by' => $approval->requester?->name]));

            Notifier::approvalDecided($approval, $decision, $approver);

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
        $fromStageName = $file->currentStage?->name;

        $this->closeCurrentStageHistory($file);

        $file->update([
            'current_stage_id' => $toStageId,
            'status' => $isFinal ? 'Completed' : 'On Track',
            'stage_entered_at' => now(),
            'completed_at' => $isFinal ? now() : null,
        ]);

        // The stage the file just left can no longer be "in breach".
        \App\Models\StageSlaBreach::where('file_case_id', $file->id)->where('resolved', false)->update(['resolved' => true]);

        $this->audit($file, $actor, 'stage_moved', "Moved from {$fromStageName} to {$toStage->name}", [
            'from_stage' => $fromStageName,
            'to_stage' => $toStage->name,
        ]);

        Notifier::stageMoved($file->fresh(), $fromStageName, $toStage, $actor);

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

    /**
     * Human-readable audit entry for the file's trail, attributed to the
     * user who actually took the action (not necessarily the logged-in
     * user, e.g. when invoked from the API).
     */
    protected function audit(FileCase $file, ?User $actor, string $event, string $description, array $properties = []): void
    {
        activity('workflow')
            ->performedOn($file)
            ->causedBy($actor)
            ->event($event)
            ->withProperties($properties)
            ->log($description);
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

                    $breach = \App\Models\StageSlaBreach::firstOrCreate([
                        'file_case_id' => $file->id,
                        'workflow_stage_id' => $file->current_stage_id,
                        'resolved' => false,
                    ], [
                        'breached_at' => now(),
                        'escalated_to' => $file->advocate_id,
                    ]);

                    // Only on the first detection, not on every scheduler run.
                    if ($breach->wasRecentlyCreated) {
                        Notifier::slaBreached($file, $breach->escalatedTo);
                    }

                    $breached++;
                }
            });

        return $breached;
    }
}
