<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Dashboard\DashboardHotUsersTracker;
use App\Services\DashboardService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Request;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Rebuilds DB dashboard_snapshots for a tenant (default date range, first N active users).
 */
class WarmTenantDashboardSnapshotsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly int $tenantId
    ) {}

    public function handle(DashboardService $dashboard, DashboardHotUsersTracker $hotUsers): void
    {
        if ($this->tenantId <= 0) {
            return;
        }

        if (! (bool) config('dashboard.snapshot_warm_enabled', true)) {
            return;
        }

        $max = max(1, (int) config('dashboard.snapshot_warm_max_users', 8));
        $hotIds = [];
        if ((bool) config('dashboard.snapshot_warm_prefer_hot_users', true)) {
            $hotIds = $hotUsers->topUserIds($this->tenantId, $max);
        }
        $users = collect();
        if ($hotIds !== []) {
            $users = User::query()
                ->where('tenant_id', $this->tenantId)
                ->whereIn('id', $hotIds)
                ->where('status', 'active')
                ->get()
                ->sortBy(fn ($u) => array_search($u->id, $hotIds, true));
        }
        if ($users->isEmpty()) {
            $users = User::query()
                ->where('tenant_id', $this->tenantId)
                ->where('status', 'active')
                ->orderBy('id')
                ->limit($max)
                ->get();
        }

        $start = now()->subDays(29)->format('Y-m-d');
        $end = now()->format('Y-m-d');

        foreach ($users as $user) {
            try {
                $request = Request::create('/', 'GET', [
                    'start' => $start,
                    'end' => $end,
                ]);
                $dashboard->computeAndStoreDashboardSnapshot($request, $user);
            } catch (\Throwable $e) {
                Log::channel('single')->warning('WarmTenantDashboardSnapshotsJob user failed', [
                    'tenant_id' => $this->tenantId,
                    'user_id' => $user->id,
                    'message' => $e->getMessage(),
                ]);
            }
        }
    }
}
