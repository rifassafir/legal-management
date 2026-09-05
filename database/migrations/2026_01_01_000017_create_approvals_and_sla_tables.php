<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('file_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workflow_stage_id')->constrained();
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('decision', ['pending', 'approved', 'rejected', 'clarification_requested'])->default('pending');
            $table->text('comment')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('stage_sla_breaches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workflow_stage_id')->constrained();
            $table->timestamp('breached_at');
            $table->foreignId('escalated_to')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('resolved')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stage_sla_breaches');
        Schema::dropIfExists('file_approvals');
    }
};
