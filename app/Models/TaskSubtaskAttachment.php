<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class TaskSubtaskAttachment extends Model
{
    public const ALLOWED_MIME_TYPES = [
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'image/jpeg',
        'image/png',
        'image/gif',
        'application/zip',
    ];

    public const MAX_FILE_SIZE = 10 * 1024 * 1024; // 10MB

    protected $fillable = [
        'task_subtask_id',
        'filename',
        'original_filename',
        'file_path',
        'file_size',
        'mime_type',
        'uploaded_by',
        'view_count',
    ];

    protected static function booted(): void
    {
        static::deleting(function (TaskSubtaskAttachment $attachment) {
            if ($attachment->fileExists()) {
                Storage::disk('public')->delete($attachment->file_path);
            }
        });
    }

    public function subtask(): BelongsTo
    {
        return $this->belongsTo(TaskSubtask::class, 'task_subtask_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime_type, 'image/');
    }

    public function getFormattedFileSizeAttribute(): string
    {
        $bytes = $this->file_size;
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, 2).' '.$units[$i];
    }

    public function fileExists(): bool
    {
        return Storage::disk('public')->exists($this->file_path);
    }
}
