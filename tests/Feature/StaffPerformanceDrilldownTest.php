<?php

namespace Tests\Feature;

use App\Filament\Pages\StaffPerformance;
use App\Filament\Resources\FileCaseResource;
use App\Filament\Resources\TaskResource;
use App\Models\Branch;
use App\Models\FileCase;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\WorkflowTemplateSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class StaffPerformanceDrilldownTest extends TestCase
{
    use RefreshDatabase;

    protected User $manager;

    protected User $paralegal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, WorkflowTemplateSeeder::class, DemoDataSeeder::class]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->manager = User::where('email', 'manager@lextrack.test')->firstOrFail();
        $this->paralegal = User::where('email', 'paralegal@lextrack.test')->firstOrFail();
    }

    public function test_clicking_a_person_shows_their_tasks_with_status_and_their_files(): void
    {
        $this->actingAs($this->manager);
        $open = Task::where('assignee_id', $this->paralegal->id)->open()->get();
        $this->assertNotEmpty($open);

        $page = Livewire::test(StaffPerformance::class)
            ->assertDontSee("Amit Kumar's tasks:", false)
            ->call('togglePerson', $this->paralegal->id)
            ->assertSet('person', $this->paralegal->id)
            ->assertSee("Amit Kumar's tasks:", false)
            ->assertSee('Assigned tasks')
            ->assertSee('Files &amp; cases', false);

        foreach ($open as $task) {
            $page->assertSee($task->title)->assertSee(TaskResource::getUrl('view', ['record' => $task]));
        }

        // Status summary counts
        $page->assertSee('In Progress · '.Task::where('assignee_id', $this->paralegal->id)->where('status', 'In Progress')->count())
            ->assertSee('Overdue · '.Task::where('assignee_id', $this->paralegal->id)->overdue()->count());

        // Their files, with their role on each
        $file = FileCase::where('case_no', 'LXT-2026-0001')->first(); // paralegal = Amit
        $page->assertSee('LXT-2026-0001')
            ->assertSee(FileCaseResource::getUrl('view', ['record' => $file]))
            ->assertSeeInOrder(['LXT-2026-0001', 'Paralegal']);
    }

    public function test_task_filters_switch_between_open_overdue_completed(): void
    {
        $this->actingAs($this->manager);
        $done = Task::create(['title' => 'Filed vakalatnama', 'assignee_id' => $this->paralegal->id, 'status' => 'Completed']);
        $openTask = Task::where('assignee_id', $this->paralegal->id)->open()->first();

        // Check rows by their task link (the open task's title also appears
        // in the "Working on:" indicator when its timer is running).
        $openUrl = TaskResource::getUrl('view', ['record' => $openTask]);

        Livewire::test(StaffPerformance::class)
            ->call('togglePerson', $this->paralegal->id)
            ->assertSee($openUrl)
            ->assertDontSee('Filed vakalatnama')
            ->set('taskView', 'completed')
            ->assertSee('Filed vakalatnama')
            ->assertDontSee($openUrl)
            ->set('taskView', 'all')
            ->assertSee('Filed vakalatnama')
            ->assertSee($openUrl)
            ->set('taskView', 'nonsense')
            ->assertSet('taskView', 'open');
    }

    public function test_clicking_again_collapses_and_the_state_is_shareable_in_the_url(): void
    {
        $this->actingAs($this->manager);

        Livewire::withQueryParams(['person' => $this->paralegal->id, 'taskView' => 'all'])
            ->test(StaffPerformance::class)
            ->assertSee("Amit Kumar's tasks:", false)
            ->call('togglePerson', $this->paralegal->id)
            ->assertSet('person', null)
            ->assertDontSee("Amit Kumar's tasks:", false);
    }

    public function test_branch_scoped_sub_admin_cannot_open_staff_from_another_branch(): void
    {
        $chennai = Branch::where('code', 'CHN')->first();
        $outsider = User::create(['name' => 'Chennai Clerk', 'email' => 'clerk.chn@lextrack.test', 'password' => Hash::make('x'), 'status' => 'active', 'branch_id' => $chennai->id]);
        $outsider->assignRole('paralegal');
        Task::create(['title' => 'Secret Chennai task', 'assignee_id' => $outsider->id, 'status' => 'Pending']);

        $this->actingAs(User::where('email', 'subadmin.hyd@lextrack.test')->firstOrFail());

        Livewire::test(StaffPerformance::class)
            ->set('person', $outsider->id)
            ->assertDontSee('Secret Chennai task')
            ->assertDontSee("Chennai Clerk's tasks:", false);
    }

    public function test_page_renders_with_a_person_open(): void
    {
        $this->actingAs($this->manager)
            ->get(StaffPerformance::getUrl(['person' => $this->paralegal->id]))
            ->assertOk()
            ->assertSee('aria-expanded="true"', false)
            ->assertSee('Open in Tasks');
    }
}
