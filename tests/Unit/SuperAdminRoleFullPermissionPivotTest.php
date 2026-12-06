<?php

namespace Tests\Unit;

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Superadmin role pivot must mirror every active permission row (not only registry subset).
 */
#[Group('full-admin-control')]
class SuperAdminRoleFullPermissionPivotTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    #[Test]
    public function superadmin_role_pivot_includes_custom_permission_not_in_registry_seed(): void
    {
        $activeCount = Permission::query()->where('is_active', true)->whereNull('deleted_at')->count();

        $custom = Permission::create([
            'name' => 'Custom Test Perm',
            'name_ar' => 'صلاحية تجريبية',
            'slug' => 'custom.test.permission_'.uniqid(),
            'module' => 'custom',
            'description' => 'Test',
            'description_ar' => null,
            'is_active' => true,
        ]);

        $role = Role::where('slug', 'superadmin')->first();
        $this->assertNotNull($role);
        $this->assertTrue(
            $role->permissions()->where('permissions.id', $custom->id)->exists(),
            'Superadmin pivot must include UI/registry-external permissions'
        );

        $expected = $activeCount + 1;
        $this->assertSame(
            $expected,
            $role->permissions()->where('permissions.is_active', true)->whereNull('permissions.deleted_at')->count()
        );
    }

    #[Test]
    public function grant_super_admin_all_active_permissions_reconciles_pivot_after_registry_only_assign_simulation(): void
    {
        $role = Role::where('slug', 'superadmin')->first();
        $this->assertNotNull($role);

        $allIds = Permission::query()->where('is_active', true)->whereNull('deleted_at')->pluck('id')->all();
        $this->assertNotEmpty($allIds);

        // Simulate legacy bug: pivot replaced with a single permission only
        $role->assignPermissions([(int) $allIds[0]]);
        $this->assertSame(1, $role->permissions()->count());

        PermissionRegistryService::grantSuperAdminAllActivePermissions();

        $this->assertSame(
            count($allIds),
            $role->fresh()->permissions()->where('permissions.is_active', true)->whereNull('permissions.deleted_at')->count()
        );
    }
}
