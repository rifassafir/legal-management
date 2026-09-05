<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StageSlaBreach extends Model
{
    protected $fillable = ['file_case_id', 'workflow_stage_id', 'breached_at', 'escalated_to', 'resolved'];

    protected function casts(): array
    {
        return ['breached_at' => 'datetime', 'resolved' => 'boolean'];
    }

    public function fileCase(): BelongsTo
    {
        return $this->belongsTo(FileCase::class);
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(WorkflowStage::class, 'workflow_stage_id');
    }

    public function escalatedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'escalated_to');
    }
}
