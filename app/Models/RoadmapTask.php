<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class RoadmapTask extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'roadmap_id',
        'phase_id',
        'parent_task_id',
        'task_id',
        'name',
        'description',
        'progress',
        'status',
        'start_date',
        'due_date',
        'priority',
        'order',
        'created_by',
    ];

    protected $casts = [
        'start_date' => 'date',
        'due_date' => 'date',
        'progress' => 'integer',
        'order' => 'integer',
    ];

    protected static function booted(): void
    {
        // AUTO progress: leaf = from status; never accept manual progress
        static::saving(function (RoadmapTask $task) {
            if (! $task->subtasks()->exists()) {
                $task->progress = $task->computeProgressFromData();
            }
        });

        static::saved(function (RoadmapTask $task) {
            // Parent task: progress = avg(subtasks)
            if ($task->subtasks()->exists()) {
                $computed = $task->computeProgressFromData();
                if ($task->progress !== $computed) {
                    $task->progress = $computed;
                    $task->saveQuietly();
                }
            }
            $task->updateStatusFromProgress();

            // Cascade to parent task
            if ($task->parent_task_id) {
                $parentTask = static::find($task->parent_task_id);
                if ($parentTask) {
                    $parentTask->progress = $parentTask->calculateProgress();
                    $parentTask->updateStatusFromProgress();
                    $parentTask->saveQuietly();
                }
            }

            // Cascade to phase
            if ($task->phase_id) {
                $phase = $task->phase;
                if ($phase) {
                    $phase->progress = $phase->calculateProgress();
                    $phase->updateStatusFromProgress();
                    $phase->saveQuietly();
                }
            }

            // Cascade to roadmap
            if ($task->roadmap_id) {
                $roadmap = $task->roadmap;
                if ($roadmap) {
                    $roadmap->progress = $roadmap->calculateProgress();
                    $roadmap->updateStatusFromProgress();
                    $roadmap->saveQuietly();
                }
            }
        });

        static::deleted(function (RoadmapTask $task) {
            if ($task->phase_id) {
                $phase = RoadmapPhase::find($task->phase_id);
                if ($phase) {
                    $phase->progress = $phase->calculateProgress();
                    $phase->saveQuietly();
                }
            }
            if ($task->roadmap_id) {
                $roadmap = Roadmap::find($task->roadmap_id);
                if ($roadmap) {
                    $roadmap->progress = $roadmap->calculateProgress();
                    $roadmap->saveQuietly();
                }
            }
        });
    }

    public function roadmap(): BelongsTo
    {
        return $this->belongsTo(Roadmap::class);
    }

    public function phase(): BelongsTo
    {
        return $this->belongsTo(RoadmapPhase::class, 'phase_id');
    }

    public function parentTask(): BelongsTo
    {
        return $this->belongsTo(RoadmapTask::class, 'parent_task_id');
    }

    public function subtasks(): HasMany
    {
        return $this->hasMany(RoadmapTask::class, 'parent_task_id')->orderBy('order');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'roadmap_task_assignees', 'roadmap_task_id', 'user_id')
            ->withPivot(['role', 'assigned_by', 'assigned_at'])
            ->withTimestamps();
    }

    public function primaryAssignees(): BelongsToMany
    {
        return $this->assignees()->wherePivot('role', 'primary');
    }

    public function secondaryAssignees(): BelongsToMany
    {
        return $this->assignees()->wherePivot('role', 'secondary');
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
            'low' => 'منخفض',
            'medium' => 'متوسط',
            'high' => 'عالي',
            'urgent' => 'عاجل',
            default => $this->priority,
        };
    }

    /**
     * Progress from status only (leaf tasks). NO manual progress.
     * Data-driven: completed=100, cancelled=0, in_progress=50, review=75, todo=0.
     */
    public static function getProgressFromStatus(?string $status): int
    {
        return match ($status) {
            'completed' => 100,
            'cancelled' => 0,
            'in_progress' => 50,
            'review' => 75,
            'todo' => 0,
            default => 0,
        };
    }

    /**
     * Compute progress from real data only (no manual input).
     * Leaf: from status. Parent: average of subtasks' stored progress (already computed).
     */
    public function computeProgressFromData(): int
    {
        $subtasks = $this->subtasks()->get();
        if ($subtasks->isEmpty()) {
            return self::getProgressFromStatus($this->status);
        }

        return (int) round($subtasks->avg('progress') ?: 0);
    }

    /**
     * حساب Progress من المهام الفرعية (for phase/roadmap aggregation)
     */
    public function calculateProgress(): int
    {
        return $this->computeProgressFromData();
    }

    /**
     * تحديث Status بناءً على Progress (only when progress reaches 100 from subtasks)
     */
    public function updateStatusFromProgress(): void
    {
        if ($this->progress >= 100 && $this->status !== 'completed') {
            $this->status = 'completed';
            $this->saveQuietly();
        } elseif ($this->progress > 0 && $this->progress < 100 && $this->status === 'todo') {
            $this->status = 'in_progress';
            $this->saveQuietly();
        }
    }
}
