<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Directly models this from the client's narrative: "sometimes two
     * documents or five documents might have been asked, but only two
     * documents came... an appointment is given for another day... multiple
     * appointments are given" — so this is a one-to-many per file, not a
     * single "next appointment" field.
     */
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained();
            $table->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete(); // advocate/paralegal meeting the client
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('type', ['document_submission', 'discussion', 'clarification', 'other'])->default('document_submission');
            $table->dateTime('scheduled_at');
            $table->enum('status', ['scheduled', 'completed', 'no_show', 'cancelled'])->default('scheduled');
            $table->text('documents_expected')->nullable(); // free text, e.g. "EC, Tax Receipt, NOC"
            $table->text('documents_received')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
