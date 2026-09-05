<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('file_cases', function (Blueprint $table) {
            $table->id();
            $table->string('case_no')->unique(); // e.g. LXT-2026-0004
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workflow_template_id')->constrained();
            $table->foreignId('current_stage_id')->constrained('workflow_stages');
            $table->string('property_type')->nullable(); // Apartment / Residential / Agricultural / Commercial
            $table->string('property_address')->nullable();
            $table->string('district')->nullable();
            $table->string('pincode', 10)->nullable();
            $table->string('bank_name')->nullable();
            $table->decimal('loan_amount', 14, 2)->nullable();
            $table->enum('priority', ['Low', 'Medium', 'High'])->default('Medium');
            // derived/display status, recomputed by the workflow engine on every transition
            $table->enum('status', ['New', 'On Track', 'Pending Approval', 'Pending Clarification', 'Under Review', 'Completed'])->default('New');
            $table->foreignId('advocate_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('paralegal_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('stage_entered_at')->nullable(); // for SLA calculation
            $table->timestamps();
        });

        Schema::create('file_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_case_id')->constrained()->cascadeOnDelete();
            $table->string('name');            // e.g. "Encumbrance Certificate (30 yrs)"
            $table->string('storage_path')->nullable();
            $table->string('checksum')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_received')->default(false);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('file_documents');
        Schema::dropIfExists('file_cases');
    }
};
