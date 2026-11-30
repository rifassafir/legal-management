<?php

namespace Tests\Feature;

use App\Filament\Resources\ClientResource;
use App\Filament\Resources\ClientResource\Pages\EditClient;
use App\Filament\Resources\FileCaseResource;
use App\Filament\Resources\FileCaseResource\Pages\CreateFileCase;
use App\Models\Client;
use App\Models\FileCase;
use App\Models\User;
use App\Models\WorkflowTemplate;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\WorkflowTemplateSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InlineClientCreationTest extends TestCase
{
    use RefreshDatabase;

    protected User $frontDesk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, WorkflowTemplateSeeder::class, DemoDataSeeder::class]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->frontDesk = User::where('email', 'frontdesk@lextrack.test')->firstOrFail();
    }

    public function test_front_desk_adds_a_new_client_without_leaving_the_create_file_page(): void
    {
        $this->actingAs($this->frontDesk);

        $page = Livewire::test(CreateFileCase::class)
            ->assertFormComponentActionVisible('client_id', 'createOption')
            ->callFormComponentAction('client_id', 'createOption', data: [
                'name' => 'Lakshmi Iyer',
                'phone' => '+91-98450-11223',
                'email' => 'lakshmi.iyer@example.com',
                'city' => 'Hyderabad',
            ])
            ->assertHasNoFormComponentActionErrors();

        $client = Client::where('email', 'lakshmi.iyer@example.com')->firstOrFail();
        $this->assertSame($this->frontDesk->branch_id, $client->branch_id); // defaults to the creator's branch
        $page->assertFormSet(['client_id' => $client->id]);                  // and is selected straight away

        $page->fillForm([
            'workflow_template_id' => WorkflowTemplate::where('is_default', true)->value('id'),
            'property_type' => 'Residential',
            'case_worker_id' => User::where('email', 'caseworker@lextrack.test')->value('id'),
        ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame($client->id, FileCase::latest('id')->value('client_id'));
    }

    public function test_duplicate_email_is_rejected_with_a_hint_to_select_the_existing_client(): void
    {
        $this->actingAs($this->frontDesk);

        Livewire::test(CreateFileCase::class)
            ->callFormComponentAction('client_id', 'createOption', data: [
                'name' => 'Kavitha R.',
                'email' => 'kavitha.reddy@example.com', // seeded client
            ])
            ->assertHasFormComponentActionErrors(['email' => 'unique']);

        $this->assertSame(1, Client::where('email', 'kavitha.reddy@example.com')->count());
    }

    public function test_same_phone_warns_but_does_not_block(): void
    {
        $this->actingAs($this->frontDesk);

        Livewire::test(CreateFileCase::class)
            ->mountFormComponentAction('client_id', 'createOption')
            ->setFormComponentActionData(['name' => 'Suresh Reddy', 'phone' => '+91-90000-00001'])
            ->assertSee('Kavitha Reddy already has this number')
            ->callMountedFormComponentAction()
            ->assertHasNoFormComponentActionErrors();

        $this->assertTrue(Client::where('name', 'Suresh Reddy')->exists());
    }

    public function test_client_list_shows_phone_to_tell_namesakes_apart(): void
    {
        $this->actingAs($this->frontDesk)->get(FileCaseResource::getUrl('create'))->assertOk()
            ->assertSee('Kavitha Reddy \\\\u2014 +91-90000-00001', false) // "—" as it appears in the select's embedded JSON
            ->assertSee('Not in the list? Use + to add the client here.');
    }

    public function test_roles_without_client_management_cannot_add_clients_inline(): void
    {
        $this->actingAs(User::where('email', 'advocate@lextrack.test')->firstOrFail());

        Livewire::test(CreateFileCase::class)
            ->assertFormComponentActionHidden('client_id', 'createOption');
    }

    public function test_branch_scoped_sub_admin_only_sees_and_creates_in_their_branch(): void
    {
        $subAdmin = User::where('email', 'subadmin.hyd@lextrack.test')->firstOrFail();
        $this->actingAs($subAdmin);

        $this->get(FileCaseResource::getUrl('create'))->assertOk()
            ->assertSee('Kavitha Reddy')       // Hyderabad
            ->assertDontSee('Deepak Verma');   // Chennai

        Livewire::test(CreateFileCase::class)
            ->callFormComponentAction('client_id', 'createOption', data: ['name' => 'Branch Client', 'branch_id' => null])
            ->assertHasFormComponentActionErrors(['branch_id' => 'required']);
    }

    public function test_clients_page_uses_the_same_form(): void
    {
        $this->actingAs($this->frontDesk);
        $client = Client::where('email', 'kavitha.reddy@example.com')->firstOrFail();

        $this->get(ClientResource::getUrl('create'))->assertOk()->assertSee('Client portal');

        Livewire::test(EditClient::class, ['record' => $client->getRouteKey()])
            ->fillForm(['city' => 'Secunderabad'])
            ->call('save')
            ->assertHasNoFormErrors(); // own email doesn't count as a duplicate

        $this->assertSame('Secunderabad', $client->fresh()->city);
    }
}
