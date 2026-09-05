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
