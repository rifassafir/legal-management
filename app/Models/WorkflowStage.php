<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Permission\Models\Role;

class WorkflowStage extends Model
{
    protected $fillable = ['workflow_template_id', 'name', 'order', 'sla_hours', 'requires_role_id', 'icon'];

    public function template(): BelongsTo
    {
        return $this->belongsTo(WorkflowTemplate::class, 'workflow_template_id');
    }

    public function requiredRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'requires_role_id');
    }

    public function outgoingTransitions(): HasMany
    {
        return $this->hasMany(WorkflowTransition::class, 'from_stage_id');
    }

    public function fileCases(): HasMany
    {
        return $this->hasMany(FileCase::class, 'current_stage_id');
    }

    public function isFinal(): bool
    {
        return ! $this->outgoingTransitions()->exists();
    }
}
