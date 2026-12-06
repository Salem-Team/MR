<?php

namespace App\Services\Dashboard;

use App\Jobs\RebuildTenantWorkCountersJob;
use App\Models\DashboardUserWorkCounter;
use App\Models\TenantWorkCounter;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Maps sharded work counter rows to dashboard stat fragments. Returns null → caller uses live scoped SQL.
 */
final class DashboardWorkReadModel
{
    /**
     * @return array{
     *   projectsStats: array,
     *   tasksStats: array,
     *   contractsStats: array
     * }|null
     */
    public function resolve(
        User $user,
        ?int $clientId,
        bool $canViewProjects,
        bool $canViewTasks,
        bool $canViewContracts,
        Carbon $end
    ): ?array {
        if (! config('dashboard.use_work_counters', true)) {
            return null;
        }
        if (! Schema::hasTable('tenant_work_counters')) {
            return null;
        }
        if ($clientId !== null) {
            return null;
        }
        if (! $canViewProjects && ! $canViewTasks && ! $canViewContracts) {
            return null;
        }

        if ($end->copy()->endOfDay()->lt(now()->copy()->startOfDay())) {
            return null;
        }

        $tenantId = (int) ($user->tenant_id ?? 0);
        if ($tenantId <= 0) {
            return null;
        }

        if ($user->isSuperAdminOrAdmin()) {
            $row = TenantWorkCounter::query()->where('tenant_id', $tenantId)->first();
            if ($row === null) {
                RebuildTenantWorkCountersJob::dispatch($tenantId)->afterCommit();

                return null;
            }

            return $this->mapRowToPayload($row);
        }

        if (! config('dashboard.use_user_work_counters', false)) {
            return null;
        }

        $maxAge = (int) config('dashboard.work_counters_user_stale_seconds', 3600);
        $row = DashboardUserWorkCounter::query()
            ->where('user_id', $user->id)
            ->where('tenant_id', $tenantId)
            ->first();

        if ($row === null || $row->reconciled_at === null) {
            return null;
        }
        if ($row->reconciled_at->lt(now()->subSeconds($maxAge))) {
            return null;
        }

        return $this->mapRowToPayload($row);
    }

    /**
     * @param  TenantWorkCounter|DashboardUserWorkCounter  $row
     */
    private function mapRowToPayload(object $row): array
    {
        return [
            'projectsStats' => [
                'total_projects' => (int) $row->projects_total,
                'active_projects' => (int) $row->projects_in_progress,
                'completed_projects' => (int) $row->projects_completed,
                'on_hold_projects' => (int) $row->projects_on_hold,
            ],
            'tasksStats' => [
                'total_tasks' => (int) $row->tasks_total,
                'pending_tasks' => (int) $row->tasks_todo,
                'in_progress_tasks' => (int) $row->tasks_in_progress,
                'completed_tasks' => (int) $row->tasks_completed,
            ],
            'contractsStats' => [
                'total_contracts' => (int) $row->contracts_total,
                'active_contracts' => (int) $row->contracts_active,
                'expired_contracts' => (int) $row->contracts_expired,
                'total_revenue' => (float) $row->contracts_active_value_sum,
            ],
        ];
    }
}
