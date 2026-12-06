<?php

namespace App\Services;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps the permissions table and superadmin role aligned with config/permissions_modules.php
 * without requiring manual deploy steps. Debounced to avoid work on every request.
 * After upserting registry rows, superadmin receives every active permission in the DB (not only registry IDs).
 */
class RbacRegistryAutoSyncService
{
    private const CACHE_CHECK_KEY = 'rbac_registry_sync_last_check';

    private const CACHE_LOCK_KEY = 'rbac_registry_sync_lock';

    public static function maybeSyncFromRegistry(): void
    {
        if (! (bool) config('rbac.auto_sync_registry', true)) {
            return;
        }

        if (app()->environment('testing')) {
            return;
        }

        if (! Schema::hasTable('permissions')) {
            return;
        }

        $interval = max(60, (int) config('rbac.auto_sync_min_interval_seconds', 300));
        $now = time();
        $last = (int) Cache::get(self::CACHE_CHECK_KEY, 0);
        if (($now - $last) < $interval) {
            return;
        }
        Cache::put(self::CACHE_CHECK_KEY, $now, $interval + 60);

        $registrySlugs = PermissionRegistryService::allRegistrySlugs();
        sort($registrySlugs);
        $registryFp = hash('sha256', implode("\n", $registrySlugs));

        $storedFp = Cache::get('rbac_registry_definition_fp');
        if ($storedFp === $registryFp && self::dbHasAllRegistrySlugs($registrySlugs)) {
            return;
        }

        if (! Cache::add(self::CACHE_LOCK_KEY, 1, 30)) {
            return;
        }

        try {
            $map = PermissionRegistryService::syncDefinitionsToPermissions();
            PermissionRegistryService::grantSuperAdminAllRegistryPermissions($map);
            PermissionRegistryService::forgetPermissionCaches();
            HandleInertiaRequests::forgetAllAuthUserCaches();
            Cache::put('rbac_registry_definition_fp', $registryFp, 86400);
        } finally {
            Cache::forget(self::CACHE_LOCK_KEY);
        }
    }

    /**
     * @param  list<string>  $registrySlugs
     */
    private static function dbHasAllRegistrySlugs(array $registrySlugs): bool
    {
        if ($registrySlugs === []) {
            return true;
        }

        $existing = \App\Models\Permission::query()
            ->where('is_active', true)
            ->whereIn('slug', $registrySlugs)
            ->pluck('slug')
            ->unique()
            ->count();

        return $existing === count($registrySlugs);
    }
}
