<?php

namespace App\Models;

use App\Models\Concerns\TracksUserStamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Appointment extends Model
{
    use LogsActivity, TracksUserStamps;

    public const TYPES = [
        'document_submission' => 'Document Submission',
        'discussion' => 'Discussion',
        'clarification' => 'Legal Clarification',
        'other' => 'Other',
    ];

    public const STATUSES = [
        'scheduled' => 'Scheduled',
        'completed' => 'Completed',
        'no_show' => 'No Show',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = [
        'file_case_id', 'client_id', 'staff_id', 'created_by', 'updated_by', 'type', 'purpose',
        'scheduled_at', 'status', 'documents_expected', 'documents_received', 'notes',
    ];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // The client always follows the file, so it can never drift out of
        // sync when an appointment is moved to a different file on edit.
        static::saving(function (Appointment $appointment) {
            if ($appointment->file_case_id && ($appointment->isDirty('file_case_id') || ! $appointment->client_id)) {
                $appointment->client_id = FileCase::whereKey($appointment->file_case_id)->value('client_id');
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['file_case_id', 'staff_id', 'type', 'purpose', 'scheduled_at', 'status', 'documents_expected', 'documents_received', 'notes'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('appointment');
    }

    public function fileCase(): BelongsTo
    {
        return $this->belongsTo(FileCase::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }
}
