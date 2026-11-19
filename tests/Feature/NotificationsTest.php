<?php

namespace Tests\Feature;

use App\Filament\Resources\TaskResource\Pages\CreateTask;
use App\Filament\Resources\TaskResource\Pages\ListTasks;
use App\Models\FileApproval;
use App\Models\FileCase;
use App\Models\User;
use App\Models\WorkflowTransition;
use App\Services\WorkflowEngine;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\WorkflowTemplateSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Livewire\Livewire;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $manager;

    protected User $advocate;

    protected User $paralegal;

    protected User $qc;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, WorkflowTemplateSeeder::class, DemoDataSeeder::class]);
        DatabaseNotification::query()->delete(); // ignore whatever the demo seed generated

        $this->admin = User::where('email', 'admin@lextrack.test')->firstOrFail();
        $this->manager = User::where('email', 'manager@lextrack.test')->firstOrFail();
        $this->advocate = User::where('email', 'advocate@lextrack.test')->firstOrFail();
        $this->paralegal = User::where('email', 'paralegal@lextrack.test')->firstOrFail();
        $this->qc = User::where('email', 'qc@lextrack.test')->firstOrFail();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function titlesFor(User $user): array
    {
        return $user->notifications()->get()->pluck('data.title')->all();
    }

    public function test_assignee_is_notified_when_someone_creates_a_task_for_them(): void
    {
        $this->actingAs($this->manager);

        Livewire::test(CreateTask::class)
            ->fillForm(['title' => 'Collect EC', 'assignee_id' => $this->paralegal->id, 'priority' => 'High', 'status' => 'Pending'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(['New task: Collect EC'], $this->titlesFor($this->paralegal));
        $note = $this->paralegal->notifications()->first();
        $this->assertStringContainsString('Assigned by Kavya Manager', $note->data['body']);
        $this->assertStringContainsString('/admin/tasks/', $note->data['actions'][0]['url']);
        $this->assertSame([], $this->titlesFor($this->manager)); // never notified about your own action
    }

    public function test_creating_a_task_for_yourself_sends_nothing(): void
    {
        $this->actingAs($this->paralegal);

        Livewire::test(CreateTask::class)
            ->fillForm(['title' => 'My own reminder', 'priority' => 'Low', 'status' => 'Pending'])
            ->call('create');

        $this->assertSame(0, DatabaseNotification::count());
    }

    public function test_new_assignee_is_notified_on_reassignment(): void
    {
        $this->actingAs($this->manager);
        $task = $this->paralegal->assignedTasks()->first();

        Livewire::test(ListTasks::class)->set('activeTab', 'all')
            ->callTableAction('reassign', $task, ['assignee_id' => $this->advocate->id, 'note' => 'Needs advocate']);

        $this->assertSame(['Task reassigned to you: '.$task->title], $this->titlesFor($this->advocate));
        $this->assertSame([], $this->titlesFor($this->paralegal)); // previous owner isn't told it's theirs
    }

    public function test_approval_request_notifies_approvers_then_decision_notifies_requester_and_team(): void
    {
        // LXT-2026-0001 sits at Paralegal Processing; moving to Legal Review needs advocate approval.
        $file = FileCase::where('case_no', 'LXT-2026-0001')->first();
        $transition = WorkflowTransition::where('from_stage_id', $file->current_stage_id)
            ->whereHas('toStage', fn ($q) => $q->where('name', 'Legal Review'))->firstOrFail();

        $this->actingAs($this->paralegal);
        $approval = app(WorkflowEngine::class)->requestTransition($file, $transition, $this->paralegal, 'All docs in');

        $this->assertInstanceOf(FileApproval::class, $approval);
        $this->assertSame(['Approval needed: LXT-2026-0001 → Legal Review'], $this->titlesFor($this->advocate));
        $this->assertStringContainsString('All docs in', $this->advocate->notifications()->first()->data['body']);
        $this->assertSame([], $this->titlesFor($this->paralegal));
        $this->assertSame([], $this->titlesFor($this->qc)); // not an approver for this gate

        $this->actingAs($this->advocate);
        app(WorkflowEngine::class)->decide($approval, 'approved', $this->advocate, 'Looks good');

        $this->assertEqualsCanonicalizing([
            'Approved: LXT-2026-0001 → Legal Review',
            'LXT-2026-0001 moved to Legal Review — action needed',
        ], $this->titlesFor($this->paralegal));
        $this->assertCount(1, $this->titlesFor($this->advocate)); // only the original request
    }

    public function test_clarification_request_notifies_requester_and_file_team(): void
    {
        $file = FileCase::where('case_no', 'LXT-2026-0001')->first();
        $transition = WorkflowTransition::where('from_stage_id', $file->current_stage_id)->where('requires_approval', true)->firstOrFail();

        $this->actingAs($this->manager);
        $approval = app(WorkflowEngine::class)->requestTransition($file, $transition, $this->manager);

        $this->actingAs($this->advocate);
        app(WorkflowEngine::class)->decide($approval, 'clarification_requested', $this->advocate, 'Chain of title gap 1998–2004');

        $this->assertContains('Clarification needed on LXT-2026-0001', $this->titlesFor($this->manager));
        $this->assertContains('Clarification needed on LXT-2026-0001', $this->titlesFor($this->paralegal));
        $this->assertNotContains('Clarification needed on LXT-2026-0001', $this->titlesFor($this->advocate));
    }

    public function test_immediate_stage_move_notifies_file_team(): void
    {
        $file = FileCase::where('case_no', 'LXT-2026-0003')->first(); // at Quality Check
        $back = WorkflowTransition::where('from_stage_id', $file->current_stage_id)->where('action_label', 'Return — Failed QC')->firstOrFail();

        $this->actingAs($this->qc);
        app(WorkflowEngine::class)->requestTransition($file, $back, $this->qc);

        $this->assertContains('LXT-2026-0003 moved to Paralegal Processing — action needed', $this->titlesFor($this->paralegal));
        $this->assertContains('LXT-2026-0003 moved to Paralegal Processing — action needed', $this->titlesFor($this->advocate));
        $this->assertSame([], $this->titlesFor($this->qc));
    }

    public function test_person_put_on_a_file_is_notified(): void
    {
        $this->actingAs($this->manager);
        $file = FileCase::where('case_no', 'LXT-2026-0002')->first(); // no advocate yet

        $file->update(['advocate_id' => $this->advocate->id]);

        $this->assertSame(["You're the advocate on LXT-2026-0002"], $this->titlesFor($this->advocate));
    }

    public function test_bell_is_shown_in_the_panel(): void
    {
        $this->actingAs($this->paralegal)->get('/admin')->assertOk()->assertSee('database-notifications', false);
    }
}
