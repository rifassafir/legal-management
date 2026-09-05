<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * WorkflowStage tells you where a file IS. This table tells you where
     * it's BEEN and for how long — one row per (file, stage) visit, closed
     * out with entered_at/left_at/duration_minutes when the file moves on.
     * This is what "how many hours are spent on each file" and "files
     * processed per person per day" both get computed from.
     */
    public function up(): void
    {
        Schema::create('file_stage_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workflow_stage_id')->constrained();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('entered_at');
            $table->timestamp('left_at')->nullable();
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->timestamps();

            $table->index(['file_case_id', 'entered_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('file_stage_histories');
    }
};
