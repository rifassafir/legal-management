<?php

namespace Tests\Feature;

use App\Filament\Resources\FileCaseResource\Pages\ViewFileCase;
use App\Filament\Resources\FileCaseResource\RelationManagers\DocumentsRelationManager;
use App\Models\FileCase;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\WorkflowTemplateSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class DocumentReportTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected FileCase $file;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, WorkflowTemplateSeeder::class, DemoDataSeeder::class]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->admin = User::where('email', 'admin@lextrack.test')->firstOrFail();
        $this->file = FileCase::where('case_no', 'LXT-2026-0001')->firstOrFail();

        $this->file->documents()->createMany([
            ['name' => 'Encumbrance Certificate (30 yrs)', 'is_received' => false, 'requested_at' => '2026-11-02'],
            ['name' => 'Possession Certificate', 'is_received' => false],
            ['name' => 'ROR (Record of Rights)', 'is_received' => false],
            ['name' => 'Sale Deed (Original)', 'is_received' => true],
        ]);
    }

    protected function reportUrl(array $query = []): string
    {
        return route('filament.admin.files.documents-report', ['fileCase' => $this->file] + $query);
    }

    public function test_pending_report_lists_only_missing_documents_with_file_details(): void
    {
        $response = $this->actingAs($this->admin)->get($this->reportUrl());

        $response->assertOk()
            ->assertSee('Pending Documents')
            ->assertSee('LXT-2026-0001')
            ->assertSee('Kavitha Reddy')
            ->assertSee('Hitech City')
            ->assertSee('Documents still required')
            ->assertSee('(3)', false)
            ->assertSeeInOrder(['Encumbrance Certificate (30 yrs)', 'Possession Certificate', 'ROR (Record of Rights)'])
            ->assertSee('02 Nov 2026')
            ->assertSee('Already received (1):', false)
            ->assertDontSee('Documents received')       // no full received table in pending mode
            ->assertSee('Next appointment')              // demo file has a booked visit
            ->assertSee('<title>lxt-2026-0001-pending-documents-', false)
            ->assertDontSee('window.print(), 300', false); // no auto-print unless asked
    }

    public function test_full_checklist_includes_received_table_and_print_flag_autoprints(): void
    {
        $this->actingAs($this->admin)->get($this->reportUrl(['scope' => 'all', 'print' => 1]))
            ->assertOk()
            ->assertSee('Document Checklist')
            ->assertSee('Documents received')
            ->assertSee('Sale Deed (Original)')
            ->assertSee('window.print(), 300', false);
    }

    public function test_all_received_shows_confirmation(): void
    {
        $this->file->documents()->update(['is_received' => true]);

        $this->actingAs($this->admin)->get($this->reportUrl())
            ->assertOk()
            ->assertSee('All documents for this file have been received');
    }

    public function test_export_is_recorded_in_the_audit_trail(): void
    {
        $this->actingAs($this->admin)->get($this->reportUrl())->assertOk();

        $entry = Activity::where('event', 'document_list_exported')->firstOrFail();
        $this->assertSame($this->admin->id, $entry->causer_id);
        $this->assertSame($this->file->id, $entry->subject_id);
        $this->assertSame(3, $entry->properties['pending_count']);
    }

    public function test_access_follows_file_permissions(): void
    {
        // Guests are sent to the panel login.
        $this->get($this->reportUrl())->assertRedirect(route('filament.admin.auth.login'));

        // A Hyderabad-scoped sub-admin cannot export a Chennai file.
        $chennaiFile = FileCase::where('case_no', 'LXT-2026-0002')->firstOrFail();
        $subAdmin = User::where('email', 'subadmin.hyd@lextrack.test')->firstOrFail();
        $this->actingAs($subAdmin)
            ->get(route('filament.admin.files.documents-report', ['fileCase' => $chennaiFile]))
            ->assertForbidden();
    }

    public function test_document_tab_has_export_buttons_pointing_at_the_report(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(DocumentsRelationManager::class, ['ownerRecord' => $this->file, 'pageClass' => ViewFileCase::class])
            ->assertSee('Pending list PDF (3)')
            ->assertTableActionHasUrl('export_pending', $this->reportUrl(['scope' => 'pending', 'print' => 1]))
            ->filterTable('is_received', false)
            ->assertCountTableRecords(3)
            ->callTableBulkAction('bulk_received', $this->file->documents()->where('is_received', false)->get());

        $this->assertSame(0, $this->file->documents()->where('is_received', false)->count());
    }
}
