<?php

namespace App\Services;

use App\Filament\Resources\FileCaseResource;
use App\Filament\Resources\TaskResource;
use App\Models\FileApproval;
use App\Models\FileCase;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkflowStage;
use Filament\Notifications\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;

/**
 * In-app (bell icon) notifications for "something needs your attention":
 *
 *  Tasks      – a task is assigned / reassigned to you.
 *  Files      – you're made advocate/paralegal on a file; a file you work
 *               on moves to a new stage or is completed.
 *  Approvals  – a move needs YOUR approval; your request was approved,
 *               rejected or sent back for clarification.
 *  SLA        – a file you're escalation contact for breached its SLA.
 *
 * The person who performed the action is never notified about their own
 * action, and a notification failure is logged, never allowed to break the
 * save that triggered it.
 */
class Notifier
{
    // ── Tasks ─────────────────────────────────────────────────────────

    public static function taskAssigned(Task $task, bool $reassigned = false): void
    {
        // Reload: the caller may hold a stale eager-loaded assignee from
        // before the reassignment.
        $task->load(['assignee', 'assigner', 'fileCase']);

        $actor = auth()->user() ?? $task->assigner;

        $body = collect([
            $actor ? ($reassigned ? 'Reassigned' : 'Assigned').' by '.$actor->name : null,
            $task->fileCase ? 'File '.$task->fileCase->case_no : null,
            $task->due_date ? 'Due '.$task->due_date->format('d M Y') : null,
            $task->priority === 'High' ? 'High priority' : null,
        ])->filter()->implode(' · ');

        static::send(
            recipients: [$task->assignee],
            title: ($reassigned ? 'Task reassigned to you: ' : 'New task: ').$task->title,
            body: $body,
            url: TaskResource::getUrl('view', ['record' => $task]),
            icon: 'heroicon-o-clipboard-document-check',
            color: $task->priority === 'High' ? 'danger' : 'primary',
            actionLabel: 'Open task',
        );
    }

    // ── File assignment & workflow ────────────────────────────────────

    public static function fileAssigned(FileCase $file, ?User $person, string $roleLabel): void
    {
        static::send(
            recipients: [$person],
            title: "You're the {$roleLabel} on {$file->case_no}",
            body: static::fileLine($file).' · Now at '.$file->currentStage?->name,
            url: static::fileUrl($file),
            icon: 'heroicon-o-folder-plus',
            color: 'primary',
        );
    }

    public static function stageMoved(FileCase $file, ?string $fromStage, WorkflowStage $toStage, ?User $actor): void
    {
        $completed = $file->status === 'Completed';

        static::send(
            recipients: static::fileTeam($file, includeFrontDesk: $completed),
            title: $completed
                ? "{$file->case_no} completed"
                : "{$file->case_no} moved to {$toStage->name} — action needed",
            body: collect([
                $fromStage ? "From {$fromStage}" : null,
                $actor ? 'by '.$actor->name : null,
                static::fileLine($file),
                ! $completed && $toStage->sla_hours ? "SLA {$toStage->sla_hours} hrs" : null,
            ])->filter()->implode(' · '),
            url: static::fileUrl($file),
            icon: $completed ? 'heroicon-o-check-badge' : 'heroicon-o-arrow-right-circle',
            color: $completed ? 'success' : 'warning',
            except: $actor,
        );
    }

    public static function approvalRequested(FileApproval $approval): void
    {
        $file = $approval->fileCase;
        $stage = $approval->stage;

        static::send(
            recipients: static::approversFor($file, $stage),
            title: "Approval needed: {$file->case_no} → {$stage->name}",
            body: collect([
                'Requested by '.($approval->requester?->name ?? 'someone'),
                static::fileLine($file),
                $approval->comment ? '“'.str($approval->comment)->limit(80).'”' : null,
            ])->filter()->implode(' · '),
            url: static::fileUrl($file, 'approvals'),
            icon: 'heroicon-o-hand-raised',
            color: 'warning',
            actionLabel: 'Review',
            except: $approval->requester,
        );
    }

    public static function approvalDecided(FileApproval $approval, string $decision, User $approver): void
    {
        $file = $approval->fileCase;
        $stage = $approval->stage;

        [$title, $icon, $color] = match ($decision) {
            'approved' => ["Approved: {$file->case_no} → {$stage->name}", 'heroicon-o-check-circle', 'success'],
            'rejected' => ["Rejected: {$file->case_no} → {$stage->name}", 'heroicon-o-x-circle', 'danger'],
            default => ["Clarification needed on {$file->case_no}", 'heroicon-o-chat-bubble-left-right', 'warning'],
        };

        // Requester always hears back; on clarification the file's team
        // also needs to act, so they're included too.
        $recipients = collect([$approval->requester]);
        if ($decision === 'clarification_requested') {
            $recipients = $recipients->merge(static::fileTeam($file));
        }

        static::send(
            recipients: $recipients,
            title: $title,
            body: collect(['by '.$approver->name, $approval->comment ? '“'.str($approval->comment)->limit(100).'”' : null])
                ->filter()->implode(' · '),
            url: static::fileUrl($file, 'approvals'),
            icon: $icon,
            color: $color,
            except: $approver,
        );
    }

    public static function slaBreached(FileCase $file, ?User $escalatedTo): void
    {
        $recipients = collect([$escalatedTo])->merge(static::fileTeam($file));

        static::send(
            recipients: $recipients,
            title: "SLA breached: {$file->case_no}",
            body: "Over {$file->currentStage?->sla_hours} hrs in {$file->currentStage?->name} · ".static::fileLine($file),
            url: static::fileUrl($file),
            icon: 'heroicon-o-exclamation-triangle',
            color: 'danger',
        );
    }

    // ── Leave ─────────────────────────────────────────────────────────

    public static function leaveAwaitingApproval(\App\Models\LeaveRequest $leave, Collection $approvers): void
    {
        $levels = $leave->approvals()->count();

        static::send(
            recipients: $approvers,
            title: "Leave approval needed: {$leave->user->name}",
            body: collect([
                "{$leave->leaveType->name} · {$leave->periodLabel()} · ".static::days($leave->days),
                $levels > 1 ? "Level {$leave->current_level} of {$levels}" : null,
                $leave->reason ? '“'.str($leave->reason)->limit(80).'”' : null,
            ])->filter()->implode(' · '),
            url: static::leaveUrl($leave),
            icon: 'heroicon-o-calendar-days',
            color: 'warning',
            actionLabel: 'Review',
            except: $leave->user,
        );
    }

    /** Requester hears that one level is done and who it's with now. */
    public static function leaveProgress(\App\Models\LeaveRequest $leave, User $approver): void
    {
        $levels = $leave->approvals()->count();
        $next = $leave->currentApproval();

        static::send(
            recipients: [$leave->user],
            title: 'Leave approved at level '.($leave->current_level - 1)." of {$levels}",
            body: "by {$approver->name} · now with ".($next?->approverLabel() ?? 'the next approver'),
            url: static::leaveUrl($leave),
            icon: 'heroicon-o-arrow-right-circle',
            color: 'info',
            actionLabel: 'View request',
            except: $approver,
        );
    }

    public static function leaveDecided(\App\Models\LeaveRequest $leave, string $decision, User $actor, ?string $comment): void
    {
        $approved = $decision === 'approved';

        static::send(
            recipients: [$leave->user],
            title: ($approved ? 'Leave approved: ' : 'Leave rejected: ')."{$leave->leaveType->name}, {$leave->periodLabel()}",
            body: collect(['by '.$actor->name, $comment ? '“'.str($comment)->limit(100).'”' : null])->filter()->implode(' · '),
            url: static::leaveUrl($leave),
            icon: $approved ? 'heroicon-o-check-circle' : 'heroicon-o-x-circle',
            color: $approved ? 'success' : 'danger',
            actionLabel: 'View request',
            except: $actor,
        );
    }

    public static function leaveCancelled(\App\Models\LeaveRequest $leave, User $actor, Collection $wasWaitingOn): void
    {
        // Approvers no longer need to act; the employee needs to know if
        // someone else cancelled it for them.
        $recipients = $wasWaitingOn->push($actor->is($leave->user) ? null : $leave->user);

        static::send(
            recipients: $recipients,
            title: "Leave cancelled: {$leave->user->name}",
            body: "{$leave->leaveType->name} · {$leave->periodLabel()} · cancelled by {$actor->name}",
            url: static::leaveUrl($leave),
            icon: 'heroicon-o-no-symbol',
            color: 'gray',
            actionLabel: 'View request',
            except: $actor,
        );
    }

    public static function leaveCancellationRequested(\App\Models\LeaveRequest $leave, Collection $reviewers): void
    {
        static::send(
            recipients: $reviewers,
            title: "Leave cancellation requested: {$leave->user->name}",
            body: "{$leave->leaveType->name} · {$leave->periodLabel()} · “".str($leave->cancellation_reason)->limit(80).'”',
            url: static::leaveUrl($leave),
            icon: 'heroicon-o-arrow-uturn-left',
            color: 'warning',
            actionLabel: 'Review',
            except: $leave->user,
        );
    }

    public static function leaveCancellationDecided(\App\Models\LeaveRequest $leave, string $decision, User $actor, ?string $comment, ?User $requester = null): void
    {
        [$title, $color] = match ($decision) {
            'approved' => ['Leave cancelled as requested', 'success'],
            'curtailed' => ['Leave ended early — now until '.$leave->end_date->format('d M'), 'success'],
            default => ['Cancellation request declined', 'danger'],
        };

        static::send(
            recipients: [$requester ?? $leave->user],
            title: $title,
            body: collect(["{$leave->leaveType->name} · by {$actor->name}", $comment ? '“'.str($comment)->limit(100).'”' : null])->filter()->implode(' · '),
            url: static::leaveUrl($leave),
            icon: 'heroicon-o-arrow-uturn-left',
            color: $color,
            actionLabel: 'View request',
            except: $actor,
        );
    }

    protected static function leaveUrl(\App\Models\LeaveRequest $leave): string
    {
        return \App\Filament\Resources\LeaveRequestResource::getUrl('view', ['record' => $leave]);
    }

    protected static function days(float $days): string
    {
        $n = rtrim(rtrim(number_format($days, 1), '0'), '.');

        return $n.' '.($days == 1 ? 'day' : 'days');
    }

    // ── Recipients ────────────────────────────────────────────────────

    /**
     * Who can approve a move into $stage for this file: holders of the
     * stage's required role (falling back to anyone with files.approve),
     * active, with the effective permission, and inside the file's branch
     * if they are a scoped sub-admin.
     */
    public static function approversFor(FileCase $file, WorkflowStage $stage): Collection
    {
        $candidates = $stage->requires_role_id
            ? User::whereHas('roles', fn ($q) => $q->whereKey($stage->requires_role_id))->get()
            : collect();

        if ($candidates->isEmpty()) {
            $candidates = User::permission('files.approve')->get();
        }

        return $candidates
            ->filter(fn (User $u) => $u->status === 'active'
                && $u->hasEffectivePermission('files.approve')
                && (! $u->isScoped() || in_array($file->branch_id, $u->scopedBranchIds(), true)))
            ->values();
    }

    /** The people working a file: case worker (owner), advocate, paralegal (+ front desk / creator on completion). */
    public static function fileTeam(FileCase $file, bool $includeFrontDesk = false): Collection
    {
        return collect([
            $file->caseWorker,
            $file->advocate,
            $file->paralegal,
            $includeFrontDesk ? $file->frontDeskUser : null,
            $includeFrontDesk ? $file->creator : null,
        ])->filter();
    }

    // ── Plumbing ──────────────────────────────────────────────────────

    /**
     * @param  iterable<User|null>  $recipients
     */
    protected static function send(
        iterable $recipients,
        string $title,
        ?string $body,
        string $url,
        string $icon,
        string $color,
        string $actionLabel = 'Open file',
        ?User $except = null,
    ): void {
        $except ??= auth()->user();

        $users = collect($recipients)
            ->filter(fn ($u) => $u instanceof User && $u->status === 'active')
            ->reject(fn (User $u) => $except && $u->is($except))
            ->unique('id')
            ->values();

        if ($users->isEmpty()) {
            return;
        }

        rescue(fn () => Notification::make()
            ->title($title)
            ->body($body)
            ->icon($icon)
            ->iconColor($color)
            ->actions([
                Action::make('open')->label($actionLabel)->button()->url($url)->markAsRead(),
                Action::make('read')->label('Mark as read')->link()->color('gray')->markAsRead(),
            ])
            ->sendToDatabase($users), report: true);
    }

    protected static function fileLine(FileCase $file): string
    {
        return collect([$file->client?->name, $file->property_address])->filter()->implode(', ') ?: $file->case_no;
    }

    protected static function fileUrl(FileCase $file, ?string $relation = null): string
    {
        $url = FileCaseResource::getUrl('view', ['record' => $file]);

        if ($relation === 'approvals') {
            // Opens the file with the Approval Trail tab selected.
            $index = array_search(
                \App\Filament\Resources\FileCaseResource\RelationManagers\ApprovalsRelationManager::class,
                FileCaseResource::getRelations(),
                true,
            );
            $url .= $index !== false ? '?activeRelationManager='.$index : '';
        }

        return $url;
    }
}
