<?php

namespace Database\Seeders;

use App\Models\LeaveApprovalRule;
use App\Models\LeaveEntitlement;
use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

/**
 * Starter leave setup — all editable under Leave > Leave Types & Allowances
 * and Leave > Leave Approval Rules. Safe to re-run (firstOrCreate).
 */
class LeaveSeeder extends Seeder
{
    public function run(): void
    {
        LeaveType::firstOrCreate(['code' => 'CL'], ['name' => 'Casual Leave', 'color' => 'primary', 'default_days_per_year' => 12]);
        LeaveType::firstOrCreate(['code' => 'SL'], ['name' => 'Sick Leave', 'color' => 'info', 'default_days_per_year' => 12]);
        $earned = LeaveType::firstOrCreate(['code' => 'EL'], ['name' => 'Earned Leave', 'color' => 'warning', 'default_days_per_year' => 15, 'allow_half_day' => false, 'requires_reason' => true]);
        LeaveType::firstOrCreate(['code' => 'LOP'], ['name' => 'Loss of Pay', 'color' => 'gray', 'default_days_per_year' => 0, 'is_paid' => false, 'requires_reason' => true]);

        // Role-based allowance example: managers and advocates get 18 days EL.
        foreach (['manager', 'advocate'] as $roleName) {
            if ($role = Role::where('name', $roleName)->first()) {
                LeaveEntitlement::firstOrCreate(
                    ['leave_type_id' => $earned->id, 'applies_to' => 'role', 'role_id' => $role->id],
                    ['days_per_year' => 18],
                );
            }
        }

        // Default: everyone's leave goes to their reporting manager.
        $everyone = LeaveApprovalRule::firstOrCreate(
            ['applies_to' => 'everyone'],
            ['name' => 'Default — reporting manager', 'is_active' => true],
        );
        if ($everyone->steps()->doesntExist()) {
            $everyone->steps()->create(['level' => 1, 'approver_type' => 'reporting_manager']);
        }

        // Role-based two-level example: paralegals → reporting manager, then any advocate.
        if (($paralegal = Role::where('name', 'paralegal')->first()) && ($advocate = Role::where('name', 'advocate')->first())) {
            $rule = LeaveApprovalRule::firstOrCreate(
                ['applies_to' => 'role', 'role_id' => $paralegal->id],
                ['name' => 'Paralegals — manager then advocate', 'is_active' => true],
            );
            if ($rule->steps()->doesntExist()) {
                $rule->steps()->createMany([
                    ['level' => 1, 'approver_type' => 'reporting_manager'],
                    ['level' => 2, 'approver_type' => 'role', 'approver_role_id' => $advocate->id],
                ]);
            }
        }

    }
}
