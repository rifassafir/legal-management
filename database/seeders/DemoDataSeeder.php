<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Client;
use App\Models\FileCase;
use App\Models\SubAdminScope;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkflowTemplate;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $hyderabad = Branch::firstOrCreate(['code' => 'HYD'], ['name' => 'Hyderabad Branch', 'district' => 'Hyderabad', 'state' => 'Telangana']);
        $chennai = Branch::firstOrCreate(['code' => 'CHN'], ['name' => 'Chennai Branch', 'district' => 'Chennai', 'state' => 'Tamil Nadu']);

        $admin = User::firstOrCreate(
            ['email' => 'admin@lextrack.test'],
            ['name' => 'Admin User', 'password' => Hash::make('password'), 'status' => 'active']
        );
        $admin->assignRole('admin');

        $subAdmin = User::firstOrCreate(
            ['email' => 'subadmin.hyd@lextrack.test'],
            ['name' => 'Kavya Menon', 'password' => Hash::make('password'), 'status' => 'active', 'branch_id' => $hyderabad->id]
        );
        $subAdmin->assignRole('sub_admin');
        SubAdminScope::firstOrCreate(['user_id' => $subAdmin->id, 'scope_type' => 'branch', 'scope_value' => (string) $hyderabad->id]);

        $advocate = User::firstOrCreate(
            ['email' => 'advocate@lextrack.test'],
            ['name' => 'Adv. Priya Mehta', 'password' => Hash::make('password'), 'status' => 'active', 'branch_id' => $hyderabad->id]
        );
        $advocate->assignRole('advocate');

        $manager = User::firstOrCreate(
            ['email' => 'manager@lextrack.test'],
            ['name' => 'Kavya Manager', 'password' => Hash::make('password'), 'status' => 'active', 'branch_id' => $hyderabad->id]
        );
        $manager->assignRole('manager');

        $paralegal = User::firstOrCreate(
            ['email' => 'paralegal@lextrack.test'],
            ['name' => 'Amit Kumar', 'password' => Hash::make('password'), 'status' => 'active', 'branch_id' => $hyderabad->id]
        );
        $paralegal->assignRole('paralegal');

        $frontDesk = User::firstOrCreate(
            ['email' => 'frontdesk@lextrack.test'],
            ['name' => 'Neha Singh', 'password' => Hash::make('password'), 'status' => 'active', 'branch_id' => $hyderabad->id]
        );
        $frontDesk->assignRole('front_desk');

        $qc = User::firstOrCreate(
            ['email' => 'qc@lextrack.test'],
            ['name' => 'Sanjay Rao', 'password' => Hash::make('password'), 'status' => 'active', 'branch_id' => $hyderabad->id]
        );
        $qc->assignRole('quality_check');

        $caseWorker = User::firstOrCreate(
            ['email' => 'caseworker@lextrack.test'],
            ['name' => 'Ritu Sharma', 'phone' => '+91-98480-22334', 'password' => Hash::make('password'), 'status' => 'active', 'branch_id' => $hyderabad->id]
        );
        $caseWorker->assignRole('case_worker');
        if (! $caseWorker->reports_to_id) {
            $caseWorker->update(['reports_to_id' => $manager->id]);
        }

        // Reporting lines (used by leave approval: "reporting manager").
        // Only fills blanks so manual changes are kept on re-seed.
        foreach ([$paralegal, $frontDesk, $qc, $advocate] as $person) {
            if (! $person->reports_to_id) {
                $person->update(['reports_to_id' => $manager->id]);
            }
        }
        foreach ([$manager, $subAdmin] as $person) {
            if (! $person->reports_to_id) {
                $person->update(['reports_to_id' => $admin->id]);
            }
        }

        $client = Client::firstOrCreate(
            ['email' => 'kavitha.reddy@example.com'],
            ['name' => 'Kavitha Reddy', 'phone' => '+91-90000-00001', 'city' => 'Hyderabad', 'branch_id' => $hyderabad->id]
        );
        $client2 = Client::firstOrCreate(
            ['email' => 'deepak.verma@example.com'],
            ['name' => 'Deepak Verma', 'phone' => '+91-90000-00002', 'city' => 'Chennai', 'branch_id' => $chennai->id]
        );
        $client3 = Client::firstOrCreate(
            ['email' => 'ramesh.nair@example.com'],
            ['name' => 'Ramesh Nair', 'phone' => '+91-90000-00003', 'city' => 'Hyderabad', 'branch_id' => $hyderabad->id]
        );

        $template = WorkflowTemplate::where('is_default', true)->firstOrFail();
        $stages = $template->stages()->get();

        $file1 = FileCase::firstOrCreate(
            ['case_no' => 'LXT-2026-0001'],
            [
                'branch_id' => $hyderabad->id,
                'client_id' => $client->id,
                'workflow_template_id' => $template->id,
                'current_stage_id' => $stages[2]->id, // Paralegal Processing
                'property_type' => 'Apartment',
                'loan_type' => 'Housing Loan',
                'sourcing_channel' => 'Bank DSA',
                'sourced_by' => 'Rajiv Menon (SBI DSA)',
                'property_address' => '2BHK Flat, Hitech City, Hyderabad',
                'district' => 'Hyderabad',
                'pincode' => '500081',
                'bank_name' => 'State Bank of India',
                'loan_amount' => 6500000,
                'priority' => 'High',
                'status' => 'On Track',
                'advocate_id' => $advocate->id,
                'paralegal_id' => $paralegal->id,
                'created_by' => $admin->id,
                'front_desk_user_id' => $frontDesk->id,
                'notes' => 'EC extraction in progress from Sub-Registrar office.',
                'stage_entered_at' => now()->subDays(2),
            ]
        );

        $file2 = FileCase::firstOrCreate(
            ['case_no' => 'LXT-2026-0002'],
            [
                'branch_id' => $chennai->id,
                'client_id' => $client2->id,
                'workflow_template_id' => $template->id,
                'current_stage_id' => $stages[0]->id, // Front Desk Intake
                'property_type' => 'Residential',
                'loan_type' => 'Purchase Loan',
                'sourcing_channel' => 'Walk-in',
                'property_address' => 'Villa 12, Palm Springs, Chennai',
                'district' => 'Chennai',
                'pincode' => '600002',
                'bank_name' => 'Axis Bank',
                'loan_amount' => 12000000,
                'priority' => 'Medium',
                'status' => 'New',
                'created_by' => $admin->id,
                'front_desk_user_id' => $frontDesk->id,
                'notes' => 'New file received. Initial assessment pending.',
                'stage_entered_at' => now(),
            ]
        );

        $file3 = FileCase::firstOrCreate(
            ['case_no' => 'LXT-2026-0003'],
            [
                'branch_id' => $hyderabad->id,
                'client_id' => $client3->id,
                'workflow_template_id' => $template->id,
                'current_stage_id' => $stages[4]->id, // Quality Check
                'property_type' => 'Agricultural',
                'loan_type' => 'Loan Against Property',
                'sourcing_channel' => 'Branch Referral',
                'sourced_by' => 'HDFC Kompally Branch',
                'property_address' => 'Agricultural Land, Shamshabad Road',
                'district' => 'Hyderabad',
                'pincode' => '501218',
                'bank_name' => 'HDFC Bank',
                'loan_amount' => 4200000,
                'priority' => 'Medium',
                'status' => 'On Track',
                'advocate_id' => $advocate->id,
                'paralegal_id' => $paralegal->id,
                'created_by' => $frontDesk->id,
                'front_desk_user_id' => $frontDesk->id,
                'notes' => 'Awaiting quality check sign-off before printing.',
                'stage_entered_at' => now()->subHours(6),
            ]
        );

        // Case worker = owner / client POC for the Hyderabad files.
        foreach ([$file1, $file3] as $f) {
            if (! $f->case_worker_id) {
                $f->update(['case_worker_id' => $caseWorker->id]);
            }
        }

        Task::firstOrCreate(
            ['title' => 'Extract EC from Sub-Registrar', 'file_case_id' => $file1->id],
            ['assignee_id' => $paralegal->id, 'created_by' => $admin->id, 'priority' => 'High', 'status' => 'In Progress', 'due_date' => now()->addDays(3)]
        );

        Task::firstOrCreate(
            ['title' => 'Contact client for NOC from Society', 'file_case_id' => $file1->id],
            ['assignee_id' => $paralegal->id, 'created_by' => $admin->id, 'priority' => 'High', 'status' => 'Pending', 'due_date' => now()->subDays(2)] // overdue
        );

        Task::firstOrCreate(
            ['title' => 'Prepare senior review summary', 'file_case_id' => $file1->id],
            ['assignee_id' => $advocate->id, 'created_by' => $admin->id, 'priority' => 'Medium', 'status' => 'Completed', 'due_date' => now()->subDays(5)]
        );

        Task::firstOrCreate(
            ['title' => 'Initial document assessment', 'file_case_id' => $file2->id],
            ['assignee_id' => $manager->id, 'created_by' => $admin->id, 'priority' => 'Medium', 'status' => 'In Progress', 'due_date' => now()->addDays(1)]
        );

        $this->seedAppointments($file1, $file2, $client, $client2, $advocate, $paralegal, $frontDesk);
        $this->seedStageHistory($file1, $file2, $file3, $stages, $frontDesk, $advocate, $paralegal, $qc);
        $this->seedAttendance([$advocate, $manager, $paralegal, $subAdmin, $frontDesk, $qc]);
    }

    /**
     * Directly models "sometimes two documents or five documents might have
     * been asked, but only two documents came... an appointment is given
     * for another day" — file1 shows a completed partial drop-off followed
     * by an upcoming discussion; file2 shows a first appointment freshly booked.
     */
    protected function seedAppointments($file1, $file2, $client, $client2, $advocate, $paralegal, $frontDesk): void
    {
        \App\Models\Appointment::firstOrCreate(
            ['file_case_id' => $file1->id, 'scheduled_at' => now()->subDays(3)->setTime(11, 0)],
            [
                'client_id' => $client->id,
                'staff_id' => $paralegal->id,
                'created_by' => $frontDesk->id,
                'type' => 'document_submission',
                'status' => 'completed',
                'documents_expected' => 'Sale Deed, Chain of Title, EC, Tax Receipts, NOC from Society',
                'documents_received' => 'Sale Deed, Chain of Title, EC, Tax Receipts (NOC pending)',
                'notes' => 'Client could not locate NOC from society; follow-up appointment given.',
            ]
        );

        \App\Models\Appointment::firstOrCreate(
            ['file_case_id' => $file1->id, 'scheduled_at' => now()->addDays(1)->setTime(10, 0)],
            [
                'client_id' => $client->id,
                'staff_id' => $advocate->id,
                'created_by' => $frontDesk->id,
                'type' => 'discussion',
                'status' => 'scheduled',
                'documents_expected' => 'NOC from Society',
                'notes' => 'Discuss chain-of-title gap 1998-2004.',
            ]
        );

        \App\Models\Appointment::firstOrCreate(
            ['file_case_id' => $file2->id, 'scheduled_at' => now()->addDays(2)->setTime(15, 0)],
            [
                'client_id' => $client2->id,
                'staff_id' => $advocate->id,
                'created_by' => $frontDesk->id,
                'type' => 'document_submission',
                'status' => 'scheduled',
                'documents_expected' => 'Sale Agreement, Approved Building Plan, Encumbrance Certificate',
            ]
        );
    }

    /**
     * Backfills FileStageHistory rows for seeded files so the "Time in Each
     * Stage" tab and Staff Performance turnaround numbers aren't empty —
     * in normal operation WorkflowEngine writes these automatically on
     * every transition.
     */
    protected function seedStageHistory($file1, $file2, $file3, $stages, $frontDesk, $advocate, $paralegal, $qc): void
    {
        $make = fn ($file, $stageIdx, $handler, $enteredAt, ?int $durationMin) =>
            \App\Models\FileStageHistory::firstOrCreate(
                ['file_case_id' => $file->id, 'workflow_stage_id' => $stages[$stageIdx]->id, 'entered_at' => $enteredAt],
                [
                    'handled_by' => $handler->id,
                    'left_at' => $durationMin ? $enteredAt->copy()->addMinutes($durationMin) : null,
                    'duration_minutes' => $durationMin,
                ]
            );

        // file1: Front Desk (closed) -> Advocate Review (closed) -> Paralegal Processing (open, current)
        $make($file1, 0, $frontDesk, now()->subDays(6), 90);
        $make($file1, 1, $advocate, now()->subDays(6)->addMinutes(90), 3200);
        $make($file1, 2, $paralegal, now()->subDays(2), null);

        // file2: just arrived at Front Desk
        $make($file2, 0, $frontDesk, now()->subHours(2), null);

        // file3: full run through to Quality Check
        $make($file3, 0, $frontDesk, now()->subDays(4), 60);
        $make($file3, 1, $advocate, now()->subDays(4)->addMinutes(60), 2400);
        $make($file3, 2, $paralegal, now()->subDays(2)->addHours(2), 1800);
        $make($file3, 3, $advocate, now()->subDays(1), 720);
        $make($file3, 4, $qc, now()->subHours(6), null);
    }

    /**
     * Backfills two weeks of punch-clock history so Admin > Staff Attendance,
     * My Attendance, and Staff Performance aren't empty on first login.
     */
    protected function seedAttendance(array $staff): void
    {
        $modes = ['office', 'office', 'office', 'wfh', 'field'];

        foreach ($staff as $person) {
            for ($i = 13; $i >= 0; $i--) {
                $date = now()->subDays($i);
                if ($date->isWeekend() || $date->isToday()) {
                    continue;
                }

                $mode = $modes[array_rand($modes)];
                $lateRoll = rand(1, 10);
                $clockInTime = $lateRoll === 1 ? '09:25:00' : '08:55:00';
                $clockIn = $date->copy()->setTimeFromTimeString($clockInTime);
                $clockOut = $clockIn->copy()->addMinutes(rand(420, 540)); // 7-9 hrs

                $lunchStart = $clockIn->copy()->setTimeFromTimeString('13:00:00');
                $breakMinutes = rand(30, 50);
                $lunchEnd = $lunchStart->copy()->addMinutes($breakMinutes);
                $gross = $clockIn->diffInMinutes($clockOut);

                $attendance = \App\Models\StaffAttendance::firstOrCreate(
                    ['user_id' => $person->id, 'work_date' => $date->toDateString()],
                    [
                        'work_mode' => $mode,
                        'clock_in' => $clockIn,
                        'clock_out' => $clockOut,
                        'clock_in_label' => match ($mode) {
                            'office' => $person->branch?->name ?? 'Office',
                            'wfh' => 'Working from home',
                            default => 'Field visit',
                        },
                        'break_minutes' => $breakMinutes,
                        'worked_minutes' => max(0, $gross - $breakMinutes),
                        'status' => $lateRoll === 1 ? 'late' : 'present',
                    ]
                );

                if ($attendance->breaks()->doesntExist() && $lunchEnd->lt($clockOut)) {
                    $attendance->breaks()->create([
                        'started_at' => $lunchStart,
                        'ended_at' => $lunchEnd,
                        'duration_minutes' => $breakMinutes,
                    ]);
                    $attendance->update([
                        'break_minutes' => $breakMinutes,
                        'worked_minutes' => max(0, $gross - $breakMinutes),
                    ]);
                }
            }
        }
    }
}
