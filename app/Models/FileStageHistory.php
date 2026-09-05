<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FileStageHistory extends Model
{
    protected $fillable = ['file_case_id', 'workflow_stage_id', 'handled_by', 'entered_at', 'left_at', 'duration_minutes'];

    protected function casts(): array
    {
        return ['entered_at' => 'datetime', 'left_at' => 'datetime'];
    }

    public function fileCase(): BelongsTo
    {
        return $this->belongsTo(FileCase::class);
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(WorkflowStage::class, 'workflow_stage_id');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
