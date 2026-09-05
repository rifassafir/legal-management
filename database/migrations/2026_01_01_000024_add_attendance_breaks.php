<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('staff_attendances', 'break_minutes')) {
            Schema::table('staff_attendances', function (Blueprint $table) {
                $table->unsignedInteger('break_minutes')->default(0)->after('worked_minutes');
            });
        }

        if (! Schema::hasTable('staff_attendance_breaks')) {
            Schema::create('staff_attendance_breaks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('staff_attendance_id')->constrained()->cascadeOnDelete();
                $table->timestamp('started_at');
                $table->timestamp('ended_at')->nullable();
                $table->unsignedInteger('duration_minutes')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_attendance_breaks');

        Schema::table('staff_attendances', function (Blueprint $table) {
            $table->dropColumn('break_minutes');
        });
    }
};
