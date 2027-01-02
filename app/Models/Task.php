<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Task extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'description',
        'government_entity',
        'city',
        'project_id',
        'assigned_to',
        'priority',
        'status',
        'progress',
        'start_date',
        'due_date',
        'completed_at',
        'created_by',
    ];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'due_date' => 'date:Y-m-d',
        'completed_at' => 'date:Y-m-d',
        'progress' => 'integer',
    ];

    /** حالة التأخير محسوبة دائماً في كل استجابة (بدون استعلامات إضافية) */
    protected $appends = ['is_overdue', 'overdue_days', 'code'];

    /** الحالات التي لا يُحتسب لها تأخير */
    public static function nonOverdueStatuses(): array
    {
        return (array) \App\Models\ModuleSetting::get('projects.non_overdue_statuses', ['completed', 'cancelled']);
    }

    /**
     * كود مهمة موحّد بنمط أكواد الملفات (PRJ-2026-0003): ثابت ومشتق من
     * سنة الإنشاء + المعرّف، بلا عمود إضافي ولا حاجة لتعبئة بيانات قديمة.
     */
    public function getCodeAttribute(): string
    {
        $year = $this->created_at?->format('Y') ?? now()->format('Y');

        return sprintf('%s%s-%04d', \App\Models\ModuleSetting::get('projects.task_prefix', 'TSK-'), $year, (int) $this->id);
    }

    /**
     * تحويل كود مهمة مكتوب في البحث (TSK-2026-0042 أو tsk20260042#) إلى معرّف رقمي.
     */
    public static function idFromCodeSearch(string $search): ?int
    {
        if (preg_match('/^#?\s*'.preg_quote(rtrim((string) \App\Models\ModuleSetting::get('projects.task_prefix', 'TSK-'), '-'), '/').'\s*-?\s*\d{4}\s*-?\s*0*(\d+)\s*$/iu', trim($search), $m)) {
            return (int) $m[1];
        }

        return null;
    }

    protected static function booted(): void
    {
        static::saved(function (Task $task) {
            if ($task->project) {
                $newProgress = $task->project->calculateProgressFromTasks();
                $task->project->updateQuietly(['progress' => $newProgress ?? 0]);
                $task->project->syncStatusFromTasks();
            }
        });

        static::deleted(function (Task $task) {
            if ($task->project) {
                $newProgress = $task->project->calculateProgressFromTasks();
                $task->project->updateQuietly(['progress' => $newProgress ?? 0]);
                $task->project->syncStatusFromTasks();
            }
        });

        static::deleting(function (Task $task) {
            $task->dependsOn()->delete();
            $task->dependents()->delete();
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TaskAttachment::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class);
    }

    public function subtasks(): HasMany
    {
        return $this->hasMany(TaskSubtask::class)->orderBy('order_index');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'task_tag')
            ->withTimestamps();
    }

    public function activities(): HasMany
    {
        return $this->hasMany(TaskActivity::class);
    }

    public function dependsOn(): HasMany
    {
        return $this->hasMany(TaskDependency::class, 'task_id');
    }

    public function dependents(): HasMany
    {
        return $this->hasMany(TaskDependency::class, 'depends_on_task_id');
    }

    public function dependencies(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_dependencies', 'task_id', 'depends_on_task_id')
            ->withTimestamps();
    }

    public function dependentTasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_dependencies', 'depends_on_task_id', 'task_id')
            ->withTimestamps();
    }

    public function getCalculatedProgressAttribute(): int
    {
        $subtasksCount = $this->subtasks()->count();

        if ($subtasksCount > 0) {
            $completedSubtasks = $this->subtasks()->where('is_completed', true)->count();

            return (int) round(($completedSubtasks / $subtasksCount) * 100);
        }

        return match ($this->status) {
            'todo' => 0,
            'in_progress' => (int) \App\Models\ModuleSetting::get('projects.progress_in_progress', 50),
            'review' => (int) \App\Models\ModuleSetting::get('projects.progress_review', 75),
            'completed' => 100,
            default => 0,
        };
    }

    public function getCompletedSubtasksCountAttribute(): int
    {
        return $this->subtasks()->where('is_completed', true)->count();
    }

    public function getTotalSubtasksCountAttribute(): int
    {
        return $this->subtasks()->count();
    }

    public function getIsBlockedAttribute(): bool
    {
        return $this->dependencies()
            ->where('status', '!=', 'completed')
            ->exists();
    }

    public function recalculateProgress(): void
    {
        $calculatedProgress = $this->calculated_progress;
        $this->updateQuietly(['progress' => $calculatedProgress]);
        // حدث saved حسب إنجاز المشروع قبل تحديث نسبة هذه المهمة
        $this->project?->updateQuietly(['progress' => $this->project->calculateProgressFromTasks()]);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'todo' => 'قيد الانتظار',
            'in_progress' => 'قيد التنفيذ',
            'review' => 'قيد المراجعة',
            'completed' => 'مكتمل',
            'cancelled' => 'ملغي',
            default => $this->status,
        };
    }

    public function getPriorityLabelAttribute(): string
    {
        return match ($this->priority) {
            'low' => 'منخفضة',
            'medium' => 'متوسطة',
            'high' => 'عالية',
            'urgent' => 'عاجلة',
            default => (string) $this->priority,
        };
    }

    /**
     * المهام المتأخرة: تجاوزت تاريخ الاستحقاق وليست مكتملة أو ملغاة.
     */
    public function scopeOverdue($query)
    {
        return $query->whereNotNull('due_date')
            ->whereDate('due_date', '<', now()->toDateString())
            ->whereNotIn('status', self::nonOverdueStatuses());
    }

    public function getIsOverdueAttribute(): bool
    {
        return $this->due_date !== null
            && $this->due_date->lt(now()->startOfDay())
            && ! in_array($this->status, self::nonOverdueStatuses(), true);
    }

    /** عدد أيام التأخير (0 إن لم تكن متأخرة) */
    public function getOverdueDaysAttribute(): int
    {
        if (! $this->is_overdue) {
            return 0;
        }

        // round: يوم بداية التوقيت الصيفي 23 ساعة، فالقص كان يُنقص يوماً
        return (int) round($this->due_date->copy()->startOfDay()->diffInDays(now()->startOfDay()));
    }

    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    public function scopeByPriority($query, $priority)
    {
        return $query->where('priority', $priority);
    }
}
