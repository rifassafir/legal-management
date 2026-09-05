<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sub_admin_scopes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('scope_type', ['branch', 'district', 'team']);
            $table->string('scope_value'); // branch id / district name / team name
            $table->timestamps();

            $table->unique(['user_id', 'scope_type', 'scope_value']);
        });

        Schema::create('user_permission_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('permission_name');
            $table->boolean('allow')->default(true); // true = extra grant, false = explicit revoke
            $table->timestamps();

            $table->unique(['user_id', 'permission_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_permission_overrides');
        Schema::dropIfExists('sub_admin_scopes');
    }
};
