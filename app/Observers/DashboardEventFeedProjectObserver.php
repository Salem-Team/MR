<?php

namespace App\Observers;

use App\Models\Project;
use App\Services\Dashboard\DashboardEventFeedRecorder;

final class DashboardEventFeedProjectObserver
{
    public function __construct(
        private readonly DashboardEventFeedRecorder $recorder
    ) {}

    public function created(Project $project): void
    {
        $this->recorder->recordProjectCreated($project);
    }
}
