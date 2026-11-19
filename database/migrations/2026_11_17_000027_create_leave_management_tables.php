<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Leave management.
     *
     *  leave_types            Casual / Sick / Earned… with a default yearly allowance.
     *  leave_entitlements     Allowance overrides — per ROLE or per INDIVIDUAL.
     *  leave_approval_rules   Who a rule covers: everyone, a ROLE, or an INDIVIDUAL.
     *  leave_approval_steps   The rule's ordered approval chain; each level is
     *                         the reporting manager, anyone in a role, or a named user.
     *  leave_requests         The application itself.
     *  leave_request_approvals One row per level, snapshotted at submission so
     *                         later rule edits never rewrite an in-flight request.
     */
    public function up(): void
    {
        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 10)->unique();
            $table->string('color', 20)->default('primary');
            $table->decimal('default_days_per_year', 5, 1)->default(0);
            $table->boolean('is_paid')->default(true);
            $table->boolean('allow_half_day')->default(true);
            $table->boolean('requires_reason')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('leave_entitlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_type_id')->constrained()->cascadeOnDelete();
            $table->enum('applies_to', ['role', 'user']);
            $table->foreignId('role_id')->nullable()->constrained('roles')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->decimal('days_per_year', 5, 1);
            $table->timestamps();

            $table->unique(['leave_type_id', 'applies_to', 'role_id', 'user_id'], 'leave_entitlement_target_unique');
        });

        Schema::create('leave_approval_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->enum('applies_to', ['everyone', 'role', 'user']);
            $table->foreignId('role_id')->nullable()->constrained('roles')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('leave_approval_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_approval_rule_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('level');
            $table->enum('approver_type', ['reporting_manager', 'role', 'user']);
            $table->foreignId('approver_role_id')->nullable()->constrained('roles')->nullOnDelete();
            $table->foreignId('approver_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained();
            $table->date('start_date');
            $table->date('end_date');
            $table->enum('day_portion', ['full', 'first_half', 'second_half'])->default('full');
            $table->decimal('days', 5, 1);
            $table->text('reason')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending');
            $table->unsignedTinyInteger('current_level')->default(1);
            $table->foreignId('leave_approval_rule_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'status', 'start_date']);
        });

        Schema::create('leave_request_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_request_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('level');
            $table->enum('approver_type', ['reporting_manager', 'role', 'user', 'fallback_admin']);
            $table->foreignId('approver_role_id')->nullable()->constrained('roles')->nullOnDelete();
            $table->foreignId('approver_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('status', ['waiting', 'pending', 'approved', 'rejected', 'skipped'])->default('waiting');
            $table->foreignId('acted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('comment')->nullable();
            $table->boolean('was_override')->default(false);
            $table->timestamp('acted_at')->nullable();
            $table->timestamps();
        });

        // Approved leave shows up in attendance as its own status.
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE staff_attendances MODIFY status ENUM('present','late','half_day','absent','on_leave') NOT NULL DEFAULT 'present'");
        }
        Schema::table('staff_attendances', function (Blueprint $table) {
            $table->foreignId('leave_request_id')->nullable()->after('status')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('staff_attendances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('leave_request_id');
        });
        if (DB::getDriverName() === 'mysql') {
            DB::table('staff_attendances')->where('status', 'on_leave')->update(['status' => 'absent']);
            DB::statement("ALTER TABLE staff_attendances MODIFY status ENUM('present','late','half_day','absent') NOT NULL DEFAULT 'present'");
        }

        Schema::dropIfExists('leave_request_approvals');
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('leave_approval_steps');
        Schema::dropIfExists('leave_approval_rules');
        Schema::dropIfExists('leave_entitlements');
        Schema::dropIfExists('leave_types');
    }
};
