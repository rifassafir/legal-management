<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflow_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');                 // e.g. "Standard Residential Legal Opinion"
            $table->string('case_type')->nullable(); // Residential / Apartment / Agricultural / Commercial
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('workflow_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_template_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('order');
            $table->unsignedInteger('sla_hours')->default(48);
            // role that must approve movement OUT of this stage, if any
            $table->foreignId('requires_role_id')->nullable()->constrained('roles')->nullOnDelete();
            $table->string('icon')->nullable(); // UI hint, e.g. fa-gavel
            $table->timestamps();

            $table->unique(['workflow_template_id', 'order']);
        });

        Schema::create('workflow_transitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_template_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_stage_id')->constrained('workflow_stages')->cascadeOnDelete();
            $table->foreignId('to_stage_id')->constrained('workflow_stages')->cascadeOnDelete();
            $table->string('action_label');           // e.g. "Send for Senior Review", "Return for Clarification"
            $table->boolean('requires_approval')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_transitions');
        Schema::dropIfExists('workflow_stages');
        Schema::dropIfExists('workflow_templates');
    }
};
