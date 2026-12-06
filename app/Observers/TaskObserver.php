<?php

namespace App\Observers;

use App\Models\ClientActivity;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Services\Dashboard\DashboardDailyMetricsService;
use App\Services\Dashboard\TenantWorkCounterAdjustmentService;

class TaskObserver
{
    public function __construct(
        private readonly TenantWorkCounterAdjustmentService $workCounterAdjustment,
        private readonly DashboardDailyMetricsService $dailyMetrics,
    ) {}

    public function created(Task $task): void
    {
        TaskActivity::log(
            $task->id,
            auth()->id() ?? $task->created_by,
            'created',
            null, null, null,
            'تم إنشاء المهمة'
        );

        $this->logClientActivity(
            $task,
            'task_created',
            'تم إنشاء مهمة: '.$task->name
        );

        $this->workCounterAdjustment->applyTaskTransition(null, $task);
        $this->dailyMetrics->recordTaskStatusChange($task, null);
    }

    public function updated(Task $task): void
    {
        if ($task->wasRecentlyCreated || ! $task->isDirty()) {
            return;
        }

        $changes = $task->getChanges();
        $original = $task->getOriginal();

        foreach ($changes as $field => $newValue) {
            if (in_array($field, ['updated_at', 'created_at', 'progress'])) {
                continue;
            }

            $oldValue = $original[$field] ?? null;

            if ($field === 'status') {
                TaskActivity::log(
                    $task->id,
                    auth()->id() ?? $task->created_by,
                    'status_changed',
                    $field, $oldValue, $newValue,
                    null
                );
            } else {
                TaskActivity::log(
                    $task->id,
                    auth()->id() ?? $task->created_by,
                    'updated',
                    $field, $oldValue, $newValue,
                    null
                );
            }
        }

        $changes = $task->getChanges();
        $ignoredFields = ['updated_at', 'created_at', 'progress'];
        $effectiveChanges = array_diff(array_keys($changes), $ignoredFields);

        if (empty($effectiveChanges)) {
            return;
        }

        $newClientId = $task->project?->client_id;
        $originalProjectId = $task->getOriginal('project_id');
        $originalClientId = null;

        if ($originalProjectId && $originalProjectId !== $task->project_id) {
            $originalClientId = Project::whereKey($originalProjectId)->value('client_id');
        }

        if ($originalClientId && $originalClientId !== $newClientId) {
            $this->logClientActivity(
                $task,
                'task_moved',
                'تم نقل المهمة: '.$task->name,
                $originalClientId
            );
        }

        $action = $task->wasChanged('status') ? 'task_status_changed' : 'task_updated';
        $description = $task->wasChanged('status')
            ? 'تم تغيير حالة المهمة: '.$task->name.' إلى '.$task->status_label
            : 'تم تحديث المهمة: '.$task->name;

        $this->logClientActivity(
            $task,
            $action,
            $description,
            $newClientId
        );

        if ($task->wasChanged('deleted_at')) {
            return;
        }
        if ($task->wasChanged('status') && $task->deleted_at === null) {
            $before = new Task;
            $before->forceFill(array_merge($task->getRawOriginal(), ['id' => $task->id]));
            $this->workCounterAdjustment->applyTaskTransition($before, $task);
            $this->dailyMetrics->recordTaskStatusChange($task, $task->getOriginal('status'));
        }
    }

    public function deleting(Task $task): void
    {
        $after = $task->replicate();
        $after->deleted_at = $after->deleted_at ?? now();
        $this->workCounterAdjustment->applyTaskTransition($task, $after);
        if ($task->status === 'completed') {
            $this->dailyMetrics->recordCompletedTaskHidden($task);
        }
    }

    public function deleted(Task $task): void
    {
        TaskActivity::log(
            $task->id,
            auth()->id() ?? $task->created_by,
            'deleted',
            null, null, null,
            'تم حذف المهمة'
        );

        $clientId = $task->project?->client_id ?? Project::whereKey($task->project_id)->value('client_id');

        $this->logClientActivity(
            $task,
            'task_deleted',
            'تم حذف مهمة: '.$task->name,
            $clientId
        );
    }

    public function restored(Task $task): void
    {
        TaskActivity::log(
            $task->id,
            auth()->id() ?? $task->created_by,
            'restored',
            null, null, null,
            'تم استعادة المهمة'
        );

        $this->logClientActivity(
            $task,
            'task_restored',
            'تم استعادة مهمة: '.$task->name
        );

        $before = $task->replicate();
        $before->deleted_at = now();
        $this->workCounterAdjustment->applyTaskTransition($before, $task);
        if ($task->status === 'completed') {
            $this->dailyMetrics->recordCompletedTaskRestored($task);
        }
    }

    private function logClientActivity(Task $task, string $action, string $description, ?int $clientId = null): void
    {
        $clientId = $clientId ?? $task->project?->client_id;

        if (! $clientId) {
            return;
        }

        ClientActivity::log(
            $clientId,
            auth()->id() ?? $task->created_by,
            $action,
            $description,
            'Task',
            $task->id,
            null,
            $task->name
        );
    }
}
