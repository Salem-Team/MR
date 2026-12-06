<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaskSubtask extends Model
{
    protected $fillable = [
        'task_id',
        'title',
        'government_entity',
        'city',
        'is_completed',
        'assigned_to',
        'order_index',
        'created_by',
    ];

    protected $casts = [
        'is_completed' => 'boolean',
        'order_index' => 'integer',
    ];

    protected static function booted(): void
    {
        static::deleting(function (TaskSubtask $subtask) {
            $subtask->attachments()->each(function (TaskSubtaskAttachment $attachment) {
                $attachment->delete();
            });
        });
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TaskSubtaskAttachment::class, 'task_subtask_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('order_index', 'asc');
    }

    public function scopeCompleted($query)
    {
        return $query->where('is_completed', true);
    }

    public function scopeIncomplete($query)
    {
        return $query->where('is_completed', false);
    }

    public function toggleCompletion(): bool
    {
        $this->is_completed = ! $this->is_completed;

        return $this->save();
    }

    public static function getNextOrderIndex(int $taskId): int
    {
        return static::where('task_id', $taskId)->max('order_index') + 1;
    }

    public static function reorderForTask(int $taskId, array $subtaskIds): void
    {
        foreach ($subtaskIds as $index => $subtaskId) {
            static::where('id', $subtaskId)
                ->where('task_id', $taskId)
                ->update(['order_index' => $index]);
        }
    }
}
