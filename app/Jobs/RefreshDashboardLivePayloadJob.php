<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\DashboardService;
use App\Support\CacheKeyRegistry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

/**
 * Recomputes attendance/live dashboard block off the HTTP request path.
 */
class RefreshDashboardLivePayloadJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** Dedupe rapid dashboard hits (same user). */
    public int $uniqueFor = 45;

    public function __construct(
        public readonly int $userId
    ) {}

    public function uniqueId(): string
    {
        return 'dashboard-async-live:'.$this->userId;
    }

    public function handle(DashboardService $dashboard): void
    {
        $user = User::query()->find($this->userId);
        if ($user === null) {
            return;
        }

        $live = $dashboard->buildLiveDashboardBlock($user);
        $ttl = max(10, (int) config('dashboard.async_live_ttl_seconds', 45));
        $key = CacheKeyRegistry::dashboardAsyncLive($user->id);

        try {
            Cache::put($key, $live, $ttl);
        } catch (\Throwable) {
            // ignore
        }

        $pollTtl = (int) config('performance.dashboard_updates_cache_ttl', 0);
        if ($pollTtl > 0) {
            try {
                Cache::put(CacheKeyRegistry::dashboardUpdatesPayload($user->id), $live, max(1, $pollTtl));
            } catch (\Throwable) {
                // ignore
            }
        }
    }
}
