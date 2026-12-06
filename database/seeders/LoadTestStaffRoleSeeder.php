<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Role;
use App\Services\PermissionRegistryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

/**
 * Idempotent: ensures a "staff" role exists with the same permission matrix as non-production
 * {@see RolesAndPermissionsSeeder} staff block — without touching user_role pivots.
 *
 * Safe when the roles table was never fully seeded (e.g. production-only seeder short-circuit).
 * Run automatically from loadtest:provision-users when needed, or: php artisan db:seed --class=LoadTestStaffRoleSeeder
 */
class LoadTestStaffRoleSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = PermissionRegistryService::syncDefinitionsToPermissions();

        $staffRole = Role::updateOrCreate(
            ['slug' => 'staff'],
            [
                'name' => 'Staff',
                'name_ar' => 'موظف',
                'description' => 'Staff member (load-test bootstrap)',
                'description_ar' => 'موظف (تهيئة اختبار حمل)',
                'is_system' => false,
                'is_active' => true,
            ]
        );

        $staffPermissions = array_filter($permissions, function (string $key): bool {
            if (str_starts_with($key, 'landing.')) {
                return false;
            }
            if (str_starts_with($key, 'site.')) {
                return false;
            }
            if (str_starts_with($key, 'audit_logs.')) {
                return false;
            }
            if ($key === 'hr.employees.copy_credentials') {
                return false;
            }
            if (str_ends_with($key, '.export')) {
                if (str_starts_with($key, 'users.')
                    || str_starts_with($key, 'settings.')
                    || str_starts_with($key, 'landing.')) {
                    return false;
                }

                return true;
            }

            return str_contains($key, '.view')
                || str_contains($key, '.edit')
                || str_contains($key, '.create');
        }, ARRAY_FILTER_USE_KEY);

        $staffRole->assignPermissions(array_column($staffPermissions, 'id'));
        Cache::forget('app_permission_slugs');
    }
}
