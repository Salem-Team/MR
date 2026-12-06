<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaskComment extends Model
{
    public const TYPE_TEXT = 'text';

    public const TYPE_FILE = 'file';

    public const TYPE_VOICE = 'voice';

    public const TYPE_LOCATION = 'location';

    public const TYPE_IMAGE = 'image';

    public const TYPE_VIDEO = 'video';

    protected $fillable = [
        'task_id',
        'user_id',
        'content',
        'type',
        'is_edited',
        'read_at',
        'location_lat',
        'location_lng',
        'location_label',
    ];

    protected $casts = [
        'is_edited' => 'boolean',
        'read_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (TaskComment $comment) {
            if ($comment->isDirty('content')) {
                $comment->is_edited = true;
            }
        });
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TaskCommentAttachment::class, 'task_comment_id');
    }

    public function canBeEditedBy(User $user): bool
    {
        return $this->user_id === $user->id;
    }

    public function canBeDeletedBy(User $user): bool
    {
        return $this->user_id === $user->id || $user->isSuperAdminOrAdmin();
    }

    public function getFormattedCreatedAtAttribute(): string
    {
        return $this->created_at->format('Y-m-d H:i');
    }

    public function scopeChronological($query)
    {
        return $query->orderBy('created_at', 'asc');
    }

    public function scopeReverseChronological($query)
    {
        return $query->orderBy('created_at', 'desc');
    }
}
