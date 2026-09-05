<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class WorkflowTemplate extends Model
{
    protected $fillable = ['name', 'case_type', 'is_active', 'is_default'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_default' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::deleting(function (self $template): void {
            if ($template->fileCases()->exists()) {
                throw ValidationException::withMessages([
                    'id' => 'This workflow is used by existing file cases and cannot be deleted. Deactivate it instead.',
                ]);
            }
        });
    }

    public function isInUse(): bool
    {
        return $this->fileCases()->exists();
    }

    public function stages(): HasMany
    {
        return $this->hasMany(WorkflowStage::class)->orderBy('order');
    }

    public function transitions(): HasMany
    {
        return $this->hasMany(WorkflowTransition::class);
    }

    public function fileCases(): HasMany
    {
        return $this->hasMany(FileCase::class);
    }

    public function firstStage(): ?WorkflowStage
    {
        return $this->stages()->first();
    }
}
