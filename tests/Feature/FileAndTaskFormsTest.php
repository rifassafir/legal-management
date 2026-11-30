<?php

namespace Tests\Feature;

use App\Filament\Resources\FileCaseResource;
use App\Filament\Resources\FileCaseResource\Pages\CreateFileCase;
use App\Filament\Resources\TaskResource;
use App\Filament\Resources\TaskResource\Pages\EditTask;
use App\Filament\Resources\TaskResource\Pages\ListTasks;
use App\Models\Client;
use App\Models\FileCase;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkflowTemplate;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\WorkflowTemplateSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Checks the File Case create form and the Task list/edit screens against the spec. */
class FileAndTaskFormsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $advocate;

    protected User $paralegal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, WorkflowTemplateSeeder::class, DemoDataSeeder::class]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->admin = User::where('email', 'admin@lextrack.test')->firstOrFail();
        $this->advocate = User::where('email', 'advocate@lextrack.test')->firstOrFail();
        $this->paralegal = User::where('email', 'paralegal@lextrack.test')->firstOrFail();
        $this->actingAs($this->admin);
    }

    protected function fullFileData(): array
    {
        return [
            'client_id' => Client::first()->id,
            'workflow_template_id' => WorkflowTemplate::where('is_default', true)->value('id'),
            'property_type' => 'Apartment',
            'loan_type' => 'Housing Loan',
            'sourcing_channel' => 'Bank DSA',
            'sourced_by' => 'Rajiv Menon (SBI DSA)',
            'property_address' => 'Flat 4B, Jubilee Hills',
            'district' => 'Hyderabad',
            'pincode' => '500033',
            'bank_name' => 'State Bank of India',
            'loan_amount' => 5500000,
            'priority' => 'High',
            'advocate_id' => $this->advocate->id,
            'paralegal_id' => $this->paralegal->id,
            'case_worker_id' => User::where('email', 'caseworker@lextrack.test')->value('id'),
            'notes' => 'Client prefers morning appointments.',
        ];
    }

    // ── 1. File Cases — Create form ───────────────────────────────────

    public function test_create_form_has_every_case_detail_field_and_the_three_buttons(): void
    {
        $this->get(FileCaseResource::getUrl('create'))
            ->assertOk()
            ->assertSeeInOrder([
                'Case Details', 'Case No.', 'Auto-generated on save', 'Client', 'Workflow Template',
                'Determines the steps', 'Property type', 'Loan Type', 'Sourcing Channel',
                'Bank DSA, Walk-in, Branch Referral', 'Sourced By', 'Property address', 'District',
                'Pincode', 'Bank name', 'Loan amount', 'Priority', 'Advocate', 'Paralegal', 'Notes',
            ])
            ->assertSee('Create &amp; create another', false)
            ->assertSee('Cancel');

        Livewire::test(CreateFileCase::class)
            ->assertFormSet(['priority' => 'Medium'])
            ->assertActionExists('create')
            ->assertActionExists('createAnother')
            ->assertActionExists('cancel');
    }

    public function test_create_saves_every_field_and_generates_the_case_number(): void
    {
        $data = $this->fullFileData();

        Livewire::test(CreateFileCase::class)
            ->fillForm($data)
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect();

        $file = FileCase::latest('id')->firstOrFail();
        foreach ($data as $field => $value) {
            $this->assertEquals($value, $file->{$field}, "Field {$field} was not saved");
        }
        $this->assertMatchesRegularExpression('/^LXT-\d{4}-\d{4}$/', $file->case_no);
        $this->assertSame('Front Desk Intake', $file->currentStage->name); // first step of the chosen workflow
        $this->assertSame(1, $file->stageHistory()->count());
    }

    public function test_create_and_create_another_saves_and_resets_the_form(): void
    {
        $before = FileCase::count();

        Livewire::test(CreateFileCase::class)
            ->fillForm($this->fullFileData())
            ->call('create', another: true)
            ->assertHasNoFormErrors()
            ->assertNoRedirect()
            ->assertFormSet(['client_id' => null, 'notes' => null, 'priority' => 'Medium'])
            ->fillForm(array_merge($this->fullFileData(), ['property_address' => 'Plot 7, Gachibowli']))
            ->call('create', another: true)
            ->assertHasNoFormErrors();

        $this->assertSame($before + 2, FileCase::count());
        $numbers = FileCase::latest('id')->take(2)->pluck('case_no');
        $this->assertCount(2, $numbers->unique()); // no duplicate case numbers
    }

    public function test_required_fields_are_validated(): void
    {
        Livewire::test(CreateFileCase::class)
            ->fillForm(['client_id' => null, 'workflow_template_id' => null, 'property_type' => null])
            ->call('create')
            ->assertHasFormErrors(['client_id' => 'required', 'workflow_template_id' => 'required', 'property_type' => 'required']);
    }

    public function test_suspended_staff_are_not_offered_as_advocate(): void
    {
        $this->advocate->update(['status' => 'suspended']);

        Livewire::test(CreateFileCase::class)
            ->fillForm(array_merge($this->fullFileData(), ['advocate_id' => $this->advocate->id]))
            ->call('create')
            ->assertHasFormErrors(['advocate_id']);
    }

    public function test_file_whose_advocate_was_later_suspended_can_still_be_edited(): void
    {
        $file = FileCase::where('advocate_id', $this->advocate->id)->firstOrFail();
        $this->advocate->update(['status' => 'suspended']);

        Livewire::test(\App\Filament\Resources\FileCaseResource\Pages\EditFileCase::class, ['record' => $file->getRouteKey()])
            ->assertFormSet(['advocate_id' => $this->advocate->id])
            ->fillForm(['notes' => 'Still editable'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Still editable', $file->fresh()->notes);
    }

    // ── 2. Tasks — List & Edit ────────────────────────────────────────

    public function test_task_list_shows_required_columns_linked_file_and_edit_delete(): void
    {
        $task = Task::whereNotNull('file_case_id')->with('fileCase')->firstOrFail();

        Livewire::test(ListTasks::class)
            ->set('activeTab', 'all')
            ->assertCanRenderTableColumn('title')
            ->assertCanRenderTableColumn('fileCase.case_no')
            ->assertCanRenderTableColumn('assignee.name')
            ->assertCanRenderTableColumn('status')
            ->assertCanRenderTableColumn('priority')
            ->assertCanRenderTableColumn('due_date')
            ->assertTableColumnStateSet('fileCase.case_no', $task->fileCase->case_no, $task)
            ->assertSee(FileCaseResource::getUrl('view', ['record' => $task->fileCase]))
            ->assertTableActionVisible('edit', $task)
            ->assertTableActionVisible('delete', $task)
            ->assertSee(['Completed', 'In Progress', 'Pending']);
    }

    public function test_delete_from_the_list_removes_the_task(): void
    {
        $task = Task::firstOrFail();

        Livewire::test(ListTasks::class)->set('activeTab', 'all')->callTableAction('delete', $task);

        $this->assertModelMissing($task);
    }

    public function test_edit_view_saves_linked_file_assignee_priority_status_due_date_and_notes(): void
    {
        $task = Task::where('status', 'Pending')->firstOrFail();
        $otherFile = FileCase::where('id', '!=', $task->file_case_id)->firstOrFail();

        $this->get(TaskResource::getUrl('edit', ['record' => $task]))->assertOk()->assertSee('Save changes');

        Livewire::test(EditTask::class, ['record' => $task->getRouteKey()])
            ->fillForm([
                'file_case_id' => $otherFile->id,
                'assignee_id' => $this->advocate->id,
                'priority' => 'Low',
                'status' => 'In Progress',
                'due_date' => '2026-12-15',
                'notes' => 'Waiting on SRO certified copy.',
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(TaskResource::getUrl('view', ['record' => $task]));

        $task->refresh();
        $this->assertSame($otherFile->id, $task->file_case_id);
        $this->assertSame($otherFile->current_stage_id, $task->workflow_stage_id); // stage follows the new file
        $this->assertSame($this->advocate->id, $task->assignee_id);
        $this->assertSame('Low', $task->priority);
        $this->assertSame('In Progress', $task->status);
        $this->assertSame('2026-12-15', $task->due_date->toDateString());
        $this->assertSame('Waiting on SRO certified copy.', $task->notes);
        $this->assertSame($this->admin->id, $task->updated_by);

        // Survives a fresh page load.
        $this->get(TaskResource::getUrl('edit', ['record' => $task]))
            ->assertSee('Waiting on SRO certified copy.');
    }
}
