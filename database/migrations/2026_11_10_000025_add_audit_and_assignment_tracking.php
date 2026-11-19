<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Audit trail + strict task assignment + performance timestamps.
     *
     * - updated_by on the main editable records ("Updated by").
     * - file_cases.completed_at so turnaround is measured from the real
     *   completion moment, not whatever last touched updated_at.
     * - tasks get assigned_by/assigned_at/started_at/completed_at/
     *   completed_by and an optional workflow stage, plus a
     *   task_assignments history table ("Assigned by", reassignment log).
     * - appointments.purpose for the appointment listing.
     * - users.last_login_ip / password_changed_at for the admin security view.
     */
    public function up(): void
    {
        Schema::table('file_cases', function (Blueprint $table) {
            $table->foreignId('updated_by')->nullable()->after('front_desk_user_id')->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable()->after('stage_entered_at');
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('workflow_stage_id')->nullable()->after('file_case_id')->constrained()->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->after('assignee_id')->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable()->after('assigned_by');
            $table->timestamp('started_at')->nullable()->after('due_date');
            $table->timestamp('completed_at')->nullable()->after('started_at');
            $table->foreignId('completed_by')->nullable()->after('completed_at')->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
        });

        Schema::create('task_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['task_id', 'created_at']);
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->string('purpose')->nullable()->after('type');
            $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
            $table->timestamp('password_changed_at')->nullable()->after('last_login_ip');
        });

        // Backfill so existing rows report sensible numbers straight away.
        DB::table('file_cases')->where('status', 'Completed')->whereNull('completed_at')
            ->update(['completed_at' => DB::raw('updated_at')]);

        DB::table('tasks')->whereNull('assigned_at')->whereNotNull('assignee_id')
            ->update(['assigned_at' => DB::raw('created_at'), 'assigned_by' => DB::raw('created_by')]);
        DB::table('tasks')->where('status', 'Completed')->whereNull('completed_at')
            ->update(['completed_at' => DB::raw('updated_at'), 'completed_by' => DB::raw('assignee_id')]);

        foreach (DB::table('tasks')->whereNotNull('assignee_id')->get() as $task) {
            DB::table('task_assignments')->insert([
                'task_id' => $task->id,
                'from_user_id' => null,
                'to_user_id' => $task->assignee_id,
                'assigned_by' => $task->created_by,
                'note' => 'Initial assignment',
                'created_at' => $task->created_at,
                'updated_at' => $task->created_at,
            ]);
        }

        // New permission: who may assign/reassign tasks to OTHER people.
        // Granted additively so any custom matrix edits are left intact.
        if (Schema::hasTable('permissions')) {
            $permission = Permission::firstOrCreate(['name' => 'tasks.assign', 'guard_name' => 'web']);
            foreach (['admin', 'sub_admin', 'manager', 'advocate'] as $roleName) {
                Role::where('name', $roleName)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['last_login_ip', 'password_changed_at']);
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('updated_by');
            $table->dropColumn('purpose');
        });

        Schema::dropIfExists('task_assignments');

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('workflow_stage_id');
            $table->dropConstrainedForeignId('assigned_by');
            $table->dropConstrainedForeignId('completed_by');
            $table->dropConstrainedForeignId('updated_by');
            $table->dropColumn(['assigned_at', 'started_at', 'completed_at']);
        });

        Schema::table('file_cases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('updated_by');
            $table->dropColumn('completed_at');
        });

        Permission::where('name', 'tasks.assign')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
