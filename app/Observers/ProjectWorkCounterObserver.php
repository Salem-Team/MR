<?php

namespace App\Observers;

use App\Models\Project;
use App\Services\Dashboard\TenantWorkCounterAdjustmentService;

/**
 * Incremental tenant_work_counters for projects (atomic deltas).
 */
class ProjectWorkCounterObserver
{
    public function __construct(
        private readonly TenantWorkCounterAdjustmentService $adjustment
    ) {}

    public function created(Project $project): void
    {
        $this->adjustment->applyProjectTransition(null, $project);
    }

    public function updated(Project $project): void
    {
        if ($project->wasChanged('deleted_at')) {
            return;
        }
        if (! $project->wasChanged('status')) {
            return;
        }
        if ($project->deleted_at !== null) {
            return;
        }

        $before = new Project;
        $before->forceFill(array_merge($project->getRawOriginal(), ['id' => $project->id]));
        $this->adjustment->applyProjectTransition($before, $project);
    }

    public function deleting(Project $project): void
    {
        $after = $project->replicate();
        $after->deleted_at = $after->deleted_at ?? now();
        $this->adjustment->applyProjectTransition($project, $after);
    }

    public function restored(Project $project): void
    {
        $before = $project->replicate();
        $before->deleted_at = now();
        $this->adjustment->applyProjectTransition($before, $project);
    }
}
