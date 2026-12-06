<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskActivity extends Model
{
    public $timestamps = false;

    const UPDATED_AT = null;

    protected $fillable = [
        'task_id',
        'user_id',
        'action',
        'field_name',
        'old_value',
        'new_value',
        'description',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function log(
        int $taskId,
        int $userId,
        string $action,
        ?string $fieldName = null,
        ?string $oldValue = null,
        ?string $newValue = null,
        ?string $description = null
    ): self {
        return static::create([
            'task_id' => $taskId,
            'user_id' => $userId,
            'action' => $action,
            'field_name' => $fieldName,
            'old_value' => $oldValue,
            'new_value' => $newValue,
            'description' => $description,
            'created_at' => now(),
        ]);
    }

    public function getFormattedTimeAttribute(): string
    {
        return $this->created_at->format('Y-m-d H:i');
    }

    public function getFormattedDescriptionAttribute(): string
    {
        if ($this->description) {
            return $this->description;
        }

        return $this->generateDescription();
    }

    private function generateDescription(): string
    {
        $statusLabels = [
            'todo' => 'قيد الانتظار',
            'in_progress' => 'قيد التنفيذ',
            'review' => 'قيد المراجعة',
            'completed' => 'مكتمل',
            'cancelled' => 'ملغي',
        ];

        return match ($this->action) {
            'created' => 'تم إنشاء المهمة',
            'updated' => $this->field_name ? 'تم تحديث '.$this->field_name : 'تم تحديث المهمة',
            'status_changed' => sprintf(
                'تم تغيير الحالة من %s إلى %s',
                $statusLabels[$this->old_value] ?? $this->old_value,
                $statusLabels[$this->new_value] ?? $this->new_value
            ),
            'deleted' => 'تم حذف المهمة',
            'restored' => 'تم استعادة المهمة',
            'subtask_added' => $this->new_value ? "تم إضافة مهمة فرعية: {$this->new_value}" : 'تم إضافة مهمة فرعية',
            'subtask_updated' => $this->new_value ? "تم تحديث مهمة فرعية: {$this->new_value}" : 'تم تحديث مهمة فرعية',
            'subtask_deleted' => $this->new_value ? "تم حذف مهمة فرعية: {$this->new_value}" : 'تم حذف مهمة فرعية',
            'subtask_completed' => $this->new_value ? "تم إكمال مهمة فرعية: {$this->new_value}" : 'تم إكمال مهمة فرعية',
            'subtask_incomplete' => $this->new_value ? "تم إلغاء إكمال مهمة فرعية: {$this->new_value}" : 'تم إلغاء إكمال مهمة فرعية',
            'comment_added' => 'تم إضافة تعليق',
            'comment_updated' => 'تم تعديل تعليق',
            'comment_deleted' => 'تم حذف تعليق',
            'attachment_added' => $this->new_value ? "تم رفع مرفق: {$this->new_value}" : 'تم رفع مرفق',
            'attachment_deleted' => $this->new_value ? "تم حذف مرفق: {$this->new_value}" : 'تم حذف مرفق',
            'dependency_added' => 'تم إضافة تبعية لمهمة أخرى',
            'dependency_removed' => 'تم إزالة تبعية',
            'tag_attached' => $this->new_value ? "تم إضافة علامة: {$this->new_value}" : 'تم إضافة علامة',
            'tag_detached' => $this->new_value ? "تم إزالة علامة: {$this->new_value}" : 'تم إزالة علامة',
            default => $this->description ?? $this->action,
        };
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
