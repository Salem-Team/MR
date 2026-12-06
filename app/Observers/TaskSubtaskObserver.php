<?php

namespace App\Observers;

use App\Models\TaskSubtask;

class TaskSubtaskObserver
{
    public function created(TaskSubtask $taskSubtask): void
    {
        $this->recalculateTaskProgress($taskSubtask);
    }

    public function updated(TaskSubtask $taskSubtask): void
    {
        if ($taskSubtask->wasChanged('is_completed')) {
            $this->updateTaskStatusIfAllCompleted($taskSubtask);
            $this->recalculateTaskProgress($taskSubtask);
        }
    }

    public function deleted(TaskSubtask $taskSubtask): void
    {
        $this->recalculateTaskProgress($taskSubtask);
    }

    public function restored(TaskSubtask $taskSubtask): void
    {
        $this->recalculateTaskProgress($taskSubtask);
    }

    private function recalculateTaskProgress(TaskSubtask $taskSubtask): void
    {
        if ($taskSubtask->task) {
            $task = $taskSubtask->task;
            $task->recalculateProgress();

            if ($task->project) {
                $newProjectProgress = $task->project->calculateProgressFromTasks();
                $task->project->updateQuietly(['progress' => $newProjectProgress ?? 0]);
                $task->project->syncStatusFromTasks();
            }
        }
    }

    private function updateTaskStatusIfAllCompleted(TaskSubtask $taskSubtask): void
    {
        $task = $taskSubtask->task;

        if (! $task || $task->status === 'completed') {
            return;
        }

        $totalSubtasks = $task->subtasks()->count();
        $completedSubtasks = $task->subtasks()->where('is_completed', true)->count();

        if ($totalSubtasks > 0 && $completedSubtasks === $totalSubtasks) {
            $task->updateQuietly([
                'status' => 'completed',
                'completed_at' => now(),
                'progress' => 100,
            ]);
        }
    }
}
