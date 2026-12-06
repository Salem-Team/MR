<?php

namespace App\Observers;

use App\Models\Task;
use App\Services\Dashboard\DashboardEventFeedRecorder;

final class DashboardEventFeedTaskObserver
{
    public function __construct(
        private readonly DashboardEventFeedRecorder $recorder
    ) {}

    public function saved(Task $task): void
    {
        if (! $task->wasRecentlyCreated) {
            $watched = ['status', 'name', 'assigned_to', 'priority', 'due_date', 'project_id'];
            if (! $task->wasChanged($watched)) {
                return;
            }
        }

        $this->recorder->recordTask($task);
    }
}
