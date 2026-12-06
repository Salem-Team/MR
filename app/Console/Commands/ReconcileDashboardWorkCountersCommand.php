<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\TenantWorkCounter;
use App\Models\User;
use App\Services\Dashboard\DashboardUserWorkCounterRebuildService;
use App\Services\Dashboard\TenantWorkCounterRebuildService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ReconcileDashboardWorkCountersCommand extends Command
{
    protected $signature = 'dashboard:reconcile-work-counters {--tenant= : Single tenant id}';

    protected $description = 'Rebuild tenant_work_counters (and optionally per-user shards) from source tables; logs drift if enabled.';

    public function handle(
        TenantWorkCounterRebuildService $tenantRebuild,
        DashboardUserWorkCounterRebuildService $userRebuild
    ): int {
        $tenantFilter = $this->option('tenant');

        $query = Tenant::query()->orderBy('id');
        if ($tenantFilter !== null && $tenantFilter !== '') {
            $query->where('id', (int) $tenantFilter);
        }

        $query->chunkById(20, function ($tenants) use ($tenantRebuild, $userRebuild) {
            foreach ($tenants as $tenant) {
                $tid = (int) $tenant->id;
                $before = TenantWorkCounter::query()->where('tenant_id', $tid)->first();
                $tenantRebuild->rebuildTenant($tid);
                $after = TenantWorkCounter::query()->where('tenant_id', $tid)->first();

                if ($before && $after && config('dashboard.log_work_counter_reconcile', false)) {
                    $diff = [];
                    foreach ([
                        'projects_total', 'tasks_total', 'contracts_total',
                    ] as $k) {
                        if ((int) $before->{$k} !== (int) $after->{$k}) {
                            $diff[$k] = [(int) $before->{$k}, (int) $after->{$k}];
                        }
                    }
                    if ($diff !== []) {
                        Log::channel('single')->info('dashboard work counter reconcile adjusted row', [
                            'tenant_id' => $tid,
                            'diff' => $diff,
                        ]);
                    }
                }

                if (! config('dashboard.reconcile_user_work_counters', false)) {
                    continue;
                }

                User::query()
                    ->where('tenant_id', $tid)
                    ->whereNotIn('role', ['client', 'partner'])
                    ->chunkById(50, function ($users) use ($userRebuild) {
                        foreach ($users as $user) {
                            if ($user->isSuperAdminOrAdmin()) {
                                continue;
                            }
                            $userRebuild->rebuildForUser($user);
                        }
                    });
            }
        });

        $this->info('Dashboard work counters reconciled.');

        return self::SUCCESS;
    }
}
