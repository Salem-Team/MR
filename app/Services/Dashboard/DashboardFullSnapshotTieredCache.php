<?php

namespace App\Services\Dashboard;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Request memo → Redis (short TTL) → DB in {@see DashboardService::getDashboardData}.
 * Does not replace DB truth; accelerates repeat reads and same-request dedup.
 */
final class DashboardFullSnapshotTieredCache
{
    private function requestMemoKey(string $cacheKey): string
    {
        return 'dashboard_full_v2_memo.'.hash('sha256', $cacheKey);
    }

    private function redisKey(string $cacheKey): string
    {
        return 'dsnap_v2:'.hash('sha256', $cacheKey);
    }

    private function storeName(): string
    {
        return (string) config('dashboard.snapshot_tier_redis_store', 'dashboard_snapshot');
    }

    private function enabled(): bool
    {
        return (bool) config('dashboard.snapshot_tier_enabled', true);
    }

    /**
     * @return array{payload: array<string, mixed>, stored_at: int}|null
     */
    public function get(Request $request, string $cacheKey): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        $memoKey = $this->requestMemoKey($cacheKey);
        if ($request->attributes->has($memoKey)) {
            $hit = $request->attributes->get($memoKey);
            if (is_array($hit) && isset($hit['payload']) && is_array($hit['payload'])) {
                return $hit;
            }
        }

        try {
            $store = Cache::store($this->storeName());
            $raw = $store->get($this->redisKey($cacheKey));
            if (! is_array($raw) || ! isset($raw['payload']) || ! is_array($raw['payload'])) {
                return null;
            }
            if (! DashboardSnapshotService::isFullDashboardPayload($raw['payload'])) {
                return null;
            }
            $storedAt = (int) ($raw['stored_at'] ?? time());
            $wrapped = ['payload' => $raw['payload'], 'stored_at' => $storedAt];
            $request->attributes->set($memoKey, $wrapped);

            return $wrapped;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $fullPayload
     */
    public function put(?Request $request, string $cacheKey, array $fullPayload, ?int $storedAt = null): void
    {
        if (! $this->enabled()) {
            return;
        }
        if (! DashboardSnapshotService::isFullDashboardPayload($fullPayload)) {
            return;
        }

        $ts = $storedAt ?? time();
        if ($request !== null) {
            $memoKey = $this->requestMemoKey($cacheKey);
            $request->attributes->set($memoKey, ['payload' => $fullPayload, 'stored_at' => $ts]);
        }

        $ttl = max(5, (int) config('dashboard.snapshot_tier_redis_ttl_seconds', 45));
        try {
            $store = Cache::store($this->storeName());
            $store->put($this->redisKey($cacheKey), [
                'payload' => $fullPayload,
                'stored_at' => $ts,
            ], $ttl);
        } catch (\Throwable) {
            // ignore
        }
    }
}
