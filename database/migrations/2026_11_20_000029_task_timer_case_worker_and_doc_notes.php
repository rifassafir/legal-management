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
     * Review-round changes:
     *  1. Task timer — task_time_entries holds one row per working session
     *     (start → pause/complete). Active time = sum of sessions; the gaps
     *     between sessions are paused/idle time. Tasks gain a "Paused" status.
     *  2. Case Worker — file owner / client point of contact (case_worker_id)
     *     plus a "case_worker" role.
     *  3. Per-document notes on the checklist (shown on the client PDF).
     *  5. Leave — "request cancellation" after the self-cancel cutoff.
     */
    public function up(): void
    {
        // 1. Task timer
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE tasks MODIFY status ENUM('Pending','In Progress','Paused','Completed') NOT NULL DEFAULT 'Pending'");
        }

        // Tasks already "In Progress" have no timer running (nobody started
        // one). Mark them Paused so the next Resume starts an accurate timer
        // and "In Progress" always means "timer running".
        DB::table('tasks')->where('status', 'In Progress')->update(['status' => 'Paused']);

        Schema::create('task_time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();      // who was working
            $table->foreignId('file_case_id')->nullable()->constrained()->nullOnDelete(); // denormalised for file reports
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();                            // null = running now
            $table->unsignedInteger('duration_seconds')->nullable();
            // why the session ended: paused, auto_paused (another task started),
            // completed, reassigned, break, clock_out, status_changed
            $table->string('end_reason', 30)->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'ended_at']);
            $table->index(['task_id', 'started_at']);
            $table->index(['file_case_id', 'started_at']);
        });

        // 2. Case Worker
        Schema::table('file_cases', function (Blueprint $table) {
            $table->foreignId('case_worker_id')->nullable()->after('paralegal_id')->constrained('users')->nullOnDelete();
        });

        // 3. Document notes
        Schema::table('file_documents', function (Blueprint $table) {
            $table->text('notes')->nullable()->after('name');
        });

        // 5. Leave cancellation after cutoff
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->timestamp('cancellation_requested_at')->nullable()->after('cancelled_by');
            $table->text('cancellation_reason')->nullable()->after('cancellation_requested_at');
        });

        if (Schema::hasTable('roles')) {
            $role = Role::firstOrCreate(['name' => 'case_worker', 'guard_name' => 'web'], ['description' => 'Case Worker']);
            $role->givePermissionTo(Permission::whereIn('name', [
                'files.view', 'files.edit', 'tasks.manage', 'tasks.assign', 'clients.manage', 'appointments.manage',
            ])->get());
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        Role::where('name', 'case_worker')->delete();

        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropColumn(['cancellation_requested_at', 'cancellation_reason']);
        });
        Schema::table('file_documents', function (Blueprint $table) {
            $table->dropColumn('notes');
        });
        Schema::table('file_cases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('case_worker_id');
        });
        Schema::dropIfExists('task_time_entries');

        if (DB::getDriverName() === 'mysql') {
            DB::table('tasks')->where('status', 'Paused')->update(['status' => 'In Progress']);
            DB::statement("ALTER TABLE tasks MODIFY status ENUM('Pending','In Progress','Completed') NOT NULL DEFAULT 'Pending'");
        }
    }
};
