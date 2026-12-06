<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class TaskAttachment extends Model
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
        'task_id',
        'filename',
        'original_filename',
        'file_path',
        'file_size',
        'mime_type',
        'uploaded_by',
        'view_count',
        'is_completed',
    ];

    protected $casts = [
        'is_completed' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::deleting(function (TaskAttachment $attachment) {
            if ($attachment->fileExists()) {
                Storage::disk('public')->delete($attachment->file_path);
            }
        });
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function getDownloadUrlAttribute(): string
    {
        return route('api.tasks.attachments.download', ['task' => $this->task_id, 'attachment' => $this->id]);
    }

    public function getPreviewUrlAttribute(): string
    {
        if ($this->isImage()) {
            return Storage::disk('public')->url($this->file_path);
        }

        return $this->download_url;
    }

    public function getThumbnailUrlAttribute(): ?string
    {
        if ($this->isImage()) {
            return Storage::disk('public')->url($this->file_path);
        }

        return null;
    }

    public function getPublicImageUrlAttribute(): ?string
    {
        if ($this->isImage() && $this->isSafeForPublicAccess()) {
            return Storage::disk('public')->url($this->file_path);
        }

        return null;
    }

    public function isPublicStorageAvailable(): bool
    {
        return Storage::disk('public')->exists($this->file_path);
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime_type, 'image/');
    }

    public function isSafeForPublicAccess(): bool
    {
        return in_array($this->mime_type, ['image/jpeg', 'image/png', 'image/gif']);
    }

    public function isPdf(): bool
    {
        return $this->mime_type === 'application/pdf';
    }

    public function isDocument(): bool
    {
        return in_array($this->mime_type, [
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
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
