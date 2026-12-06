<?php

namespace App\Services\Dashboard;

use App\Models\DashboardSummaryCache;
use Illuminate\Support\Facades\Schema;

/**
 * DB-backed cache for precomputed invoice/payment dashboard packs (not counters/metrics tables).
 */
final class DashboardSummaryCacheService
{
    public function flushTenant(int $tenantId): void
    {
        if (! Schema::hasTable('dashboard_summary_cache')) {
            return;
        }
        DashboardSummaryCache::query()->where('tenant_id', $tenantId)->delete();
    }

    /**
     * @template T
     *
     * @param  callable(): array  $compute
     */
    public function remember(string $cacheKey, int $tenantId, callable $compute, ?int $ttlSeconds = null): array
    {
        if (! config('dashboard.use_summary_cache', true) || ! Schema::hasTable('dashboard_summary_cache')) {
            return $compute();
        }

        $ttl = $ttlSeconds ?? (int) config('dashboard.summary_cache_ttl', 60);
        $expiresAt = now()->addSeconds(max(5, $ttl));

        $row = DashboardSummaryCache::query()->where('cache_key', $cacheKey)->first();
        if ($row !== null && $row->expires_at !== null && $row->expires_at->isFuture()) {
            return $row->payload ?? [];
        }

        $payload = $compute();

        // Use Eloquent so `payload` is cast to JSON; Query Builder updateOrInsert passes arrays raw and breaks sqlite/mysql bindings.
        DashboardSummaryCache::query()->updateOrCreate(
            ['cache_key' => $cacheKey],
            [
                'tenant_id' => $tenantId,
                'payload' => $payload,
                'expires_at' => $expiresAt,
            ]
        );

        return $payload;
    }

    /**
     * @param  'invoice'|'payment'  $segment
     */
    public static function cacheKeyForFinancePack(
        string $segment,
        int $tenantId,
        ?int $clientId,
        string $endYmd,
        string $compEndYmd
    ): string {
        return sprintf(
            'dsp:%s:%d:c%s:e%s:ce%s',
            $segment,
            $tenantId,
            (string) ($clientId ?? 0),
            $endYmd,
            $compEndYmd
        );
    }
}
