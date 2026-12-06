<?php

namespace App\Services\Dashboard;

use App\Models\DashboardUserWorkCounter;
use App\Models\User;
use App\Support\DashboardWorkScopeQueries;
use Illuminate\Support\Facades\Schema;

/**
 * Rebuilds per-user scoped aggregates (permission-aware) for dashboard_user_work_counters.
 */
final class DashboardUserWorkCounterRebuildService
{
    public function rebuildForUser(User $user): void
    {
        if (! Schema::hasTable('dashboard_user_work_counters')) {
            return;
        }
        $tenantId = (int) ($user->tenant_id ?? 0);
        if ($tenantId <= 0) {
            return;
        }

        $canViewProjects = $user->hasPermission('work.projects.view');
        $canViewTasks = $user->hasPermission('work.tasks.view');
        $canViewContracts = $user->hasPermission('work.contracts.view');

        $pq = DashboardWorkScopeQueries::projectsQuery($user, null, $canViewProjects);
        $tq = DashboardWorkScopeQueries::tasksQuery($user, null, $canViewTasks);
        $cq = DashboardWorkScopeQueries::contractsQuery($user, null, $canViewContracts);

        $projectAgg = (clone $pq)
            ->selectRaw('status, COUNT(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status');

        $taskAgg = (clone $tq)
            ->selectRaw('status, COUNT(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status');

        $contractAgg = (clone $cq)
            ->selectRaw('status, COUNT(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status');

        $activeValue = (float) (clone $cq)->where('status', 'active')->sum('value');

        $row = DashboardUserWorkCounter::firstOrCreate(
            ['user_id' => $user->id, 'tenant_id' => $tenantId],
            [
                'projects_total' => 0,
                'projects_planning' => 0,
                'projects_in_progress' => 0,
                'projects_on_hold' => 0,
                'projects_completed' => 0,
                'projects_cancelled' => 0,
                'tasks_total' => 0,
                'tasks_todo' => 0,
                'tasks_in_progress' => 0,
                'tasks_review' => 0,
                'tasks_completed' => 0,
                'tasks_cancelled' => 0,
                'contracts_total' => 0,
                'contracts_draft' => 0,
                'contracts_active' => 0,
                'contracts_completed' => 0,
                'contracts_cancelled' => 0,
                'contracts_expired' => 0,
                'contracts_active_value_sum' => 0,
                'reconcile_version' => 0,
            ]
        );

        $row->fill([
            'projects_total' => (int) $projectAgg->sum(),
            'projects_planning' => (int) ($projectAgg['planning'] ?? 0),
            'projects_in_progress' => (int) ($projectAgg['in_progress'] ?? 0),
            'projects_on_hold' => (int) ($projectAgg['on_hold'] ?? 0),
            'projects_completed' => (int) ($projectAgg['completed'] ?? 0),
            'projects_cancelled' => (int) ($projectAgg['cancelled'] ?? 0),
            'tasks_total' => (int) $taskAgg->sum(),
            'tasks_todo' => (int) ($taskAgg['todo'] ?? 0),
            'tasks_in_progress' => (int) ($taskAgg['in_progress'] ?? 0),
            'tasks_review' => (int) ($taskAgg['review'] ?? 0),
            'tasks_completed' => (int) ($taskAgg['completed'] ?? 0),
            'tasks_cancelled' => (int) ($taskAgg['cancelled'] ?? 0),
            'contracts_total' => (int) $contractAgg->sum(),
            'contracts_draft' => (int) ($contractAgg['draft'] ?? 0),
            'contracts_active' => (int) ($contractAgg['active'] ?? 0),
            'contracts_completed' => (int) ($contractAgg['completed'] ?? 0),
            'contracts_cancelled' => (int) ($contractAgg['cancelled'] ?? 0),
            'contracts_expired' => (int) ($contractAgg['expired'] ?? 0),
            'contracts_active_value_sum' => $activeValue,
        ]);
        $row->reconcile_version = (int) $row->reconcile_version + 1;
        $row->reconciled_at = now();
        $row->save();
    }
}
