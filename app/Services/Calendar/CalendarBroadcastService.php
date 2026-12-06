<?php

namespace App\Services\Calendar;

use App\Events\CalendarScheduleInvalidated;
use App\Models\EmployeeShift;
use App\Models\Finance\Estimate;
use App\Models\Roadmap;
use App\Models\RoadmapMilestone;
use App\Models\RoadmapTask;

/**
 * Pushes a lightweight "refresh calendar" signal to Echo subscribers for a tenant.
 */
class CalendarBroadcastService
{
    public static function invalidateTenant(?int $tenantId): void
    {
        $driver = (string) config('broadcasting.default', 'null');
        if (in_array($driver, ['null', 'log'], true)) {
            return;
        }

        try {
            broadcast(new CalendarScheduleInvalidated((string) ($tenantId ?? 0)));
        } catch (\Throwable) {
            // Optional when Reverb/Pusher/redis misconfigured
        }
    }

    public static function invalidateFromModel(object $model): void
    {
        if (isset($model->tenant_id) && $model->tenant_id !== null) {
            self::invalidateTenant((int) $model->tenant_id);

            return;
        }

        if ($model instanceof RoadmapMilestone) {
            $model->loadMissing('roadmap.project');
            self::invalidateTenant($model->roadmap?->project?->tenant_id !== null ? (int) $model->roadmap->project->tenant_id : null);

            return;
        }

        if ($model instanceof RoadmapTask) {
            $model->loadMissing('roadmap.project');
            self::invalidateTenant($model->roadmap?->project?->tenant_id !== null ? (int) $model->roadmap->project->tenant_id : null);

            return;
        }

        if ($model instanceof Roadmap) {
            $model->loadMissing('project');
            self::invalidateTenant($model->project?->tenant_id !== null ? (int) $model->project->tenant_id : null);

            return;
        }

        if ($model instanceof EmployeeShift) {
            $model->loadMissing('user');
            self::invalidateTenant($model->user?->tenant_id !== null ? (int) $model->user->tenant_id : null);

            return;
        }

        if ($model instanceof Estimate) {
            $model->loadMissing('creator', 'client');
            $tid = $model->creator?->tenant_id ?? $model->client?->tenant_id;
            self::invalidateTenant($tid !== null ? (int) $tid : null);

            return;
        }
    }
}
