<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RoadmapPhase extends Model
{
    protected $fillable = [
        'roadmap_id',
        'name',
        'description',
        'target_date',
        'progress',
        'status',
        'order',
    ];

    protected $casts = [
        'target_date' => 'date',
        'progress' => 'integer',
        'order' => 'integer',
    ];

    public function roadmap(): BelongsTo
    {
        return $this->belongsTo(Roadmap::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(RoadmapTask::class, 'phase_id')->orderBy('order');
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'قيد الانتظار',
            'in_progress' => 'قيد التنفيذ',
            'completed' => 'مكتمل',
            'cancelled' => 'ملغي',
            default => $this->status,
        };
    }

    /**
     * حساب Progress من المهام المرتبطة (فقط المهام الرئيسية بدون parent)
     */
    public function calculateProgress(): int
    {
        $tasks = $this->tasks()->whereNull('parent_task_id')->get();
        if ($tasks->isEmpty()) {
            return $this->progress;
        }

        $totalProgress = $tasks->sum('progress');

        return (int) round($totalProgress / $tasks->count());
    }

    /**
     * تحديث Status بناءً على Progress
     */
    public function updateStatusFromProgress(): void
    {
        if ($this->progress >= 100 && $this->status !== 'completed') {
            $this->status = 'completed';
            $this->saveQuietly();
        } elseif ($this->progress > 0 && $this->status === 'pending') {
            $this->status = 'in_progress';
            $this->saveQuietly();
        }
    }
}
