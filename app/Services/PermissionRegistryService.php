<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\Cache;

/**
 * Single source of truth for permission definitions: config/permissions_modules.php
 * Seeder, artisan permissions:sync, and AuthServiceProvider fallbacks use this.
 */
class PermissionRegistryService
{
    /**
     * @return array<string, array<string, array{0: string, 1: string}>>
     */
    public static function moduleDefinitions(): array
    {
        $modules = config('permissions_modules');

        return is_array($modules) ? $modules : [];
    }

    /**
     * All slugs declared in the registry (for deny-all Gate stubs when DB is empty).
     *
     * @return list<string>
     */
    public static function allRegistrySlugs(): array
    {
        $slugs = [];
        foreach (self::moduleDefinitions() as $module => $actions) {
            foreach (array_keys($actions) as $action) {
                $slugs[] = $module.'.'.$action;
            }
        }

        return $slugs;
    }

    /**
     * Whether the string is a permission slug declared in the registry (e.g. calendar.view).
     * Used in Gate::before so authorization stays correct after RefreshDatabase + seed even if gates were registered earlier.
     */
    public static function isRegistryPermissionSlug(string $slug): bool
    {
        static $index = null;
        if ($index === null) {
            $index = array_fill_keys(self::allRegistrySlugs(), true);
        }

        return isset($index[$slug]);
    }

    /**
     * Upsert Permission rows from the registry. Returns map slug => Permission.
     *
     * @return array<string, Permission>
     */
    public static function syncDefinitionsToPermissions(): array
    {
        return Permission::withoutEvents(function (): array {
            $permissions = [];
            foreach (self::moduleDefinitions() as $module => $actions) {
                foreach ($actions as $action => $names) {
                    $slug = $module.'.'.$action;
                    $permissions[$slug] = Permission::updateOrCreate(
                        ['slug' => $slug],
                        [
                            'name' => $names[0],
                            'name_ar' => $names[1],
                            'module' => $module,
                            'description' => "Permission to {$action} in {$module} module",
                            'description_ar' => "صلاحية {$names[1]} في وحدة {$module}",
                            'is_active' => true,
                        ]
                    );
                }
            }

            return $permissions;
        });
    }

    public static function forgetPermissionCaches(): void
    {
        Cache::forget('app_permission_slugs');
        RbacCacheService::bumpVersion();
    }

    /**
     * Sync superadmin's role_permission pivot to every active row in permissions (registry + legacy/UI-created).
     * Safe to run after registry sync: replaces pivot with full DB set so counts/UI matrix match reality.
     */
    public static function grantSuperAdminAllActivePermissions(): void
    {
        $role = Role::where('slug', 'superadmin')->first();
        if ($role === null) {
            return;
        }

        $ids = Permission::query()
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        if ($ids === []) {
            return;
        }

        $role->assignPermissions($ids);
    }

    /**
     * Ensure registry rows exist, then grant superadmin every active permission in the database.
     *
     * @param  array<string, Permission>|null  $slugToPermission  when set, registry was already synced this request
     */
    public static function grantSuperAdminAllRegistryPermissions(?array $slugToPermission = null): void
    {
        if ($slugToPermission === null) {
            self::syncDefinitionsToPermissions();
        }

        self::grantSuperAdminAllActivePermissions();
    }

    /**
     * Attach one permission to superadmin (UI-created or API); idempotent.
     */
    public static function ensureSuperAdminHasPermission(Permission $permission): void
    {
        $role = Role::where('slug', 'superadmin')->first();
        if ($role === null) {
            return;
        }
        $role->permissions()->syncWithoutDetaching([$permission->id]);
        $role->clearUsersPermissionCache();
        self::forgetPermissionCaches();
    }
}
