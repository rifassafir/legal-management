<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Per-user guided-tour progress: {"welcome": {"status": "completed", "at": "..."}}. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('tour_state')->nullable()->after('password_changed_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('tour_state');
        });
    }
};
