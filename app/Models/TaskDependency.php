<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskDependency extends Model
{
    protected $fillable = [
        'task_id',
        'depends_on_task_id',
        'created_by',
    ];

    protected static function booted(): void
    {
        static::creating(function (TaskDependency $dependency) {
            if ($dependency->task_id === $dependency->depends_on_task_id) {
                throw new \Exception('Task cannot depend on itself');
            }

            if (static::wouldCreateCircularDependency($dependency->task_id, $dependency->depends_on_task_id)) {
                throw new \Exception('This dependency would create a circular dependency');
            }
        });
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id');
    }

    public function dependsOnTask(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'depends_on_task_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected static function wouldCreateCircularDependency(int $taskId, int $dependsOnTaskId): bool
    {
        $visited = [];

        return static::hasCircularDependency($dependsOnTaskId, $taskId, $visited);
    }

    protected static function hasCircularDependency(int $currentTaskId, int $targetTaskId, array &$visited): bool
    {
        if (in_array($currentTaskId, $visited)) {
            return false;
        }

        if ($currentTaskId === $targetTaskId) {
            return true;
        }

        $visited[] = $currentTaskId;

        $dependencies = static::where('task_id', $currentTaskId)->pluck('depends_on_task_id');

        foreach ($dependencies as $dependencyId) {
            if (static::hasCircularDependency($dependencyId, $targetTaskId, $visited)) {
                return true;
            }
        }

        return false;
    }

    public static function getAllDependencies(int $taskId): array
    {
        $allDependencies = [];
        $visited = [];
        static::collectDependencies($taskId, $allDependencies, $visited);

        return array_unique($allDependencies);
    }

    protected static function collectDependencies(int $taskId, array &$allDependencies, array &$visited): void
    {
        if (in_array($taskId, $visited)) {
            return;
        }

        $visited[] = $taskId;

        $dependencies = static::where('task_id', $taskId)->pluck('depends_on_task_id');

        foreach ($dependencies as $dependencyId) {
            $allDependencies[] = $dependencyId;
            static::collectDependencies($dependencyId, $allDependencies, $visited);
        }
    }
}
