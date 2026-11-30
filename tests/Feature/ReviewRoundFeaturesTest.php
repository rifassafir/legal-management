<?php

namespace Tests\Feature;

use App\Filament\Resources\FileCaseResource;
use App\Filament\Resources\FileCaseResource\Pages\CreateFileCase;
use App\Filament\Resources\FileCaseResource\Pages\EditFileCase;
use App\Filament\Resources\FileCaseResource\Pages\ListFileCases;
use App\Filament\Resources\FileCaseResource\Pages\ViewFileCase;
use App\Filament\Resources\FileCaseResource\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\TaskResource\Pages\EditTask;
use App\Filament\Resources\TaskResource\Pages\ListTasks;
use App\Models\Client;
use App\Models\FileCase;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\StaffAttendance;
use App\Models\Task;
use App\Models\TaskTimeEntry;
use App\Models\User;
use App\Models\WorkflowTemplate;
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
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ReviewRoundFeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $manager;

    protected User $paralegal;

    protected User $frontDesk;

    protected User $caseWorker;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-23 10:00:00'); // Monday

        $this->seed([RolesAndPermissionsSeeder::class, WorkflowTemplateSeeder::class, DemoDataSeeder::class, LeaveSeeder::class]);
        DatabaseNotification::query()->delete();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $u = fn ($e) => User::where('email', "{$e}@lextrack.test")->firstOrFail();
        [$this->admin, $this->manager, $this->paralegal, $this->frontDesk, $this->caseWorker]
            = [$u('admin'), $u('manager'), $u('paralegal'), $u('frontdesk'), $u('caseworker')];
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function at(string $time): void
    {
        Carbon::setTestNow('2026-11-23 '.$time);
    }

    protected function newTask(string $title, ?User $assignee = null): Task
    {
        return Task::create([
            'title' => $title, 'assignee_id' => ($assignee ?? $this->paralegal)->id,
            'file_case_id' => FileCase::where('case_no', 'LXT-2026-0001')->value('id'), 'status' => 'Pending',
        ]);
    }

    // ── 1. Task timer ─────────────────────────────────────────────────

    public function test_starting_an_urgent_task_auto_pauses_the_current_one_and_time_is_not_double_counted(): void
    {
        $this->actingAs($this->paralegal);
        $a = $this->newTask('Draft title report');
        $b = $this->newTask('URGENT: client call-back');

        $this->at('10:00:00'); $a->update(['status' => 'In Progress']);
        $this->at('10:30:00'); $b->update(['status' => 'In Progress']);           // urgent work arrives

        $this->assertSame('Paused', $a->fresh()->status);
        $this->assertSame(1, TaskTimeEntry::where('user_id', $this->paralegal->id)->whereNull('ended_at')->count());
        $this->assertSame('auto_paused', $a->timeEntries()->first()->end_reason);

        $this->at('10:50:00'); $b->update(['status' => 'Completed']);
        $this->at('11:00:00'); $a->fresh()->update(['status' => 'In Progress']);   // back to A after 30 min
        $this->at('11:15:00'); $a->fresh()->update(['status' => 'Completed']);

        $a->refresh(); $b->refresh();
        $this->assertSame(45 * 60, $a->activeSeconds());   // 30 + 15
        $this->assertSame(30 * 60, $a->pausedSeconds());   // 10:30–11:00, not worked
        $this->assertSame(20 * 60, $b->activeSeconds());

        // Employee total = real working time (30 + 20 + 15), file total = same.
        $this->assertSame(65 * 60, (int) TaskTimeEntry::where('user_id', $this->paralegal->id)->sum('duration_seconds'));
        $this->assertSame(65 * 60, (int) TaskTimeEntry::where('file_case_id', $a->file_case_id)->sum('duration_seconds'));

        // Audit trail tells the story, with paused time as its own figure.
        $events = Activity::where('subject_type', $a->getMorphClass())->where('subject_id', $a->id)->where('log_name', 'task')
            ->whereNotNull('event')->where('event', 'like', 'timer_%')->orderBy('id')->get();
        $this->assertSame(['timer_started', 'timer_auto_paused', 'timer_resumed', 'timer_completed'], $events->pluck('event')->all());
        $this->assertStringContainsString('URGENT: client call-back', $events[1]->description);
        $this->assertSame('30m', $events[2]->properties['paused_for']);
    }

    public function test_status_change_from_the_edit_form_follows_the_same_rules(): void
    {
        $this->actingAs($this->paralegal);
        $a = $this->newTask('A'); $b = $this->newTask('B');
        $a->update(['status' => 'In Progress']);

        Livewire::test(EditTask::class, ['record' => $b->getRouteKey()])
            ->fillForm(['status' => 'In Progress'])->call('save')->assertHasNoFormErrors();

        $this->assertSame('Paused', $a->fresh()->status);
        $this->assertNotNull($b->fresh()->runningEntry());
    }

    public function test_break_clock_out_and_reassignment_stop_the_timer(): void
    {
        $this->actingAs($this->paralegal);
        $a = $this->newTask('A');
        StaffAttendance::where('user_id', $this->paralegal->id)->whereDate('work_date', today())->delete();
        $day = StaffAttendance::create(['user_id' => $this->paralegal->id, 'work_date' => today()->toDateString(), 'work_mode' => 'office']);
        $day->markClockIn(['work_mode' => 'office']);

        $a->update(['status' => 'In Progress']);
        $day->startBreak();
        $this->assertSame('Paused', $a->fresh()->status);
        $this->assertSame('break', $a->timeEntries()->latest('id')->first()->end_reason);

        $day->endOpenBreak();
        $a->fresh()->update(['status' => 'In Progress']);
        $day->fresh()->markClockOut();
        $this->assertSame('clock_out', $a->timeEntries()->latest('id')->first()->end_reason);

        $this->actingAs($this->manager);
        $a->fresh()->update(['status' => 'In Progress']);
        $a->fresh()->update(['assignee_id' => $this->caseWorker->id]);
        $this->assertSame('Paused', $a->fresh()->status);
        $this->assertSame('reassigned', $a->timeEntries()->latest('id')->first()->end_reason);
        $this->assertNull(TaskTimeEntry::whereNull('ended_at')->where('task_id', $a->id)->first());
        $this->assertNull(TaskTimeEntry::whereNull('ended_at')->where('user_id', $this->paralegal->id)->first());
    }

    public function test_task_screens_offer_start_pause_resume_and_warn_before_auto_pausing(): void
    {
        $this->actingAs($this->paralegal);
        $a = $this->newTask('Running one'); $b = $this->newTask('Next one');
        $a->update(['status' => 'In Progress']);

        Livewire::test(ListTasks::class)
            ->assertTableActionVisible('pause', $a)
            ->assertTableActionHidden('start', $a)
            ->mountTableAction('start', $b)
            ->assertSee('"Running one" is running')
            ->assertSee('It will be paused');

        Livewire::test(ListTasks::class)->callTableAction('pause', $a);
        Livewire::test(ListTasks::class)
            ->assertTableActionVisible('start', $a->fresh())
            ->callTableAction('start', $a->fresh());
        $this->assertSame('In Progress', $a->fresh()->status);

        $this->get('/admin')->assertOk()->assertSee('data-running-timer', false)->assertSee('Running one');
    }

    // ── 2. Case worker ────────────────────────────────────────────────

    public function test_new_files_need_a_case_worker_who_is_notified(): void
    {
        $this->actingAs($this->frontDesk);
        $data = [
            'client_id' => Client::first()->id,
            'workflow_template_id' => WorkflowTemplate::where('is_default', true)->value('id'),
            'property_type' => 'Residential',
        ];

        Livewire::test(CreateFileCase::class)->fillForm($data)->call('create')
            ->assertHasFormErrors(['case_worker_id' => 'required']);

        Livewire::test(CreateFileCase::class)->fillForm($data + ['case_worker_id' => $this->caseWorker->id])->call('create')
            ->assertHasNoFormErrors();

        $file = FileCase::latest('id')->first();
        $this->assertSame($this->caseWorker->id, $file->case_worker_id);
        $this->assertContains("You're the case worker on {$file->case_no}", $this->caseWorker->notifications()->pluck('data')->pluck('title')->all());
    }

    public function test_case_worker_without_phone_gets_a_warning(): void
    {
        $this->actingAs($this->frontDesk);

        Livewire::test(CreateFileCase::class)
            ->fillForm(['case_worker_id' => $this->paralegal->id]) // demo paralegal has no phone
            ->assertSee('This person has no phone number');
    }

    public function test_only_managers_change_case_worker_and_bulk_handover_is_audited(): void
    {
        $file = FileCase::where('case_no', 'LXT-2026-0001')->first();

        $this->actingAs($this->paralegal);
        Livewire::test(EditFileCase::class, ['record' => $file->getRouteKey()])
            ->assertFormFieldIsDisabled('case_worker_id')
            ->set('data.case_worker_id', $this->paralegal->id)->call('save');
        $this->assertSame($this->caseWorker->id, $file->fresh()->case_worker_id);

        $this->actingAs($this->manager);
        $files = FileCase::where('case_worker_id', $this->caseWorker->id)->get();
        Livewire::test(ListFileCases::class)
            ->callTableBulkAction('bulk_change_case_worker', $files, data: ['case_worker_id' => $this->paralegal->id, 'reason' => 'Ritu on long leave'])
            ->assertHasNoTableBulkActionErrors();

        $this->assertSame(0, FileCase::where('case_worker_id', $this->caseWorker->id)->count());
        $this->assertSame(2, Activity::where('event', 'case_worker_changed')->where('properties->reason', 'Ritu on long leave')->count());
        $this->assertCount(2, $this->paralegal->notifications()->get()->filter(fn ($n) => str_contains($n->data['title'], "You're the case worker")));
    }

    public function test_case_worker_is_searchable_filterable_and_shown_on_file_and_task(): void
    {
        $this->actingAs($this->admin);
        $file = FileCase::where('case_no', 'LXT-2026-0001')->first();
        $other = FileCase::where('case_no', 'LXT-2026-0002')->first();

        Livewire::test(ListFileCases::class)->searchTable('Ritu')
            ->assertCanSeeTableRecords([$file])->assertCanNotSeeTableRecords([$other]);

        $this->get(FileCaseResource::getUrl('view', ['record' => $file]))->assertOk()
            ->assertSee('Case Worker (client POC)')->assertSee('Ritu Sharma')->assertSee('tel:+919848022334', false);

        $this->actingAs($this->caseWorker);
        Livewire::test(ListFileCases::class)->filterTable('my_case_files', true)
            ->assertCanSeeTableRecords([$file])->assertCanNotSeeTableRecords([$other]);
    }

    // ── 3. Document notes & client PDF ────────────────────────────────

    public function test_document_notes_are_editable_inline_and_printed_with_case_worker_poc(): void
    {
        config(['firm.name' => 'Mehta & Associates', 'firm.phone' => '+91-40-2345-6789']);
        $this->actingAs($this->paralegal);
        $file = FileCase::where('case_no', 'LXT-2026-0001')->first();
        $ec = $file->documents()->create(['name' => 'Encumbrance Certificate', 'is_received' => false]);

        Livewire::test(DocumentsRelationManager::class, ['ownerRecord' => $file, 'pageClass' => ViewFileCase::class])
            ->call('updateTableColumnState', 'notes', (string) $ec->id, 'Sy. No. 123/4, 2005 to date');
        $this->assertSame('Sy. No. 123/4, 2005 to date', $ec->fresh()->notes);

        $this->get(route('filament.admin.files.documents-report', ['fileCase' => $file]))->assertOk()
            ->assertSeeInOrder(['Mehta &amp; Associates', 'LXT-2026-0001', 'Kavitha Reddy', 'Your point of contact', 'Ritu Sharma', 'Case Worker', '+91-98480-22334'], false)
            ->assertSee('contact Ritu directly first')
            ->assertSee('call our office on +91-40-2345-6789')
            ->assertSee('Details / notes')
            ->assertSee('Sy. No. 123/4, 2005 to date');
    }

    // ── 5. Leave cancellation cutoff ──────────────────────────────────

    protected function approvedLeave(string $start, string $end): LeaveRequest
    {
        $svc = app(LeaveService::class);
        $req = $svc->submit($this->frontDesk, ['leave_type_id' => LeaveType::where('code', 'CL')->value('id'), 'start_date' => $start, 'end_date' => $end]);

        return $svc->approve($req, $this->manager);
    }

    public function test_self_cancel_until_the_start_then_request_and_approver_decides(): void
    {
        $svc = app(LeaveService::class);
        $req = $this->approvedLeave('2026-11-25', '2026-11-27'); // Wed–Fri

        Carbon::setTestNow('2026-11-24 23:59:00');
        $this->assertTrue($svc->canCancel($this->frontDesk, $req));

        Carbon::setTestNow('2026-11-25 00:00:00');               // cutoff reached
        $this->assertFalse($svc->canCancel($this->frontDesk, $req));
        try {
            $svc->cancel($req, $this->frontDesk);
            $this->fail('Should be blocked after cutoff');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Request cancellation', $e->errors()['status'][0]);
        }

        $this->assertTrue($svc->canRequestCancellation($this->frontDesk, $req));
        $req = $svc->requestCancellation($req, $this->frontDesk, 'Family emergency resolved');
        $this->assertContains('Leave cancellation requested: Neha Singh', $this->manager->notifications()->pluck('data')->pluck('title')->all());
        $this->assertTrue($svc->canReviewCancellation($this->manager, $req));
        $this->assertFalse($svc->canReviewCancellation($this->frontDesk, $req));

        // Accepted on the start day → nothing taken yet → full cancel.
        $req = $svc->approveCancellation($req, $this->manager);
        $this->assertSame('cancelled', $req->status);
        $this->assertSame(0, StaffAttendance::where('leave_request_id', $req->id)->count());
    }

    public function test_cancelling_mid_leave_ends_it_early_and_returns_unused_days(): void
    {
        $svc = app(LeaveService::class);
        $req = $this->approvedLeave('2026-11-25', '2026-11-28'); // Wed–Sat = 4 days

        Carbon::setTestNow('2026-11-27 11:00:00');               // Friday, mid-leave
        $req = $svc->requestCancellation($req, $this->frontDesk, 'Back early');
        $req = $svc->approveCancellation($req, $this->manager, 'Welcome back');

        $this->assertSame('approved', $req->status);
        $this->assertSame('2026-11-26', $req->end_date->toDateString()); // Wed + Thu taken
        $this->assertSame(2.0, $req->days);
        $this->assertSame(['2026-11-25', '2026-11-26'], StaffAttendance::where('leave_request_id', $req->id)->orderBy('work_date')->get()
            ->map(fn ($d) => $d->work_date->toDateString())->all());
        $this->assertSame(10.0, $svc->balance($this->frontDesk, LeaveType::where('code', 'CL')->first())['available']);
    }

    public function test_cutoff_time_is_configurable_and_requests_can_be_declined(): void
    {
        config(['leave.cancel_cutoff' => '09:30']);
        $svc = app(LeaveService::class);
        $req = $this->approvedLeave('2026-11-25', '2026-11-25');

        Carbon::setTestNow('2026-11-25 09:15:00');
        $this->assertTrue($svc->canCancel($this->frontDesk, $req));
        Carbon::setTestNow('2026-11-25 09:31:00');
        $this->assertFalse($svc->canCancel($this->frontDesk, $req));

        $req = $svc->rejectCancellation($svc->requestCancellation($req, $this->frontDesk, 'x'), $this->manager, 'Already covered');
        $this->assertSame('approved', $req->status);
        $this->assertNull($req->cancellation_requested_at);
    }

    // ── 6. Routing ────────────────────────────────────────────────────

    public function test_short_urls_and_open_file_by_case_number(): void
    {
        $this->get('/')->assertRedirect('/admin');
        $this->get('/tasks')->assertRedirect('/admin/tasks');
        $this->get('/leave')->assertRedirect('/admin/leave-requests');
        $this->get('/files/LXT-2026-0001')->assertRedirect('/login');

        $file = FileCase::where('case_no', 'LXT-2026-0001')->first();
        $this->actingAs($this->admin)->get('/files/lxt-2026-0001')
            ->assertRedirect(FileCaseResource::getUrl('view', ['record' => $file]));
    }

    public function test_unknown_case_number_is_not_found(): void
    {
        $this->actingAs($this->admin)->get('/files/LXT-1999-9999')->assertNotFound();
    }
}
