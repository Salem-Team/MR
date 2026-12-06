<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * RBAC cache versioning: bump version when roles/permissions/overrides change
 * so all user permission caches invalidate without iterating users (scale-friendly).
 */
class RbacCacheService
{
    private const VERSION_KEY = 'rbac_cache_version';

    public static function getVersion(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 0);
    }

    /**
     * Call after any change to roles, permissions, user_role, role_permission, user_permission_overrides.
     * All user_permission_slugs_* caches become invalid (new key includes new version).
     */
    public static function bumpVersion(): void
    {
        Cache::put(self::VERSION_KEY, self::getVersion() + 1, 86400 * 365);
    }

    public static function userPermissionCacheKey(int $userId): string
    {
        return 'user_permission_slugs_'.$userId.'_v'.self::getVersion();
    }
}
