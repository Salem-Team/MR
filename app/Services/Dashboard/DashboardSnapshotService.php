<?php

namespace App\Services\Dashboard;

use App\Models\DashboardSnapshot;
use App\Support\CacheKeyRegistry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * DB-backed dashboard payload. Schema v2 = full page JSON (stats + modules + live); read path can skip merge.
 */
final class DashboardSnapshotService
{
    public function hashFromCacheKey(string $cacheKey): string
    {
        return hash('sha256', $cacheKey);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findValid(int $tenantId, string $cacheKey, bool $requireFullSchema = false): ?array
    {
        $row = $this->findSnapshotRow($tenantId, $cacheKey, $requireFullSchema);

        return $row !== null ? ($row->payload ?? null) : null;
    }

    /**
     * DB row for snapshot (version + age gates). Used for tiered cache + soft revalidate metadata.
     */
    public function findSnapshotRow(int $tenantId, string $cacheKey, bool $requireFullSchema = false): ?DashboardSnapshot
    {
        if ($tenantId <= 0 || ! $this->enabled()) {
            return null;
        }

        $hash = $this->hashFromCacheKey($cacheKey);
        $row = DashboardSnapshot::query()
            ->where('tenant_id', $tenantId)
            ->where('snapshot_hash', $hash)
            ->first();

        if ($row === null) {
            return null;
        }

        $currentVersion = (int) Cache::get(CacheKeyRegistry::dashboardVersion(), 0);
        if ((int) $row->dashboard_cache_version !== $currentVersion) {
            return null;
        }

        $maxAge = (int) config('dashboard.snapshot_max_age_seconds', 0);
        if ($maxAge > 0 && $row->computed_at instanceof Carbon && $row->computed_at->lt(now()->subSeconds($maxAge))) {
            return null;
        }

        $payload = $row->payload;
        if (! is_array($payload)) {
            return null;
        }

        if ($requireFullSchema && ! self::isFullDashboardPayload($payload)) {
            return null;
        }

        return $row;
    }

    /**
     * Schema v2+ = stats + enabledModules + live keys + metadata (full client response without request-time compute).
     */
    public static function isFullDashboardPayload(?array $payload): bool
    {
        if ($payload === null || $payload === []) {
            return false;
        }

        return (int) ($payload['dashboardSnapshotSchemaVersion'] ?? 0) >= 2
            && array_key_exists('enabledModules', $payload);
    }

    /**
     * @param  array<string, mixed>  $statsPayload  Full v2 payload or legacy stats-only array
     */
    public function store(int $tenantId, string $cacheKey, array $statsPayload): void
    {
        if ($tenantId <= 0 || ! $this->enabled()) {
            return;
        }

        $hash = $this->hashFromCacheKey($cacheKey);
        $version = (int) Cache::get(CacheKeyRegistry::dashboardVersion(), 0);

        DashboardSnapshot::query()->updateOrCreate(
            ['snapshot_hash' => $hash],
            [
                'tenant_id' => $tenantId,
                'payload' => $statsPayload,
                'computed_at' => now(),
                'dashboard_cache_version' => $version,
            ]
        );
    }

    public function deleteForTenant(int $tenantId): void
    {
        if ($tenantId <= 0 || ! Schema::hasTable('dashboard_snapshots')) {
            return;
        }

        DashboardSnapshot::query()->where('tenant_id', $tenantId)->delete();
    }

    private function enabled(): bool
    {
        return (bool) config('dashboard.use_snapshots', true) && Schema::hasTable('dashboard_snapshots');
    }
}
