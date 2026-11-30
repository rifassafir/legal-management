<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class FileDocument extends Model
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'notes', 'is_received', 'version', 'requested_at'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('document');
    }

    protected $fillable = [
        'file_case_id', 'name', 'notes', 'storage_path', 'checksum', 'version', 'is_received', 'uploaded_by',
        'requested_at', 'client_notified_at',
    ];

    protected function casts(): array
    {
        return [
            'is_received' => 'boolean',
            'requested_at' => 'datetime',
            'client_notified_at' => 'datetime',
        ];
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
