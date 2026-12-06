<?php

namespace App\Support;

/**
 * Central registry for cache keys and TTLs.
 * Ensures consistency, avoids typos, and simplifies invalidation for enterprise scale.
 */
final class CacheKeyRegistry
{
    public const TTL_AUTH_USER = 300;

    public const TTL_NOTIFICATIONS = 90;

    public const TTL_DASHBOARD = 300;

    public const TTL_USER_PROFILE = 600;

    public const TTL_PERMISSION_SLUGS = 3600;

    public const TTL_INVOICE_STATS = 120;

    public const TTL_AI_CFO = 300;

    public static function authUser(int $userId): string
    {
        return "auth_user_payload_{$userId}";
    }

    public static function notifications(int $userId): string
    {
        return "notifications_payload_{$userId}";
    }

    /** Cached JSON for GET /notifications?per_page=… (panel poll); invalidated with navbar cache. */
    public static function notificationsPanelJson(int $userId, int $perPage): string
    {
        return "notifications_panel_json_{$userId}_{$perPage}";
    }

    public static function dashboard(string $keySuffix): string
    {
        return "dashboard_stats_{$keySuffix}";
    }

    /**
     * Global dashboard cache version. Bump to signal all clients to refetch.
     * Used for real-time invalidation when tasks, invoices, attendance, etc. change.
     */
    public static function dashboardVersion(): string
    {
        return 'dashboard_cache_version';
    }

    /**
     * Bump dashboard cache version so clients refetch. Optionally broadcast per-tenant over Reverb.
     *
     * @param  int|null  $tenantId  Tenant that triggered the bump (null → key "0")
     */
    public static function bumpDashboardVersion(?int $tenantId = null): void
    {
        try {
            $cache = app('cache');
            $v = (int) $cache->get(self::dashboardVersion(), 0);
            $newV = $v + 1;
            $cache->put(self::dashboardVersion(), $newV, 86400);

            $driver = (string) config('broadcasting.default', 'null');
            if ($driver !== '' && $driver !== 'null') {
                $key = (string) ($tenantId ?? 0);
                broadcast(new \App\Events\DashboardTenantStale($key, $newV));
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }

    public static function permissionSlugs(): string
    {
        return 'app_permission_slugs';
    }

    public static function userPermissionSlugs(int $userId): string
    {
        return "user_permission_slugs_{$userId}";
    }

    public static function invoiceIndexStats(): string
    {
        return 'invoice_index_stats';
    }

    /**
     * Per-tenant cache key prefix (SaaS). Use for keys that must be isolated by tenant.
     */
    public static function tenantPrefix(?int $tenantId = null): string
    {
        $id = $tenantId ?? auth()->user()?->tenant_id ?? 0;

        return "t{$id}_";
    }

    public static function invoiceIndexStatsForTenant(?int $tenantId, int $userId): string
    {
        return self::tenantPrefix($tenantId)."invoices_index_stats_{$userId}";
    }

    public static function rbacVersion(): string
    {
        return 'rbac_version';
    }

    /** Short-TTL cache for GET /dashboard/updates JSON (per user). */
    public static function dashboardUpdatesPayload(int $userId): string
    {
        return "dashboard_updates_payload_{$userId}";
    }

    /** Background-refreshed live block (attendance snapshot) keyed per user — see RefreshDashboardLivePayloadJob. */
    public static function dashboardAsyncLive(int $userId): string
    {
        return "dashboard_async_live_{$userId}";
    }

    /**
     * Request attribute key: today's AttendanceLog rows for the current user (single fetch shared by
     * HandleInertiaRequests snapshot and DashboardService live block on the same HTTP request).
     */
    public static function requestScopedAttendanceLogsTodayAttribute(): string
    {
        return 'request.attendance_logs_today';
    }

    /**
     * Invalidate all caches that depend on the given user (e.g. after profile/permission update).
     */
    public static function invalidateUser(int $userId): void
    {
        $cache = app('cache');
        $cache->forget(self::authUser($userId));
        $cache->forget(self::notifications($userId));
        $cache->forget(self::userPermissionSlugs($userId));
    }
}
