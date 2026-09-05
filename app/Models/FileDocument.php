<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FileDocument extends Model
{
    protected $fillable = ['file_case_id', 'name', 'storage_path', 'checksum', 'version', 'is_received', 'uploaded_by'];

    protected function casts(): array
    {
        return ['is_received' => 'boolean'];
    }

    public function fileCase(): BelongsTo
    {
        return $this->belongsTo(FileCase::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
