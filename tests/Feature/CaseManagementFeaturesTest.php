<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\StaffPerformance;
use App\Filament\Resources\AppointmentResource\Pages\ListAppointments;
use App\Filament\Resources\AuditLogResource;
use App\Filament\Resources\FileCaseResource;
use App\Filament\Resources\FileCaseResource\Pages\CreateFileCase;
use App\Filament\Resources\FileCaseResource\Pages\EditFileCase;
use App\Filament\Resources\FileCaseResource\Pages\ListFileCases;
use App\Filament\Resources\TaskResource;
use App\Filament\Resources\TaskResource\Pages\CreateTask;
use App\Filament\Resources\TaskResource\Pages\ListTasks;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Filament\Widgets\AttendanceClockWidget;
use App\Filament\Widgets\MyTasksWidget;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\FileCase;
use App\Models\StaffAttendance;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkflowTemplate;
use App\Models\WorkflowTransition;
use App\Services\WorkflowEngine;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\WorkflowTemplateSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class CaseManagementFeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $manager;

    protected User $advocate;

    protected User $paralegal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, WorkflowTemplateSeeder::class, DemoDataSeeder::class]);

        $this->admin = User::where('email', 'admin@lextrack.test')->firstOrFail();
        $this->manager = User::where('email', 'manager@lextrack.test')->firstOrFail();
        $this->advocate = User::where('email', 'advocate@lextrack.test')->firstOrFail();
        $this->paralegal = User::where('email', 'paralegal@lextrack.test')->firstOrFail();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    // ── Pages render for every role ───────────────────────────────────

    public function test_all_main_pages_render_for_admin(): void
    {
        $this->actingAs($this->admin);
        $file = FileCase::first();
        $task = Task::first();

        foreach ([
            '/admin',
            FileCaseResource::getUrl('index'),
            FileCaseResource::getUrl('view', ['record' => $file]),
            FileCaseResource::getUrl('edit', ['record' => $file]),
            FileCaseResource::getUrl('create'),
            TaskResource::getUrl('index'),
            TaskResource::getUrl('view', ['record' => $task]),
            TaskResource::getUrl('edit', ['record' => $task]),
            '/admin/appointments',
            UserResource::getUrl('index'),
            UserResource::getUrl('view', ['record' => $this->paralegal]),
            AuditLogResource::getUrl('index'),
            StaffPerformance::getUrl(),
            '/admin/my-attendance',
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_staff_dashboard_shows_personal_widgets_and_hides_office_ones(): void
    {
        $this->actingAs($this->paralegal)
            ->get('/admin')
            ->assertOk()
            ->assertSee('My Open Tasks')
            ->assertSee('My Tasks')
            ->assertSee('Attendance')
            ->assertDontSee('Active Case Files');
    }

    // ── Dashboard tiles link to matching filtered lists ───────────────

    public function test_dashboard_tiles_link_to_filtered_registry_with_matching_counts(): void
    {
        $this->actingAs($this->admin);
        FileCase::first()->update(['status' => 'Pending Approval']);

        $html = $this->get('/admin')->assertOk()->getContent();
        $this->assertStringContainsString('activeTab=pending_approval', html_entity_decode($html));
        $this->assertStringContainsString('activeTab=active', html_entity_decode($html));

        $pending = FileCase::where('status', 'Pending Approval')->count();
        Livewire::withQueryParams(['activeTab' => 'pending_approval'])
            ->test(ListFileCases::class)
            ->assertCountTableRecords($pending);

        Livewire::withQueryParams(['activeTab' => 'active'])
            ->test(ListFileCases::class)
            ->assertCountTableRecords(FileCase::where('status', '!=', 'Completed')->count());
    }

    public function test_pipeline_chart_bars_link_to_registry_filtered_by_that_stage(): void
    {
        $this->actingAs($this->admin);

        $widget = Livewire::test(\App\Filament\Widgets\FilesByStageChart::class);
        $data = (fn () => $this->getData())->call($widget->instance());
        $dataset = $data['datasets'][0];

        $this->assertCount(count($data['labels']), $dataset['urls']);
        $this->assertSame(3, array_sum($dataset['data'])); // all 3 demo files are on the default workflow

        foreach ($dataset['urls'] as $i => $url) {
            parse_str(parse_url($url, PHP_URL_QUERY), $params);
            $stageId = $params['tableFilters']['current_stage_id']['value'];

            Livewire::withQueryParams($params)
                ->test(ListFileCases::class)
                ->assertCountTableRecords($dataset['data'][$i])
                ->assertCanSeeTableRecords(FileCase::where('current_stage_id', $stageId)->get());
        }

        // Switching workflow in the dropdown swaps bars and links.
        $saleDeed = WorkflowTemplate::where('name', 'Registration — Sale Deed')->first();
        $widget->set('filter', (string) $saleDeed->id);
        $data = (fn () => $this->getData())->call($widget->instance());
        $this->assertSame('Intake & Document Collection', $data['labels'][0]);
        $this->assertSame(0, array_sum($data['datasets'][0]['data']));

        $this->get('/admin')->assertOk()->assertSee('Case Pipeline')
            ->assertSee('window.location.href = url', false);
    }

    public function test_registry_status_tabs_filter_accurately(): void
    {
        $this->actingAs($this->admin);
        $files = FileCase::all();
        $files[0]->update(['status' => 'Completed', 'completed_at' => now()]);

        Livewire::test(ListFileCases::class)
            ->set('activeTab', 'completed')
            ->assertCanSeeTableRecords([$files[0]])
            ->assertCanNotSeeTableRecords([$files[1], $files[2]])
            ->set('activeTab', 'all')
            ->assertCountTableRecords(FileCase::count());
    }

    // ── Search across property / personnel / file type / client ───────

    public function test_registry_search_covers_property_personnel_type_and_client(): void
    {
        $this->actingAs($this->admin);
        $file1 = FileCase::where('case_no', 'LXT-2026-0001')->first(); // Hitech City, Priya Mehta, Kavitha Reddy
        $file2 = FileCase::where('case_no', 'LXT-2026-0002')->first(); // Chennai villa, no advocate

        // property address, advocate, paralegal, client, property type, multi-word
        foreach (['Hitech', 'Priya', 'Amit Kumar', 'Kavitha', 'Apartment', 'Priya Hitech'] as $term) {
            Livewire::test(ListFileCases::class)
                ->searchTable($term)
                ->assertCanSeeTableRecords([$file1])
                ->assertCanNotSeeTableRecords([$file2]);
        }

        // file type (workflow template): all demo files share the bank-loan
        // template; a sale-deed file only matches its own type.
        $saleDeed = $file2->replicate(['case_no']);
        $saleDeed->case_no = FileCase::nextCaseNumber();
        $saleDeed->workflow_template_id = WorkflowTemplate::where('name', 'Registration — Sale Deed')->value('id');
        $saleDeed->loan_type = null;      // registrations don't involve a loan
        $saleDeed->bank_name = null;
        $saleDeed->loan_amount = null;
        $saleDeed->save();

        Livewire::test(ListFileCases::class)
            ->searchTable('Sale Deed')
            ->assertCanSeeTableRecords([$saleDeed])
            ->assertCanNotSeeTableRecords([$file1, $file2]);

        Livewire::test(ListFileCases::class)
            ->searchTable('Bank Loan')
            ->assertCanSeeTableRecords([$file1, $file2])
            ->assertCanNotSeeTableRecords([$saleDeed]);
    }

    // ── Loan type optional ────────────────────────────────────────────

    public function test_file_can_be_created_without_loan_type(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateFileCase::class)
            ->fillForm([
                'client_id' => Client::first()->id,
                'workflow_template_id' => WorkflowTemplate::where('name', 'Registration — Sale Deed')->value('id'),
                'property_type' => 'Residential',
                'loan_type' => null,
                'case_worker_id' => User::where('email', 'caseworker@lextrack.test')->value('id'),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $file = FileCase::latest('id')->first();
        $this->assertNull($file->loan_type);
        $this->assertSame('Intake & Document Collection', $file->currentStage->name);
        $this->assertSame($this->admin->id, $file->created_by);
    }

    // ── Edits persist; template locked; updated_by stamped ────────────

    public function test_file_edits_persist_and_record_who_updated(): void
    {
        $file = FileCase::where('case_no', 'LXT-2026-0001')->first();
        $originalTemplate = $file->workflow_template_id;
        $this->actingAs($this->manager);

        Livewire::test(EditFileCase::class, ['record' => $file->getRouteKey()])
            ->fillForm(['notes' => 'Updated note', 'loan_type' => null, 'priority' => 'Low'])
            ->call('save')
            ->assertHasNoFormErrors();

        $file->refresh();
        $this->assertSame('Updated note', $file->notes);
        $this->assertNull($file->loan_type);
        $this->assertSame('Low', $file->priority);
        $this->assertSame($this->manager->id, $file->updated_by);
        $this->assertSame($originalTemplate, $file->workflow_template_id);
        $this->assertTrue(Activity::where('subject_id', $file->id)->where('subject_type', $file->getMorphClass())
            ->where('causer_id', $this->manager->id)->where('event', 'updated')->exists());
    }

    // ── Strict task assignment ────────────────────────────────────────

    public function test_non_assigner_cannot_assign_task_to_someone_else(): void
    {
        $this->actingAs($this->paralegal);

        Livewire::test(CreateTask::class)
            ->fillForm(['title' => 'Sneaky', 'assignee_id' => $this->advocate->id, 'priority' => 'Low', 'status' => 'Pending'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame($this->paralegal->id, Task::where('title', 'Sneaky')->value('assignee_id'));
    }

    public function test_assigner_can_assign_and_reassign_with_history(): void
    {
        $this->actingAs($this->manager);
        $file = FileCase::first();

        Livewire::test(CreateTask::class)
            ->fillForm(['title' => 'Draft deed', 'file_case_id' => $file->id, 'assignee_id' => $this->paralegal->id, 'priority' => 'High', 'status' => 'Pending'])
            ->call('create')
            ->assertHasNoFormErrors();

        $task = Task::where('title', 'Draft deed')->firstOrFail();
        $this->assertSame($this->paralegal->id, $task->assignee_id);
        $this->assertSame($this->manager->id, $task->assigned_by);
        $this->assertSame($file->current_stage_id, $task->workflow_stage_id);

        Livewire::test(ListTasks::class)
            ->set('activeTab', 'all')
            ->callTableAction('reassign', $task, ['assignee_id' => $this->advocate->id, 'note' => 'Needs advocate'])
            ->assertHasNoTableActionErrors();

        $task->refresh();
        $this->assertSame($this->advocate->id, $task->assignee_id);
        $latest = $task->assignments()->first();
        $this->assertSame($this->paralegal->id, $latest->from_user_id);
        $this->assertSame($this->advocate->id, $latest->to_user_id);
        $this->assertSame($this->manager->id, $latest->assigned_by);
        $this->assertSame('Needs advocate', $latest->note);
    }

    public function test_staff_only_see_their_own_tasks_and_my_tasks_widget_is_personal(): void
    {
        $this->actingAs($this->paralegal);
        $mine = Task::where('assignee_id', $this->paralegal->id)->get();
        $others = Task::where('assignee_id', '!=', $this->paralegal->id)->get();
        $this->assertNotEmpty($others);

        Livewire::test(ListTasks::class)->set('activeTab', 'all')
            ->assertCanSeeTableRecords($mine)
            ->assertCanNotSeeTableRecords($others);

        Livewire::test(MyTasksWidget::class)
            ->assertCanSeeTableRecords($mine->whereIn('status', ['Pending', 'In Progress']))
            ->assertCanNotSeeTableRecords($others);

        // Other people's tasks are outside the paralegal's query entirely.
        $this->get(TaskResource::getUrl('view', ['record' => $others->first()]))->assertNotFound();
    }

    public function test_task_details_popup_and_completion_tracking(): void
    {
        $this->actingAs($this->paralegal);
        $task = Task::where('assignee_id', $this->paralegal->id)->where('status', 'Pending')->firstOrFail();

        Livewire::test(ListTasks::class)
            ->mountTableAction('details', $task)
            ->assertSee('Assignment History')
            ->assertSee('Open File')
            ->assertSee($task->fileCase->currentStage->name);

        Livewire::test(ListTasks::class)
            ->callTableAction('start', $task)
            ->callTableAction('complete', $task, ['completion_note' => 'Done at SRO']);

        $task->refresh();
        $this->assertSame('Completed', $task->status);
        $this->assertNotNull($task->started_at);
        $this->assertNotNull($task->completed_at);
        $this->assertSame($this->paralegal->id, $task->completed_by);
    }

    // ── Appointments edit fix + new columns ───────────────────────────

    public function test_appointment_edit_saves_and_persists(): void
    {
        $this->actingAs($this->admin);
        $appt = Appointment::where('status', 'scheduled')->firstOrFail();

        Livewire::test(ListAppointments::class)
            ->set('activeTab', 'all')
            ->callTableAction('edit', $appt, data: [
                'purpose' => 'Collect society NOC',
                'staff_id' => $this->paralegal->id,
                'status' => 'scheduled',
            ])
            ->assertHasNoTableActionErrors();

        $appt->refresh();
        $this->assertSame('Collect society NOC', $appt->purpose);
        $this->assertSame($this->paralegal->id, $appt->staff_id);
        $this->assertSame($this->admin->id, $appt->updated_by);
    }

    public function test_appointment_list_shows_sourcing_purpose_and_file_link(): void
    {
        $this->actingAs($this->admin);
        $appt = Appointment::whereHas('fileCase', fn ($q) => $q->whereNotNull('sourced_by'))->firstOrFail();
        $appt->update(['purpose' => 'Discuss title gap']);

        Livewire::test(ListAppointments::class)
            ->set('activeTab', 'all')
            ->assertSee($appt->fileCase->sourced_by)
            ->assertSee('Discuss title gap')
            ->assertSee(FileCaseResource::getUrl('view', ['record' => $appt->fileCase]));
    }

    // ── Workflow: stage names, completion, audit ──────────────────────

    public function test_sale_deed_workflow_has_named_stages(): void
    {
        $stages = WorkflowTemplate::where('name', 'Registration — Sale Deed')->firstOrFail()->stages()->pluck('name')->all();

        $this->assertContains('Sale Deed Drafting', $stages);
        $this->assertContains('Draft Quality Check', $stages);
        $this->assertContains('Sub-Registrar Submission & Execution', $stages);
        $this->assertCount(10, $stages);
    }

    public function test_reaching_final_stage_sets_completed_at_and_audits(): void
    {
        $this->actingAs($this->admin);
        $file = FileCase::where('case_no', 'LXT-2026-0003')->first();
        $engine = app(WorkflowEngine::class);

        // Walk the file to the end, approving any gates.
        for ($i = 0; $i < 10 && $file->status !== 'Completed'; $i++) {
            $transition = WorkflowTransition::where('from_stage_id', $file->current_stage_id)
                ->whereHas('toStage', fn ($q) => $q->where('order', '>', $file->currentStage->order))->first();
            $result = $engine->requestTransition($file, $transition, $this->admin);
            if ($result instanceof \App\Models\FileApproval) {
                $engine->decide($result, 'approved', $this->admin);
            }
            $file->refresh();
        }

        $this->assertSame('Completed', $file->status);
        $this->assertNotNull($file->completed_at);
        $this->assertTrue(Activity::where('log_name', 'workflow')->where('event', 'stage_moved')->where('subject_id', $file->id)->exists());

        $this->actingAs($this->manager)->get(StaffPerformance::getUrl())->assertOk()->assertSee('Stage durations');
    }

    // ── Attendance widget ─────────────────────────────────────────────

    public function test_dashboard_attendance_widget_clock_in_break_and_out(): void
    {
        $this->actingAs($this->paralegal);
        StaffAttendance::where('user_id', $this->paralegal->id)->whereDate('work_date', today())->delete();

        Livewire::test(AttendanceClockWidget::class)
            ->assertSee('Clock In')
            ->call('clockIn')
            ->call('startBreak')
            ->call('endBreak')
            ->call('clockOut');

        $row = StaffAttendance::where('user_id', $this->paralegal->id)->whereDate('work_date', today())->firstOrFail();
        $this->assertNotNull($row->clock_in);
        $this->assertNotNull($row->clock_out);
        $this->assertCount(1, $row->breaks);
    }

    // ── Super admin security ──────────────────────────────────────────

    public function test_super_admin_password_reset_is_audited_without_the_password(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(ListUsers::class)
            ->callTableAction('reset_password', $this->paralegal, [
                'password' => 'N3w-secret-pass',
                'password_confirmation' => 'N3w-secret-pass',
                'sign_out' => true,
                'reason' => 'User locked out',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertTrue(Hash::check('N3w-secret-pass', $this->paralegal->fresh()->password));
        $this->assertNotNull($this->paralegal->fresh()->password_changed_at);

        $entries = Activity::where('subject_id', $this->paralegal->id)->where('log_name', 'security')->get();
        $this->assertTrue($entries->contains(fn ($a) => $a->event === 'password_changed' && $a->causer_id === $this->admin->id));
        $this->assertTrue($entries->contains(fn ($a) => $a->event === 'sessions_terminated'));
        $this->assertStringNotContainsString('N3w-secret-pass', Activity::all()->toJson());
    }

    public function test_suspending_a_user_blocks_panel_access(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(ListUsers::class)
            ->callTableAction('suspend', $this->paralegal, ['reason' => 'Left the firm'])
            ->assertHasNoTableActionErrors();

        $this->assertSame('suspended', $this->paralegal->fresh()->status);
        $this->assertFalse($this->paralegal->fresh()->canAccessPanel(Filament::getPanel('admin')));
    }

    public function test_staff_cannot_reach_user_management_or_audit_log(): void
    {
        $this->actingAs($this->paralegal);
        $this->get(UserResource::getUrl('index'))->assertForbidden();
    }

    public function test_staff_cannot_reach_audit_log(): void
    {
        $this->actingAs($this->paralegal);
        $this->get(AuditLogResource::getUrl('index'))->assertForbidden();
    }

    public function test_manager_manages_staff_but_not_admins_or_security(): void
    {
        $this->actingAs($this->manager);

        $this->assertTrue(UserResource::canEdit($this->paralegal));
        $this->assertFalse(UserResource::canEdit($this->admin));
        $this->assertFalse(UserResource::canDelete($this->paralegal));
        $this->assertFalse(AuditLogResource::canViewAny());

        Livewire::test(ListUsers::class)
            ->assertTableActionHidden('reset_password', $this->paralegal)
            ->assertTableActionHidden('suspend', $this->paralegal);
    }

    public function test_audit_log_is_read_only_even_for_admin(): void
    {
        $this->actingAs($this->admin);
        $entry = Activity::first() ?? activity()->log('seed');

        $this->assertFalse(AuditLogResource::canEdit($entry));
        $this->assertFalse(AuditLogResource::canDelete($entry));
        $this->assertFalse(AuditLogResource::canDeleteAny());
        $this->assertFalse(AuditLogResource::canCreate());
    }

    public function test_case_numbers_never_collide_after_deletion(): void
    {
        $last = FileCase::orderByDesc('case_no')->first();
        FileCase::where('case_no', 'LXT-2026-0001')->delete();

        $next = FileCase::nextCaseNumber();
        $this->assertFalse(FileCase::where('case_no', $next)->exists());
        $this->assertGreaterThan($last->case_no, $next);
    }
}
