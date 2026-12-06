<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Roadmap extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'description',
        'type',
        'project_id',
        'status',
        'progress',
        'start_date',
        'end_date',
        'created_by',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'progress' => 'integer',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(RoadmapMilestone::class)->orderBy('order');
    }

    public function phases(): HasMany
    {
        return $this->hasMany(RoadmapPhase::class)->orderBy('order');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(RoadmapTask::class)->orderBy('order');
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'draft' => 'مسودة',
            'active' => 'نشط',
            'completed' => 'مكتمل',
            'cancelled' => 'ملغي',
            default => $this->status,
        };
    }

    public function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            'company' => 'شركة',
            'project' => 'مشروع',
            default => $this->type,
        };
    }

    /**
     * حساب Progress من Phases أو Tasks (يستغل العلاقات المحمّلة عند توفرها لتقليل الاستعلامات).
     */
    public function calculateProgress(): int
    {
        if ($this->relationLoaded('phases')) {
            if ($this->phases->isNotEmpty()) {
                return (int) round((float) $this->phases->avg('progress'));
            }
        } elseif ($this->phases()->exists()) {
            return (int) round((float) $this->phases()->avg('progress'));
        }

        $rootTasks = $this->relationLoaded('tasks')
            ? $this->tasks->filter(fn ($t) => $t->phase_id === null && $t->parent_task_id === null)->values()
            : $this->tasks()->whereNull('phase_id')->whereNull('parent_task_id')->get();

        if ($rootTasks->isEmpty()) {
            return (int) $this->progress;
        }

        return (int) round((float) $rootTasks->avg('progress'));
    }

    /**
     * تحديث Status بناءً على Progress
     */
    public function updateStatusFromProgress(): void
    {
        if ($this->progress >= 100 && $this->status !== 'completed') {
            $this->status = 'completed';
            $this->saveQuietly();
        } elseif ($this->progress > 0 && $this->status === 'draft') {
            $this->status = 'active';
            $this->saveQuietly();
        }
    }
}
