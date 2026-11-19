<?php

namespace Tests\Feature;

use App\Filament\Resources\LeaveApprovalRuleResource;
use App\Filament\Resources\LeaveApprovalRuleResource\Pages\CreateLeaveApprovalRule;
use App\Filament\Resources\LeaveRequestResource;
use App\Filament\Resources\LeaveRequestResource\Pages\CreateLeaveRequest;
use App\Filament\Resources\LeaveRequestResource\Pages\ListLeaveRequests;
use App\Filament\Resources\LeaveTypeResource;
use App\Filament\Resources\LeaveTypeResource\Pages\EditLeaveType;
use App\Filament\Resources\LeaveTypeResource\RelationManagers\EntitlementsRelationManager;
use App\Models\LeaveApprovalRule;
use App\Models\LeaveEntitlement;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\StaffAttendance;
use App\Models\User;
use App\Services\LeaveService;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\LeaveSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\WorkflowTemplateSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LeaveManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $manager;

    protected User $advocate;

    protected User $paralegal;

    protected User $frontDesk;

    protected LeaveService $leave;

    protected LeaveType $casual;

    protected LeaveType $earned;

    protected LeaveType $lop;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-17 10:00:00'); // a Tuesday

        $this->seed([RolesAndPermissionsSeeder::class, WorkflowTemplateSeeder::class, DemoDataSeeder::class, LeaveSeeder::class]);
        DatabaseNotification::query()->delete();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->admin = User::where('email', 'admin@lextrack.test')->firstOrFail();
        $this->manager = User::where('email', 'manager@lextrack.test')->firstOrFail();
        $this->advocate = User::where('email', 'advocate@lextrack.test')->firstOrFail();
        $this->paralegal = User::where('email', 'paralegal@lextrack.test')->firstOrFail();
        $this->frontDesk = User::where('email', 'frontdesk@lextrack.test')->firstOrFail();

        $this->leave = app(LeaveService::class);
        $this->casual = LeaveType::where('code', 'CL')->firstOrFail();
        $this->earned = LeaveType::where('code', 'EL')->firstOrFail();
        $this->lop = LeaveType::where('code', 'LOP')->firstOrFail();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function apply(User $user, array $overrides = []): LeaveRequest
    {
        return $this->leave->submit($user, array_merge([
            'leave_type_id' => $this->casual->id,
            'start_date' => '2026-11-23', // Mon
            'end_date' => '2026-11-24',   // Tue
            'reason' => 'Family function',
        ], $overrides));
    }

    // ── Days & allowances ─────────────────────────────────────────────

    public function test_days_exclude_weekly_off_and_half_day_counts_half(): void
    {
        $this->assertSame(6.0, $this->leave->countDays(Carbon::parse('2026-11-23'), Carbon::parse('2026-11-29'))); // Mon–Sun
        $this->assertSame(0.5, $this->leave->countDays(Carbon::parse('2026-11-23'), Carbon::parse('2026-11-23'), 'first_half'));
        $this->assertSame(0.0, $this->leave->countDays(Carbon::parse('2026-11-29'), Carbon::parse('2026-11-29'))); // Sunday
    }

    public function test_allowance_is_default_then_role_then_individual(): void
    {
        $this->assertSame(15.0, $this->leave->entitlement($this->paralegal, $this->earned));   // type default
        $this->assertSame(18.0, $this->leave->entitlement($this->manager, $this->earned));     // role: manager
        $this->assertSame('role', $this->leave->entitlementSource($this->manager, $this->earned));

        LeaveEntitlement::create(['leave_type_id' => $this->earned->id, 'applies_to' => 'user', 'user_id' => $this->manager->id, 'days_per_year' => 21]);
        $this->assertSame(21.0, $this->leave->entitlement($this->manager, $this->earned));     // individual wins
        $this->assertSame('individual', $this->leave->entitlementSource($this->manager, $this->earned));
    }

    // ── Routing ───────────────────────────────────────────────────────

    public function test_default_rule_routes_to_reporting_manager(): void
    {
        $req = $this->apply($this->frontDesk);

        $this->assertSame('pending', $req->status);
        $this->assertSame(2.0, $req->days);
        $this->assertCount(1, $req->approvals);
        $this->assertEquals([$this->manager->id], $this->leave->currentApprovers($req)->pluck('id')->all());
        $this->assertTrue(LeaveRequest::awaitingActionBy($this->manager)->whereKey($req->id)->exists());
        $this->assertFalse(LeaveRequest::awaitingActionBy($this->advocate)->whereKey($req->id)->exists());
        $this->assertSame(["Leave approval needed: {$this->frontDesk->name}"], $this->manager->notifications()->pluck('data')->pluck('title')->all());
    }

    public function test_role_rule_gives_two_level_chain_and_full_approval_marks_attendance(): void
    {
        $req = $this->apply($this->paralegal, ['start_date' => '2026-11-27', 'end_date' => '2026-11-30']); // Fri–Mon, Sun off = 3 days
        $this->assertSame(3.0, $req->days);
        $this->assertSame(['reporting_manager', 'role'], $req->approvals->pluck('approver_type')->all());

        // Level 2 approver can't jump the queue.
        $this->assertFalse($this->leave->canAct($this->advocate, $req));

        $req = $this->leave->approve($req, $this->manager, 'OK from my side');
        $this->assertSame('pending', $req->status);
        $this->assertSame(2, $req->current_level);
        $this->assertTrue($this->leave->canAct($this->advocate, $req));
        $this->assertContains('Leave approved at level 1 of 2', $this->paralegal->notifications()->pluck('data')->pluck('title')->all());
        $this->assertContains("Leave approval needed: {$this->paralegal->name}", $this->advocate->notifications()->pluck('data')->pluck('title')->all());

        $req = $this->leave->approve($req, $this->advocate);
        $this->assertSame('approved', $req->status);
        $this->assertNotNull($req->decided_at);

        $days = StaffAttendance::where('user_id', $this->paralegal->id)->where('leave_request_id', $req->id)
            ->orderBy('work_date')->get();
        $this->assertSame(['2026-11-27', '2026-11-28', '2026-11-30'], $days->map(fn ($d) => $d->work_date->toDateString())->all());
        $this->assertTrue($days->every(fn ($d) => $d->status === 'on_leave'));

        $balance = $this->leave->balance($this->paralegal, $this->casual);
        $this->assertSame(3.0, $balance['used']);
        $this->assertSame(9.0, $balance['available']);
    }

    public function test_individual_rule_beats_role_rule(): void
    {
        $rule = LeaveApprovalRule::create(['name' => 'Amit → Admin directly', 'applies_to' => 'user', 'user_id' => $this->paralegal->id, 'is_active' => true]);
        $rule->steps()->create(['level' => 1, 'approver_type' => 'user', 'approver_user_id' => $this->admin->id]);

        $req = $this->apply($this->paralegal);

        $this->assertSame($rule->id, $req->leave_approval_rule_id);
        $this->assertEquals([$this->admin->id], $this->leave->currentApprovers($req)->pluck('id')->all());
    }

    public function test_level_with_nobody_to_approve_falls_back_to_admins(): void
    {
        $this->frontDesk->update(['reports_to_id' => null]);

        $req = $this->apply($this->frontDesk);

        $this->assertSame('fallback_admin', $req->approvals->first()->approver_type);
        $this->assertEquals([$this->admin->id], $this->leave->currentApprovers($req)->pluck('id')->all());
    }

    // ── Decisions & safeguards ────────────────────────────────────────

    public function test_rejection_needs_reason_ends_chain_and_tells_employee(): void
    {
        $req = $this->apply($this->paralegal);

        try {
            $this->leave->reject($req, $this->manager, '');
            $this->fail('Rejecting without a reason should fail');
        } catch (ValidationException) {
        }

        $req = $this->leave->reject($req, $this->manager, 'Month-end filing deadline');

        $this->assertSame('rejected', $req->status);
        $this->assertSame(['rejected', 'skipped'], $req->approvals->pluck('status')->all());
        $this->assertStringContainsString('Month-end filing deadline', $this->paralegal->notifications()->latest()->first()->data['body']);
        $this->assertSame(0.0, $this->leave->balance($this->paralegal, $this->casual)['pending']);
    }

    public function test_nobody_approves_their_own_leave_and_outsiders_cannot_act(): void
    {
        $req = $this->apply($this->manager); // manager reports to admin

        $this->assertFalse($this->leave->canAct($this->manager, $req));
        $this->assertFalse($this->leave->canAct($this->paralegal, $req));
        $this->expectException(ValidationException::class);
        $this->leave->approve($req, $this->manager);
    }

    public function test_super_admin_override_is_recorded(): void
    {
        $req = $this->apply($this->frontDesk); // waiting on the manager

        $req = $this->leave->approve($req, $this->admin, 'Manager on leave — approving');

        $this->assertSame('approved', $req->status);
        $this->assertTrue($req->approvals->first()->was_override);
        $this->assertSame($this->admin->id, $req->approvals->first()->acted_by);
    }

    public function test_overlap_and_balance_are_enforced_but_unpaid_leave_is_unlimited(): void
    {
        $this->apply($this->frontDesk);

        try {
            $this->apply($this->frontDesk, ['start_date' => '2026-11-24', 'end_date' => '2026-11-25']);
            $this->fail('Overlap should be rejected');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Overlaps', $e->errors()['start_date'][0]);
        }

        try {
            $this->apply($this->frontDesk, ['start_date' => '2026-12-01', 'end_date' => '2026-12-31']); // 27 days > 10 left
            $this->fail('Balance should be enforced');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Only 10 day(s) of Casual Leave left', $e->errors()['end_date'][0]);
        }

        $lop = $this->apply($this->frontDesk, ['leave_type_id' => $this->lop->id, 'start_date' => '2026-12-01', 'end_date' => '2026-12-31']);
        $this->assertSame(27.0, $lop->days);
    }

    public function test_cancelling_approved_future_leave_restores_attendance_and_balance(): void
    {
        $req = $this->leave->approve($this->apply($this->frontDesk), $this->manager);
        $this->assertSame(2, StaffAttendance::where('leave_request_id', $req->id)->count());

        $req = $this->leave->cancel($req, $this->frontDesk, 'Plans changed');

        $this->assertSame('cancelled', $req->status);
        $this->assertSame(0, StaffAttendance::where('leave_request_id', $req->id)->count());
        $this->assertSame(12.0, $this->leave->balance($this->frontDesk, $this->casual)['available']);
    }

    public function test_employee_cannot_cancel_leave_that_has_started_but_admin_can(): void
    {
        $req = $this->leave->approve($this->apply($this->frontDesk, ['start_date' => '2026-11-17', 'end_date' => '2026-11-18']), $this->manager);

        $this->assertFalse($this->leave->canCancel($this->frontDesk, $req));
        $this->assertTrue($this->leave->canCancel($this->admin, $req));
    }

    // ── Panel screens ─────────────────────────────────────────────────

    public function test_employee_applies_through_the_form_and_sees_balance_and_chain(): void
    {
        $this->actingAs($this->paralegal);

        $this->get(LeaveRequestResource::getUrl('create'))->assertOk()
            ->assertSee('Casual Leave — 12 of 12 days left');

        Livewire::test(CreateLeaveRequest::class)
            ->fillForm(['leave_type_id' => $this->casual->id, 'start_date' => '2026-11-23', 'end_date' => '2026-11-25', 'reason' => 'Travel'])
            ->assertSee('3 working days')
            ->assertSee('9 day(s) of Casual Leave left after this')
            ->assertSee('Level 1: Kavya Manager → Level 2: Adv. Priya Mehta')
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(1, LeaveRequest::where('user_id', $this->paralegal->id)->count());
    }

    public function test_form_shows_service_errors_on_the_right_field(): void
    {
        $this->actingAs($this->paralegal);

        Livewire::test(CreateLeaveRequest::class)
            ->fillForm(['leave_type_id' => $this->casual->id, 'start_date' => '2026-11-29', 'end_date' => '2026-11-29'])
            ->call('create')
            ->assertHasFormErrors(['start_date']);
    }

    public function test_approver_sees_queue_and_approves_from_the_list(): void
    {
        $req = $this->apply($this->frontDesk);
        $this->actingAs($this->manager);

        Livewire::test(ListLeaveRequests::class)
            ->assertSet('activeTab', 'awaiting')
            ->assertCanSeeTableRecords([$req])
            ->assertTableActionVisible('approve', $req)
            ->callTableAction('approve', $req, ['comment' => 'Enjoy'])
            ->assertHasNoTableActionErrors();

        $this->assertSame('approved', $req->fresh()->status);
        $this->assertNull(LeaveRequestResource::getNavigationBadge()); // queue is empty again
    }

    public function test_staff_only_see_their_own_and_assigned_requests(): void
    {
        $mine = $this->apply($this->frontDesk);
        $other = $this->apply($this->paralegal);
        $this->actingAs($this->frontDesk);

        Livewire::test(ListLeaveRequests::class)->set('activeTab', 'all')
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$other])
            ->assertTableActionHidden('approve', $mine);

        $this->get(LeaveRequestResource::getUrl('view', ['record' => $mine]))->assertOk()->assertSee('Approval chain');
    }

    public function test_setup_screens_are_hidden_from_staff(): void
    {
        $this->actingAs($this->paralegal)->get(LeaveTypeResource::getUrl('index'))->assertForbidden();
    }

    public function test_manager_sees_leave_types(): void
    {
        $this->actingAs($this->manager)->get(LeaveTypeResource::getUrl('index'))->assertOk()->assertSee('Casual Leave');
    }

    public function test_manager_sees_approval_rules(): void
    {
        $this->actingAs($this->manager)->get(LeaveApprovalRuleResource::getUrl('index'))->assertOk()
            ->assertSee('Paralegals — manager then advocate')
            ->assertSee('1. Reporting manager → 2. Any advocate');
    }

    public function test_admin_sets_up_role_and_individual_allowances(): void
    {
        $this->actingAs($this->admin);
        $qcRole = Role::where('name', 'quality_check')->first();

        Livewire::test(EntitlementsRelationManager::class, ['ownerRecord' => $this->casual, 'pageClass' => EditLeaveType::class])
            ->callTableAction('create', data: ['applies_to' => 'role', 'role_id' => $qcRole->id, 'days_per_year' => 10])
            ->assertHasNoTableActionErrors()
            ->callTableAction('create', data: ['applies_to' => 'user', 'user_id' => $this->paralegal->id, 'days_per_year' => 14])
            ->assertHasNoTableActionErrors()
            ->callTableAction('create', data: ['applies_to' => 'role', 'role_id' => $qcRole->id, 'days_per_year' => 5])
            ->assertHasTableActionErrors(['role_id']); // duplicate role allowance

        $this->assertSame(14.0, $this->leave->entitlement($this->paralegal, $this->casual));
    }

    public function test_admin_builds_a_multi_level_rule_and_duplicates_are_blocked(): void
    {
        $this->actingAs($this->admin);
        $qcRole = Role::where('name', 'quality_check')->first();
        $managerRole = Role::where('name', 'manager')->first();

        Livewire::test(CreateLeaveApprovalRule::class)
            ->fillForm(['name' => 'QC team', 'applies_to' => 'role', 'role_id' => $qcRole->id, 'is_active' => true])
            ->set('data.steps', [
                ['approver_type' => 'reporting_manager'],
                ['approver_type' => 'role', 'approver_role_id' => $managerRole->id],
                ['approver_type' => 'user', 'approver_user_id' => $this->admin->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $rule = LeaveApprovalRule::where('name', 'QC team')->firstOrFail();
        $this->assertSame(['reporting_manager', 'role', 'user'], $rule->steps->pluck('approver_type')->all());

        Livewire::test(CreateLeaveApprovalRule::class)
            ->fillForm(['name' => 'QC again', 'applies_to' => 'role', 'role_id' => $qcRole->id, 'is_active' => true])
            ->set('data.steps', [['approver_type' => 'reporting_manager']])
            ->call('create')
            ->assertHasFormErrors(['applies_to']);
    }

    protected function frontDeskOnLeaveToday(): void
    {
        $this->leave->approve($this->apply($this->frontDesk, ['start_date' => '2026-11-17', 'end_date' => '2026-11-17']), $this->manager);
    }

    public function test_manager_dashboard_lists_people_on_leave(): void
    {
        $this->frontDeskOnLeaveToday();

        $this->actingAs($this->manager)->get('/admin')->assertOk()->assertSee('On Leave')->assertSee($this->frontDesk->name);
    }

    public function test_employee_dashboard_clock_shows_on_leave(): void
    {
        $this->frontDeskOnLeaveToday();

        $this->actingAs($this->frontDesk)->get('/admin')->assertOk()
            ->assertSee('On approved leave today')
            ->assertSee('Clock In Anyway');
    }
}
