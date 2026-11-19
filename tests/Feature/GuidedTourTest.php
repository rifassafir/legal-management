<?php

namespace Tests\Feature;

use App\Filament\Pages\HelpCenter;
use App\Models\FileApproval;
use App\Models\FileCase;
use App\Models\User;
use App\Support\Tours\TourRegistry;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\LeaveSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\WorkflowTemplateSeeder;
use DOMDocument;
use DOMXPath;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\CssSelector\CssSelectorConverter;
use Tests\TestCase;

class GuidedTourTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, WorkflowTemplateSeeder::class, DemoDataSeeder::class, LeaveSeeder::class]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function user(string $prefix): User
    {
        return User::where('email', "{$prefix}@lextrack.test")->firstOrFail();
    }

    protected function titles(User $user, string $tour): array
    {
        $this->actingAs($user);

        return array_column((new TourRegistry($user))->all()[$tour]['steps'], 'title');
    }

    /** Does $selector match anything in $html? (same CSS the browser engine uses) */
    protected function selectorMatches(string $html, string $selector): bool
    {
        $doc = new DOMDocument;
        @$doc->loadHTML($html);

        return (new DOMXPath($doc))->query((new CssSelectorConverter)->toXPath($selector))->length > 0;
    }

    // ── Per-role content ──────────────────────────────────────────────

    public function test_each_role_gets_a_tour_for_its_own_screens(): void
    {
        $front = $this->titles($this->user('frontdesk'), 'welcome');
        $this->assertContains('Open a new file', $front);
        $this->assertNotContains('Audit Log', $front);
        $this->assertNotContains('Staff Performance', $front);

        $paralegal = $this->titles($this->user('paralegal'), 'welcome');
        $this->assertContains('My Tasks', $paralegal);
        $this->assertNotContains('Leave approval rules', $paralegal);

        $qc = $this->titles($this->user('qc'), 'welcome');
        $this->assertNotContains('Staff Performance', $qc);
        $this->assertNotContains('Staff Attendance', $qc);

        $manager = $this->titles($this->user('manager'), 'welcome');
        $this->assertContains('Staff Performance', $manager);
        $this->assertContains('Leave approval rules', $manager);
        $this->assertNotContains('Audit Log', $manager);

        $admin = $this->titles($this->user('admin'), 'welcome');
        foreach (['Staff & Admins — security', 'Audit Log', 'Workflow templates', 'Roles & permissions'] as $t) {
            $this->assertContains($t, $admin);
        }
    }

    public function test_welcome_text_is_written_for_the_role(): void
    {
        $this->actingAs($front = $this->user('frontdesk'));
        $steps = (new TourRegistry($front))->all()['welcome']['steps'];
        $this->assertStringContainsString('You open new files', $steps[0]['body']);
        $this->assertStringContainsString('Front Desk', $steps[0]['body']);

        $this->actingAs($adv = $this->user('advocate'));
        $this->assertStringContainsString('approve gated workflow stages', (new TourRegistry($adv))->all()['welcome']['steps'][0]['body']);
    }

    public function test_case_flow_tour_uses_the_real_workflow_and_wording_for_approvers(): void
    {
        $this->actingAs($adv = $this->user('advocate'));
        $tour = (new TourRegistry($adv))->all()['case-flow'];

        $intro = $tour['steps'][0]['body'];
        $this->assertStringContainsString('Front Desk Intake', $intro);
        $this->assertStringContainsString('🔒 Legal Review', $intro);
        $this->assertStringContainsString('(advocate approves)', $intro);
        $this->assertStringContainsString('🔒 Quality Check', $intro);

        $decide = collect($tour['steps'])->firstWhere('title', '8 · Approve, reject or ask for clarification');
        $this->assertStringContainsString('pending requests have three buttons', $decide['body']);

        $this->actingAs($front = $this->user('frontdesk'));
        $decide = collect((new TourRegistry($front))->all()['case-flow']['steps'])->firstWhere('title', '8 · Approve, reject or ask for clarification');
        $this->assertStringContainsString('the approver chooses', $decide['body']);
    }

    // ── Every spotlight target exists on the real page ────────────────

    /**
     * Render each step's page as the given user and check its target (and
     * relation-tab click) selector matches the HTML. Steps on the file page
     * are checked with the tab already open via ?activeRelationManager.
     */
    protected function assertTargetsExist(User $user, string $tourKey): void
    {
        $this->actingAs($user);
        $steps = (new TourRegistry($user))->all()[$tourKey]['steps'];
        $pages = [];

        // Make sure an Advance action and a pending approval are on screen.
        FileApproval::firstOrCreate(['file_case_id' => FileCase::first()->id, 'workflow_stage_id' => FileCase::first()->current_stage_id, 'decision' => 'pending'], ['requested_by' => $user->id]);

        foreach ($steps as $i => $step) {
            $pages[$step['url']] ??= $this->get($step['url'])->assertOk()->getContent();
            $html = $pages[$step['url']];

            if ($step['click']) {
                $this->assertTrue($this->selectorMatches($html, $step['click']), "Step {$i} '{$step['title']}': click target {$step['click']} not found");
            }
            if ($step['target']) {
                $this->assertTrue($this->selectorMatches($html, $step['target']), "Step {$i} '{$step['title']}': target {$step['target']} not found on {$step['url']}");
            }
        }
    }

    public function test_admin_tour_targets_all_exist(): void
    {
        $this->assertTargetsExist($this->user('admin'), 'welcome');
    }

    public function test_front_desk_tour_targets_all_exist(): void
    {
        $this->assertTargetsExist($this->user('frontdesk'), 'welcome');
    }

    public function test_paralegal_tour_targets_all_exist(): void
    {
        $this->assertTargetsExist($this->user('paralegal'), 'welcome');
    }

    public function test_case_flow_targets_all_exist(): void
    {
        $this->assertTargetsExist($this->user('manager'), 'case-flow');
    }

    // ── Engine wiring & first-login prompt ────────────────────────────

    public function test_engine_is_on_every_panel_page_and_offers_the_tour_once(): void
    {
        $paralegal = $this->user('paralegal');

        $this->actingAs($paralegal)->get('/admin')->assertOk()
            ->assertSee('window.lexTour = function', false)
            ->assertSee('x-data="lexTour(', false)
            ->assertSee('data-tour="help-button"', false)
            ->assertSee('\u0022autostart\u0022:true', false);

        $this->actingAs($paralegal)
            ->postJson(route('filament.admin.tours.state', ['tour' => 'welcome']), ['status' => 'dismissed'])
            ->assertOk();

        $this->assertSame('dismissed', $paralegal->fresh()->tour_state['welcome']['status']);
    }

    public function test_tour_state_is_not_offered_after_completion(): void
    {
        $paralegal = $this->user('paralegal');
        $paralegal->markTour('welcome', 'completed');

        $this->actingAs($paralegal)->get('/admin')->assertOk()->assertSee('\u0022autostart\u0022:false', false);
    }

    public function test_tour_state_endpoint_validates_input(): void
    {
        $this->actingAs($this->user('paralegal'));

        $this->postJson(route('filament.admin.tours.state', ['tour' => 'nope']), ['status' => 'completed'])->assertNotFound();
        $this->postJson(route('filament.admin.tours.state', ['tour' => 'welcome']), ['status' => 'hacked'])->assertUnprocessable();
    }

    public function test_login_page_has_no_tour(): void
    {
        $this->get('/admin/login')->assertOk()->assertDontSee('lexTour', false);
    }

    public function test_help_center_lists_tours_roles_and_live_workflows(): void
    {
        $this->actingAs($this->user('frontdesk'))->get(HelpCenter::getUrl())->assertOk()
            ->assertSee('Application tour — Front Desk')
            ->assertSee('Case handling &amp; approvals', false)
            ->assertSee("lex-tour-start', 'case-flow'", false)
            ->assertSee('Who does what')
            ->assertSee('Registration — Sale Deed')
            ->assertSee('Draft Quality Check');
    }
}
