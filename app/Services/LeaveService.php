<?php

namespace App\Services;

use App\Models\LeaveApprovalRule;
use App\Models\LeaveEntitlement;
use App\Models\LeaveRequest;
use App\Models\LeaveRequestApproval;
use App\Models\LeaveType;
use App\Models\StaffAttendance;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Everything about leave lives here so the panel, tests and any future API
 * share one set of rules:
 *
 *  Days       working days between two dates (weekly offs from config/leave.php),
 *             0.5 for a half day.
 *  Allowance  individual override > role override (highest of the user's
 *             roles) > the leave type's default.
 *  Routing    individual rule > role rule > "everyone" rule > reporting
 *             manager. Each level resolves to the reporting manager, anyone
 *             holding a role, or a named person; if nobody is available the
 *             level falls back to the administrators.
 *  Approval   levels are approved in order; any rejection ends the request;
 *             nobody approves their own leave; a super admin may act on any
 *             level as a recorded override.
 *  Attendance approved leave days are written into staff_attendances as
 *             "on_leave" and removed again if the leave is cancelled.
 */
class LeaveService
{
    // ── Days ──────────────────────────────────────────────────────────

    public function isWorkingDay(Carbon $date): bool
    {
        return ! in_array($date->dayOfWeek, config('leave.weekend_days', [0]), true);
    }

    /** @return Collection<int, Carbon> */
    public function workingDates(Carbon $start, Carbon $end): Collection
    {
        if ($end->lt($start)) {
            return collect();
        }

        return collect(CarbonPeriod::create($start->copy()->startOfDay(), $end->copy()->startOfDay()))
            ->map(fn ($d) => Carbon::instance($d))
            ->filter(fn (Carbon $d) => $this->isWorkingDay($d))
            ->values();
    }

    public function countDays(Carbon $start, Carbon $end, string $portion = 'full'): float
    {
        if ($portion !== 'full') {
            return $start->isSameDay($end) && $this->isWorkingDay($start) ? 0.5 : 0.0;
        }

        return (float) $this->workingDates($start, $end)->count();
    }

    // ── Allowance & balance ───────────────────────────────────────────

    public function entitlement(User $user, LeaveType $type): float
    {
        $individual = LeaveEntitlement::where('leave_type_id', $type->id)
            ->where('applies_to', 'user')->where('user_id', $user->id)->value('days_per_year');
        if ($individual !== null) {
            return (float) $individual;
        }

        $byRole = LeaveEntitlement::where('leave_type_id', $type->id)
            ->where('applies_to', 'role')->whereIn('role_id', $user->roles()->pluck('roles.id'))
            ->max('days_per_year');
        if ($byRole !== null) {
            return (float) $byRole;
        }

        return (float) $type->default_days_per_year;
    }

    /** Where the allowance came from — shown in the setup screens and balance tooltip. */
    public function entitlementSource(User $user, LeaveType $type): string
    {
        if (LeaveEntitlement::where('leave_type_id', $type->id)->where('applies_to', 'user')->where('user_id', $user->id)->exists()) {
            return 'individual';
        }
        if (LeaveEntitlement::where('leave_type_id', $type->id)->where('applies_to', 'role')->whereIn('role_id', $user->roles()->pluck('roles.id'))->exists()) {
            return 'role';
        }

        return 'default';
    }

    /**
     * @return array{type: LeaveType, entitled: float|null, used: float, pending: float, available: float|null, source: string}
     *               entitled/available are null for unpaid (unlimited) types.
     */
    public function balance(User $user, LeaveType $type, ?int $year = null): array
    {
        $year ??= now()->year;
        $base = LeaveRequest::where('user_id', $user->id)->where('leave_type_id', $type->id)->whereYear('start_date', $year);

        $used = (float) (clone $base)->where('status', 'approved')->sum('days');
        $pending = (float) (clone $base)->where('status', 'pending')->sum('days');
        $entitled = $type->is_paid ? $this->entitlement($user, $type) : null;

        return [
            'type' => $type,
            'entitled' => $entitled,
            'used' => $used,
            'pending' => $pending,
            'available' => $entitled === null ? null : max(0, $entitled - $used - $pending),
            'source' => $this->entitlementSource($user, $type),
        ];
    }

    /** @return Collection<int, array> */
    public function balances(User $user, ?int $year = null): Collection
    {
        return LeaveType::where('is_active', true)->orderBy('name')->get()
            ->map(fn (LeaveType $t) => $this->balance($user, $t, $year));
    }

    // ── Routing ───────────────────────────────────────────────────────

    /** Most specific active rule that has at least one step. */
    public function ruleFor(User $user): ?LeaveApprovalRule
    {
        $rules = LeaveApprovalRule::where('is_active', true)->whereHas('steps')->with('steps')->get();

        return $rules->first(fn ($r) => $r->applies_to === 'user' && $r->user_id === $user->id)
            ?? $rules->filter(fn ($r) => $r->applies_to === 'role' && $user->roles->contains('id', $r->role_id))->sortBy('id')->first()
            ?? $rules->firstWhere('applies_to', 'everyone');
    }

    /**
     * The approval chain a request from $user would get, as unsaved rows.
     * Levels nobody can approve become "fallback_admin".
     *
     * @return Collection<int, LeaveRequestApproval>
     */
    public function planChain(User $user): Collection
    {
        $rule = $this->ruleFor($user);
        $steps = $rule?->steps ?? collect([new \App\Models\LeaveApprovalStep(['level' => 1, 'approver_type' => 'reporting_manager'])]);

        return $steps->values()->map(function ($step, int $i) use ($user) {
            $row = new LeaveRequestApproval([
                'level' => $i + 1,
                'approver_type' => $step->approver_type,
                'approver_role_id' => $step->approver_type === 'role' ? $step->approver_role_id : null,
                'approver_user_id' => $step->approver_type === 'user' ? $step->approver_user_id : null,
                'status' => 'waiting',
            ]);

            if ($this->resolveApprovers($row, $user)->isEmpty()) {
                $row->approver_type = 'fallback_admin';
                $row->approver_role_id = null;
                $row->approver_user_id = null;
            }

            return $row;
        });
    }

    /** Active people (other than the requester) who may approve this level. */
    public function resolveApprovers(LeaveRequestApproval $level, User $requester): Collection
    {
        $people = match ($level->approver_type) {
            'reporting_manager' => collect([$requester->manager]),
            'role' => $level->approver_role_id
                ? User::whereHas('roles', fn ($q) => $q->whereKey($level->approver_role_id))->get()
                : collect(),
            'user' => collect([$level->approverUser ?? User::find($level->approver_user_id)]),
            default => $this->administrators(),
        };

        return collect($people)
            ->filter(fn ($u) => $u instanceof User && $u->status === 'active' && $u->id !== $requester->id)
            ->unique('id')
            ->values();
    }

    /** People who can act on the request's current level right now (with admin fallback). */
    public function currentApprovers(LeaveRequest $request): Collection
    {
        $level = $request->currentApproval();
        if (! $level || $request->status !== 'pending') {
            return collect();
        }

        $people = $this->resolveApprovers($level, $request->user);

        return $people->isNotEmpty() ? $people : $this->administrators()->reject(fn ($u) => $u->id === $request->user_id)->values();
    }

    protected function administrators(): Collection
    {
        return User::role('admin')->where('status', 'active')->get();
    }

    public function canAct(User $actor, LeaveRequest $request): bool
    {
        if ($request->status !== 'pending' || $actor->id === $request->user_id) {
            return false;
        }

        return $actor->isSuperAdmin() || $this->currentApprovers($request)->contains('id', $actor->id);
    }

    /**
     * Self-cancel cutoff: the start date at the configured time (default
     * 00:00 — i.e. until the leave's first day begins). Set e.g.
     * LEAVE_CANCEL_CUTOFF=09:30 to allow cancelling until office opening.
     */
    public function cancelCutoff(LeaveRequest $request): Carbon
    {
        return $request->start_date->copy()->setTimeFromTimeString(config('leave.cancel_cutoff', '00:00'));
    }

    public function canCancel(User $actor, LeaveRequest $request): bool
    {
        if (! in_array($request->status, ['pending', 'approved'], true)) {
            return false;
        }

        if ($actor->isSuperAdmin()) {
            return true; // override — always logged
        }

        // Your own, pending or approved, until the cutoff.
        return $actor->id === $request->user_id && now()->lt($this->cancelCutoff($request));
    }

    /** After the cutoff the employee asks instead (unless the leave is already over). */
    public function canRequestCancellation(User $actor, LeaveRequest $request): bool
    {
        return $actor->id === $request->user_id
            && in_array($request->status, ['pending', 'approved'], true)
            && $request->cancellation_requested_at === null
            && now()->gte($this->cancelCutoff($request))
            && $request->end_date->gte(today());
    }

    /** Who decides a cancellation request: whoever is approving it now, or whoever approved it. */
    public function cancellationReviewers(LeaveRequest $request): Collection
    {
        $people = $request->status === 'pending'
            ? $this->currentApprovers($request)
            : User::whereIn('id', $request->approvals()->whereNotNull('acted_by')->pluck('acted_by'))->get();

        $people = $people->filter(fn (User $u) => $u->status === 'active' && $u->id !== $request->user_id)->values();

        return $people->isNotEmpty() ? $people : $this->administrators()->reject(fn ($u) => $u->id === $request->user_id)->values();
    }

    public function canReviewCancellation(User $actor, LeaveRequest $request): bool
    {
        if ($request->cancellation_requested_at === null || ! in_array($request->status, ['pending', 'approved'], true) || $actor->id === $request->user_id) {
            return false;
        }

        if ($actor->isSuperAdmin() || $this->cancellationReviewers($request)->contains('id', $actor->id)) {
            return true;
        }

        return $actor->hasEffectivePermission('staff.manage')
            && (! $actor->isScoped() || in_array($request->user->branch_id, $actor->scopedBranchIds(), true));
    }

    public function requestCancellation(LeaveRequest $request, User $actor, string $reason): LeaveRequest
    {
        if (! $this->canRequestCancellation($actor, $request)) {
            throw ValidationException::withMessages(['status' => 'A cancellation request is not possible for this leave.']);
        }
        if (blank($reason)) {
            throw ValidationException::withMessages(['reason' => 'Say why you need to cancel.']);
        }

        $request->update(['cancellation_requested_at' => now(), 'cancellation_reason' => $reason]);
        $this->log($request, $actor, 'leave_cancellation_requested', 'Cancellation requested (after cutoff)', ['reason' => $reason]);
        Notifier::leaveCancellationRequested($request->fresh(), $this->cancellationReviewers($request));

        return $request->fresh();
    }

    /**
     * Accept a cancellation request. Not started (or still pending) → cancel
     * in full. Already under way → end it early: days taken stay as leave,
     * today onwards is released back to the balance and attendance.
     */
    public function approveCancellation(LeaveRequest $request, User $actor, ?string $comment = null): LeaveRequest
    {
        if (! $this->canReviewCancellation($actor, $request)) {
            throw ValidationException::withMessages(['status' => 'This cancellation request is not waiting on you.']);
        }

        $requester = $request->user;
        $alreadyTaken = $request->status === 'approved' && today()->gt($request->start_date);
        $lastTakenDay = $alreadyTaken ? $this->workingDates($request->start_date, today()->subDay())->last() : null;

        if (! $lastTakenDay) {
            // forceCancel() already tells the employee it's cancelled.
            return $this->forceCancel($request, $actor, $comment ?? 'Cancellation request approved');
        }

        return DB::transaction(function () use ($request, $actor, $comment, $lastTakenDay, $requester) {
            $oldEnd = $request->end_date->copy();
            $request->update([
                'end_date' => $lastTakenDay,
                'days' => $this->countDays($request->start_date, $lastTakenDay, $request->day_portion),
                'cancellation_requested_at' => null,
                'cancellation_reason' => null,
            ]);

            StaffAttendance::where('leave_request_id', $request->id)->whereDate('work_date', '>', $lastTakenDay)->whereNull('clock_in')->delete();
            StaffAttendance::where('leave_request_id', $request->id)->whereDate('work_date', '>', $lastTakenDay)->update(['leave_request_id' => null]);

            $this->log($request, $actor, 'leave_curtailed', 'Leave ended early (cancellation request approved)', [
                'was_until' => $oldEnd->format('d M Y'),
                'now_until' => $lastTakenDay->format('d M Y'),
                'comment' => $comment,
            ]);
            $result = $request->fresh();
            Notifier::leaveCancellationDecided($result, 'curtailed', $actor, $comment, $requester);

            return $result;
        });
    }

    public function rejectCancellation(LeaveRequest $request, User $actor, string $comment): LeaveRequest
    {
        if (! $this->canReviewCancellation($actor, $request)) {
            throw ValidationException::withMessages(['status' => 'This cancellation request is not waiting on you.']);
        }

        $request->update(['cancellation_requested_at' => null, 'cancellation_reason' => null]);
        $this->log($request, $actor, 'leave_cancellation_rejected', 'Cancellation request declined', ['comment' => $comment]);
        Notifier::leaveCancellationDecided($request->fresh(), 'rejected', $actor, $comment, $request->user);

        return $request->fresh();
    }

    /** SQL version of "this is waiting on me" — for list tabs and the nav badge. */
    public function applyAwaitingActionBy(Builder $query, User $user): Builder
    {
        $roleIds = $user->roles()->pluck('roles.id');

        return $query->where('status', 'pending')
            ->where('user_id', '!=', $user->id)
            ->whereHas('approvals', fn (Builder $a) => $a->where('status', 'pending')->where(function (Builder $q) use ($user, $roleIds) {
                $q->where(fn ($q) => $q->where('approver_type', 'user')->where('approver_user_id', $user->id))
                    ->orWhere(fn ($q) => $q->where('approver_type', 'role')->whereIn('approver_role_id', $roleIds))
                    ->orWhere(fn ($q) => $q->where('approver_type', 'reporting_manager')
                        ->whereHas('request.user', fn ($u) => $u->where('reports_to_id', $user->id)));

                if ($user->isSuperAdmin()) {
                    $q->orWhere('approver_type', 'fallback_admin');
                }
            }));
    }

    // ── Lifecycle ─────────────────────────────────────────────────────

    /**
     * @param  array{leave_type_id:int, start_date:string, end_date:string, day_portion?:string, reason?:string|null}  $data
     */
    public function submit(User $user, array $data, ?User $submittedBy = null): LeaveRequest
    {
        $type = LeaveType::where('is_active', true)->find($data['leave_type_id'] ?? null);
        if (! $type) {
            throw ValidationException::withMessages(['leave_type_id' => 'Choose an active leave type.']);
        }

        $start = Carbon::parse($data['start_date'])->startOfDay();
        $end = Carbon::parse($data['end_date'] ?? $data['start_date'])->startOfDay();
        $portion = $data['day_portion'] ?? 'full';

        if ($end->lt($start)) {
            throw ValidationException::withMessages(['end_date' => 'The end date must be on or after the start date.']);
        }
        if ($portion !== 'full' && (! $start->isSameDay($end) || ! $type->allow_half_day)) {
            throw ValidationException::withMessages(['day_portion' => $type->allow_half_day
                ? 'A half day must start and end on the same date.'
                : "{$type->name} can't be taken as a half day."]);
        }
        if ($type->requires_reason && blank($data['reason'] ?? null)) {
            throw ValidationException::withMessages(['reason' => "A reason is required for {$type->name}."]);
        }

        $days = $this->countDays($start, $end, $portion);
        if ($days <= 0) {
            throw ValidationException::withMessages(['start_date' => 'The selected dates fall entirely on weekly offs.']);
        }

        $clash = LeaveRequest::where('user_id', $user->id)->active()
            ->overlapping($start->toDateString(), $end->toDateString())->first();
        if ($clash) {
            throw ValidationException::withMessages(['start_date' => "Overlaps your {$clash->status} leave for {$clash->periodLabel()}."]);
        }

        if ($type->is_paid) {
            $balance = $this->balance($user, $type, $start->year);
            if ($days > $balance['available']) {
                throw ValidationException::withMessages(['end_date' => sprintf(
                    'Only %s day(s) of %s left for %d (%s requested).',
                    rtrim(rtrim(number_format($balance['available'], 1), '0'), '.'), $type->name, $start->year, $days,
                )]);
            }
        }

        $request = DB::transaction(function () use ($user, $type, $start, $end, $portion, $days, $data) {
            $request = LeaveRequest::create([
                'user_id' => $user->id,
                'leave_type_id' => $type->id,
                'start_date' => $start,
                'end_date' => $end,
                'day_portion' => $portion,
                'days' => $days,
                'reason' => $data['reason'] ?? null,
                'status' => 'pending',
                'current_level' => 1,
                'leave_approval_rule_id' => $this->ruleFor($user)?->id,
            ]);

            $this->planChain($user)->each(function (LeaveRequestApproval $row, int $i) use ($request) {
                $row->leave_request_id = $request->id;
                $row->status = $i === 0 ? 'pending' : 'waiting';
                $row->save();
            });

            return $request;
        });

        if ($submittedBy && $submittedBy->isNot($user)) {
            $this->log($request, $submittedBy, 'leave_applied_on_behalf', "Applied on behalf of {$user->name}");
        }

        Notifier::leaveAwaitingApproval($request->fresh(), $this->currentApprovers($request->fresh()));

        return $request->fresh();
    }

    public function approve(LeaveRequest $request, User $actor, ?string $comment = null): LeaveRequest
    {
        $this->guardAct($actor, $request);

        // A super admin acting on a level that wasn't waiting on them.
        $override = ! $this->currentApprovers($request)->contains('id', $actor->id);

        return DB::transaction(function () use ($request, $actor, $comment, $override) {
            $level = $request->currentApproval();
            $level->update([
                'status' => 'approved',
                'acted_by' => $actor->id,
                'acted_at' => now(),
                'comment' => $comment,
                'was_override' => $override,
            ]);

            $next = $request->approvals()->where('status', 'waiting')->orderBy('level')->first();

            if ($next) {
                $next->update(['status' => 'pending']);
                $request->update(['current_level' => $next->level]);
                $this->log($request, $actor, 'leave_level_approved', "Approved level {$level->level}", ['comment' => $comment]);

                $fresh = $request->fresh();
                Notifier::leaveAwaitingApproval($fresh, $this->currentApprovers($fresh));
                Notifier::leaveProgress($fresh, $actor);

                return $fresh;
            }

            $request->update(['status' => 'approved', 'decided_at' => now()]);
            $this->applyToAttendance($request);
            $this->log($request, $actor, 'leave_approved', 'Leave approved', ['comment' => $comment]);
            Notifier::leaveDecided($request->fresh(), 'approved', $actor, $comment);

            return $request->fresh();
        });
    }

    public function reject(LeaveRequest $request, User $actor, string $comment): LeaveRequest
    {
        $this->guardAct($actor, $request);

        if (blank($comment)) {
            throw ValidationException::withMessages(['comment' => 'Give a reason for rejecting.']);
        }

        $override = ! $this->currentApprovers($request)->contains('id', $actor->id);

        return DB::transaction(function () use ($request, $actor, $comment, $override) {
            $level = $request->currentApproval();
            $level->update([
                'status' => 'rejected',
                'acted_by' => $actor->id,
                'acted_at' => now(),
                'comment' => $comment,
                'was_override' => $override,
            ]);
            $request->approvals()->where('status', 'waiting')->update(['status' => 'skipped']);
            $request->update(['status' => 'rejected', 'decided_at' => now()]);

            $this->log($request, $actor, 'leave_rejected', 'Leave rejected', ['comment' => $comment]);
            Notifier::leaveDecided($request->fresh(), 'rejected', $actor, $comment);

            return $request->fresh();
        });
    }

    public function cancel(LeaveRequest $request, User $actor, ?string $reason = null): LeaveRequest
    {
        if (! $this->canCancel($actor, $request)) {
            throw ValidationException::withMessages(['status' => $actor->id === $request->user_id
                    && in_array($request->status, ['pending', 'approved'], true)
                ? 'The cancellation cutoff ('.$this->cancelCutoff($request)->format('d M Y, H:i').') has passed — use "Request cancellation" instead.'
                : 'This leave request can no longer be cancelled.']);
        }

        return $this->forceCancel($request, $actor, $reason);
    }

    /** Cancel in full (permission already checked by the caller). */
    protected function forceCancel(LeaveRequest $request, User $actor, ?string $reason): LeaveRequest
    {
        $waitingOn = $request->status === 'pending' ? $this->currentApprovers($request) : collect();

        return DB::transaction(function () use ($request, $actor, $reason, $waitingOn) {
            $request->approvals()->whereIn('status', ['pending', 'waiting'])->update(['status' => 'skipped']);
            $request->update([
                'status' => 'cancelled', 'decided_at' => now(), 'cancelled_by' => $actor->id,
                'cancellation_requested_at' => null, 'cancellation_reason' => null,
            ]);
            $this->removeFromAttendance($request);

            $this->log($request, $actor, 'leave_cancelled', 'Leave cancelled', array_filter(['reason' => $reason]));
            Notifier::leaveCancelled($request->fresh(), $actor, $waitingOn);

            return $request->fresh();
        });
    }

    protected function guardAct(User $actor, LeaveRequest $request): void
    {
        if ($actor->id === $request->user_id) {
            throw ValidationException::withMessages(['status' => "You can't approve or reject your own leave."]);
        }
        if (! $this->canAct($actor, $request)) {
            throw ValidationException::withMessages(['status' => 'This request is not waiting on you.']);
        }
    }

    // ── Attendance ────────────────────────────────────────────────────

    protected function applyToAttendance(LeaveRequest $request): void
    {
        foreach ($this->workingDates($request->start_date, $request->end_date) as $date) {
            $row = StaffAttendance::firstOrNew(['user_id' => $request->user_id, 'work_date' => $date->toDateString()]);

            if ($row->clock_in) {
                // They worked part of the day (e.g. half-day leave) — just link it.
                $row->leave_request_id = $request->id;
            } else {
                $row->fill(['status' => 'on_leave', 'work_mode' => $row->work_mode ?? 'office', 'leave_request_id' => $request->id]);
            }

            $row->save();
        }
    }

    protected function removeFromAttendance(LeaveRequest $request): void
    {
        StaffAttendance::where('leave_request_id', $request->id)->whereNull('clock_in')->delete();
        StaffAttendance::where('leave_request_id', $request->id)->update(['leave_request_id' => null]);
    }

    protected function log(LeaveRequest $request, User $actor, string $event, string $description, array $properties = []): void
    {
        activity('leave')->performedOn($request)->causedBy($actor)->event($event)
            ->withProperties(array_filter($properties))->log($description);
    }
}
