<?php

namespace Database\Seeders;

use App\Models\WorkflowStage;
use App\Models\WorkflowTemplate;
use App\Models\WorkflowTransition;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class WorkflowTemplateSeeder extends Seeder
{
    /**
     * Recreates the exact stage chain from the reference prototype
     * (Intake -> Document Collection -> Preliminary Check -> Legal Review
     * -> Senior Review -> Completed) as DATA, not code — proving the engine
     * is dynamic. Add/remove/reorder stages any time from
     * Admin > Workflow Builder > Workflow Templates.
     */
    public function run(): void
    {
        $this->seedResidentialTemplate();
        $this->seedBankLoanVerificationTemplate();
        $this->seedSaleDeedRegistrationTemplate();
    }

    /**
     * Property registration (Sale Deed): from collecting the parties'
     * documents, through drafting and QC, to presenting the deed at the
     * Sub-Registrar's office and handing over the registered copy.
     *
     * Gates: the draft can't reach QC without the QC team's approval, and
     * nothing goes to the Sub-Registrar without an advocate's sign-off.
     * Back-edges cover the two common loops: QC rejects the draft, or the
     * parties ask for changes to it.
     */
    protected function seedSaleDeedRegistrationTemplate(): void
    {
        $advocateRole = Role::where('name', 'advocate')->first();
        $qcRole = Role::where('name', 'quality_check')->first();

        $template = WorkflowTemplate::firstOrCreate(
            ['name' => 'Registration — Sale Deed'],
            ['case_type' => 'Registration', 'is_active' => true, 'is_default' => false]
        );

        $stagesConfig = [
            ['name' => 'Intake & Document Collection', 'sla_hours' => 48, 'icon' => 'fa-inbox', 'requires_role_id' => null],
            ['name' => 'Title & Document Verification', 'sla_hours' => 48, 'icon' => 'fa-magnifying-glass', 'requires_role_id' => null],
            ['name' => 'Sale Deed Drafting', 'sla_hours' => 48, 'icon' => 'fa-file-pen', 'requires_role_id' => null],
            ['name' => 'Draft Quality Check', 'sla_hours' => 24, 'icon' => 'fa-shield-check', 'requires_role_id' => $qcRole?->id],
            ['name' => 'Draft Approval by Parties', 'sla_hours' => 72, 'icon' => 'fa-handshake', 'requires_role_id' => null],
            ['name' => 'Stamp Duty & Registration Fee Payment', 'sla_hours' => 24, 'icon' => 'fa-indian-rupee-sign', 'requires_role_id' => null],
            ['name' => 'Engrossment & Sub-Registrar Slot Booking', 'sla_hours' => 48, 'icon' => 'fa-calendar-check', 'requires_role_id' => null],
            ['name' => 'Sub-Registrar Submission & Execution', 'sla_hours' => 8, 'icon' => 'fa-building-columns', 'requires_role_id' => $advocateRole?->id],
            ['name' => 'Registered Deed Collection', 'sla_hours' => 72, 'icon' => 'fa-file-signature', 'requires_role_id' => null],
            ['name' => 'Handover to Client', 'sla_hours' => 0, 'icon' => 'fa-box-archive', 'requires_role_id' => null],
        ];

        $stages = [];
        foreach ($stagesConfig as $i => $cfg) {
            $stages[] = WorkflowStage::firstOrCreate(
                ['workflow_template_id' => $template->id, 'order' => $i],
                array_merge($cfg, ['workflow_template_id' => $template->id])
            );
        }

        $labels = [
            1 => 'Send for Title Verification',
            2 => 'Start Drafting',
            3 => 'Submit Draft for QC',
            4 => 'Share Draft with Parties',
            5 => 'Draft Approved — Collect Stamp Duty',
            6 => 'Fees Paid — Book Sub-Registrar Slot',
            7 => 'Present at Sub-Registrar',
            8 => 'Registered — Collect Deed',
            9 => 'Hand Over to Client',
        ];

        for ($i = 0; $i < count($stages) - 1; $i++) {
            WorkflowTransition::firstOrCreate([
                'workflow_template_id' => $template->id,
                'from_stage_id' => $stages[$i]->id,
                'to_stage_id' => $stages[$i + 1]->id,
            ], [
                'action_label' => $labels[$i + 1],
                'requires_approval' => in_array($i + 1, [3, 7], true), // into QC, into Sub-Registrar
            ]);
        }

        foreach ([
            [3, 2, 'Return — Failed QC'],                   // QC -> Drafting
            [4, 2, 'Parties Requested Changes'],            // Party approval -> Drafting
            [1, 0, 'Return — Documents Missing'],           // Verification -> Collection
        ] as [$from, $to, $label]) {
            WorkflowTransition::firstOrCreate([
                'workflow_template_id' => $template->id,
                'from_stage_id' => $stages[$from]->id,
                'to_stage_id' => $stages[$to]->id,
            ], [
                'action_label' => $label,
                'requires_approval' => false,
            ]);
        }
    }

    protected function seedResidentialTemplate(): void
    {
        $advocateRole = Role::where('name', 'advocate')->first();
        $managerRole = Role::where('name', 'manager')->first();

        $template = WorkflowTemplate::firstOrCreate(
            ['name' => 'Standard Residential Legal Opinion'],
            ['case_type' => 'Residential', 'is_active' => true, 'is_default' => false]
        );

        $stagesConfig = [
            ['name' => 'Intake', 'sla_hours' => 24, 'icon' => 'fa-inbox', 'requires_role_id' => null],
            ['name' => 'Document Collection', 'sla_hours' => 72, 'icon' => 'fa-folder-open', 'requires_role_id' => null],
            ['name' => 'Preliminary Check', 'sla_hours' => 48, 'icon' => 'fa-magnifying-glass', 'requires_role_id' => null],
            ['name' => 'Legal Review', 'sla_hours' => 48, 'icon' => 'fa-gavel', 'requires_role_id' => $advocateRole?->id],
            ['name' => 'Senior Review', 'sla_hours' => 48, 'icon' => 'fa-user-tie', 'requires_role_id' => $managerRole?->id],
            ['name' => 'Completed', 'sla_hours' => 0, 'icon' => 'fa-stamp', 'requires_role_id' => null],
        ];

        $stages = [];
        foreach ($stagesConfig as $i => $cfg) {
            $stages[] = WorkflowStage::firstOrCreate(
                ['workflow_template_id' => $template->id, 'order' => $i],
                array_merge($cfg, ['workflow_template_id' => $template->id])
            );
        }

        // Sequential transitions; the two gates into Legal Review and
        // Senior Review require approval from the role set above.
        for ($i = 0; $i < count($stages) - 1; $i++) {
            $from = $stages[$i];
            $to = $stages[$i + 1];
            $requiresApproval = in_array($to->name, ['Legal Review', 'Senior Review'], true);

            WorkflowTransition::firstOrCreate([
                'workflow_template_id' => $template->id,
                'from_stage_id' => $from->id,
                'to_stage_id' => $to->id,
            ], [
                'action_label' => "Send to {$to->name}",
                'requires_approval' => $requiresApproval,
            ]);
        }

        // A "return for clarification" transition back from Legal Review to
        // Document Collection — demonstrates a non-linear transition graph.
        WorkflowTransition::firstOrCreate([
            'workflow_template_id' => $template->id,
            'from_stage_id' => $stages[3]->id, // Legal Review
            'to_stage_id' => $stages[1]->id,   // Document Collection
        ], [
            'action_label' => 'Return for Clarification',
            'requires_approval' => false,
        ]);
    }

    /**
     * Direct implementation of the client's transcript: Front Desk numbers
     * the file -> Advocate checks property documents (looping back for
     * missing docs via appointments, not a workflow transition) ->
     * Paralegal Team processing -> Legal side finishes -> Quality Check ->
     * Bank Submission/Printing -> Archived. Set as the default template so
     * new files created without picking one land here.
     */
    protected function seedBankLoanVerificationTemplate(): void
    {
        $advocateRole = Role::where('name', 'advocate')->first();
        $qcRole = Role::where('name', 'quality_check')->first();
        $managerRole = Role::where('name', 'manager')->first();

        $template = WorkflowTemplate::firstOrCreate(
            ['name' => 'Bank Loan Verification — Standard'],
            ['case_type' => 'Bank Loan Verification', 'is_active' => true, 'is_default' => true]
        );

        $stagesConfig = [
            ['name' => 'Front Desk Intake', 'sla_hours' => 4, 'icon' => 'fa-inbox', 'requires_role_id' => null],
            ['name' => 'Advocate Document Review', 'sla_hours' => 96, 'icon' => 'fa-magnifying-glass', 'requires_role_id' => null],
            ['name' => 'Paralegal Processing', 'sla_hours' => 48, 'icon' => 'fa-folder-open', 'requires_role_id' => null],
            ['name' => 'Legal Review', 'sla_hours' => 48, 'icon' => 'fa-gavel', 'requires_role_id' => $advocateRole?->id],
            ['name' => 'Quality Check', 'sla_hours' => 24, 'icon' => 'fa-shield-check', 'requires_role_id' => $qcRole?->id],
            ['name' => 'Bank Submission / Printing', 'sla_hours' => 12, 'icon' => 'fa-print', 'requires_role_id' => $managerRole?->id],
            ['name' => 'Completed', 'sla_hours' => 0, 'icon' => 'fa-box-archive', 'requires_role_id' => null],
        ];

        $stages = [];
        foreach ($stagesConfig as $i => $cfg) {
            $stages[] = WorkflowStage::firstOrCreate(
                ['workflow_template_id' => $template->id, 'order' => $i],
                array_merge($cfg, ['workflow_template_id' => $template->id])
            );
        }

        for ($i = 0; $i < count($stages) - 1; $i++) {
            $from = $stages[$i];
            $to = $stages[$i + 1];
            $requiresApproval = in_array($to->name, ['Legal Review', 'Quality Check', 'Bank Submission / Printing'], true);

            WorkflowTransition::firstOrCreate([
                'workflow_template_id' => $template->id,
                'from_stage_id' => $from->id,
                'to_stage_id' => $to->id,
            ], [
                'action_label' => "Send to {$to->name}",
                'requires_approval' => $requiresApproval,
            ]);
        }

        // QC sends a file back to Paralegal Processing if it fails the check
        // — matches "quality check division... validates and inspects" with
        // an implicit reject-and-redo path.
        WorkflowTransition::firstOrCreate([
            'workflow_template_id' => $template->id,
            'from_stage_id' => $stages[4]->id, // Quality Check
            'to_stage_id' => $stages[2]->id,   // Paralegal Processing
        ], [
            'action_label' => 'Return — Failed QC',
            'requires_approval' => false,
        ]);
    }
}
