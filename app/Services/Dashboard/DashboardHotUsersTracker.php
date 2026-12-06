<?php

namespace App\Services\Dashboard;

use App\Models\User;
use Illuminate\Support\Facades\Redis as RedisFacade;

/**
 * Redis ZSET: dashboard access frequency per tenant for snapshot warming (hot users first).
 */
final class DashboardHotUsersTracker
{
    private function key(int $tenantId): string
    {
        return 'dashboard:hot_users:'.$tenantId;
    }

    public function record(User $user): void
    {
        if (! (bool) config('dashboard.hot_users_tracker_enabled', true)) {
            return;
        }
        $tid = (int) ($user->tenant_id ?? 0);
        if ($tid <= 0) {
            return;
        }
        try {
            RedisFacade::zincrby($this->key($tid), 1.0, (string) $user->id);
        } catch (\Throwable) {
            // Redis down — warming falls back to first-N users
        }
    }

    /**
     * @return list<int>
     */
    public function topUserIds(int $tenantId, int $limit): array
    {
        if ($tenantId <= 0 || $limit <= 0) {
            return [];
        }
        try {
            $ids = RedisFacade::zrevrange($this->key($tenantId), 0, $limit - 1);

            return array_values(array_map('intval', $ids));
        } catch (\Throwable) {
            return [];
        }
    }
}
