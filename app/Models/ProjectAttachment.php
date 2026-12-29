<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ProjectAttachment extends Model
{
    public const ALLOWED_MIME_TYPES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
    ];

    public const MAX_FILE_SIZE = 5 * 1024 * 1024;

    /** أنواع وحجم الرفع من صفحة المشروع. */
    public const UPLOAD_RULES = 'required|file|max:10240|mimes:pdf,jpg,jpeg,png,gif,webp,doc,docx,xls,xlsx';

    protected $fillable = [
        'project_id',
        'design_type',
        'filename',
        'original_filename',
        'file_path',
        'disk',
        'file_size',
        'mime_type',
        'uploaded_by',
    ];

    protected static function booted(): void
    {
        static::deleting(function (ProjectAttachment $attachment) {
            if ($attachment->fileExists()) {
                Storage::disk($attachment->storageDisk())->delete($attachment->file_path);
            }
        });
    }

    public function storageDisk(): string
    {
        return $this->disk ?: 'public';
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime_type, 'image/');
    }

    public function isPdf(): bool
    {
        return $this->mime_type === 'application/pdf';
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
        return Storage::disk($this->storageDisk())->exists($this->file_path);
    }
}
