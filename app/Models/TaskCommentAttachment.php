<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskCommentAttachment extends Model
{
    protected $fillable = [
        'task_comment_id',
        'file_path',
        'original_filename',
        'mime_type',
        'file_size',
        'type',
    ];

    protected $casts = [
        'file_size' => 'integer',
    ];

    public function comment(): BelongsTo
    {
        return $this->belongsTo(TaskComment::class, 'task_comment_id');
    }

    public function getFormattedFileSizeAttribute(): string
    {
        $bytes = $this->file_size;
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 2).' م.ب';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024, 2).' ك.ب';
        }

        return $bytes.' بايت';
    }
}
