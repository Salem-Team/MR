<?php

namespace Tests\Unit;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * تحقق من منطق صلاحيات المستخدم: Super Admin يتخطى كل الصلاحيات، غيره حسب الدور.
 */
#[Group('full-admin-control')]
class UserPermissionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    #[Test]
    public function super_admin_is_super_admin_returns_true(): void
    {
        $user = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($user);
        $this->assertSame('superadmin', $user->role);
        $this->assertTrue($user->isSuperAdmin());
    }

    #[Test]
    public function super_admin_underscore_role_column_is_super_admin(): void
    {
        $user = User::factory()->create([
            'email' => 'super_underscore@test.com',
            'role' => 'super_admin',
            'status' => 'active',
        ]);
        $this->assertTrue($user->isSuperAdmin());
        $this->assertTrue($user->can('hr.employees.view'));
    }

    #[Test]
    public function normalized_role_indicates_super_admin_helper(): void
    {
        $this->assertTrue(User::normalizedRoleIndicatesSuperAdmin('superadmin'));
        $this->assertTrue(User::normalizedRoleIndicatesSuperAdmin('SUPER_ADMIN'));
        $this->assertTrue(User::normalizedRoleIndicatesSuperAdmin('super-admin'));
        $this->assertFalse(User::normalizedRoleIndicatesSuperAdmin('admin'));
        $this->assertFalse(User::normalizedRoleIndicatesSuperAdmin(''));
    }

    #[Test]
    public function super_admin_has_permission_returns_true_for_any_slug(): void
    {
        $user = User::where('email', 'superadmin@admin.com')->first();
        $user->syncRoles([Role::where('slug', 'superadmin')->first()->id]);
        $user->clearPermissionSlugsCache();

        $this->assertTrue($user->hasPermission('clients.create'));
        $this->assertTrue($user->hasPermission('clients.delete'));
        $this->assertTrue($user->hasPermission('work.tasks.delete'));
        $this->assertTrue($user->hasPermission('hr.employees.delete'));
        $this->assertTrue($user->hasPermission('settings.permissions.manage'));
        $this->assertTrue($user->hasPermission('any.fake.permission'));
    }

    #[Test]
    public function non_super_admin_has_permission_respects_role_permissions(): void
    {
        $permission = Permission::query()->where('slug', 'clients.view')->first();
        $this->assertNotNull($permission, 'Registry seed must define clients.view');

        $role = Role::query()->create([
            'name' => 'Limited',
            'slug' => 'limited-role',
            'is_system' => false,
            'is_active' => true,
        ]);
        $role->assignPermissions([(int) $permission->id]);

        $user = User::factory()->create([
            'email' => 'limited@test.com',
            'role' => 'employee',
            'status' => 'active',
        ]);
        $user->syncRoles([(int) $role->id]);
        $user->clearPermissionSlugsCache();

        $this->assertTrue(
            $role->permissions()->where('permissions.slug', 'clients.view')->exists(),
            'Role should have clients.view on role_permission'
        );
        $this->assertTrue(
            $user->roles()->where('roles.id', $role->id)->exists(),
            'User should be linked on user_role'
        );
        $this->assertTrue($user->hasPermission('clients.view'));
        $this->assertFalse($user->hasPermission('clients.create'));
        $this->assertFalse($user->hasPermission('clients.delete'));
    }

    #[Test]
    public function get_permission_slugs_for_super_admin_returns_all_active_permissions(): void
    {
        $user = User::where('email', 'superadmin@admin.com')->first();
        $user->syncRoles([Role::where('slug', 'superadmin')->first()->id]);
        $user->clearPermissionSlugsCache();

        $slugs = $user->getPermissionSlugs();

        $this->assertIsArray($slugs);
        $this->assertContains('clients.view', $slugs);
        $this->assertContains('clients.create', $slugs);
        $this->assertContains('work.tasks.delete', $slugs);
        $this->assertContains('settings.permissions.view', $slugs);
    }

    #[Test]
    public function admin_role_is_included_in_is_admin(): void
    {
        $admin = User::where('email', 'admin@demo.com')->first();
        $this->assertTrue($admin->isAdmin());
    }

    #[Test]
    public function is_admin_true_when_staff_assigned_via_user_role_pivot_only(): void
    {
        $staffRole = Role::where('slug', 'staff')->first();
        $this->assertNotNull($staffRole);
        $user = User::factory()->create([
            'email' => 'pivot-staff-admin@test.com',
            'role' => 'employee',
            'status' => 'active',
        ]);
        $user->syncRoles([$staffRole->id]);
        $user->clearPermissionSlugsCache();

        $this->assertTrue($user->isAdmin());
    }

    #[Test]
    public function manager_role_is_included_in_is_admin(): void
    {
        $manager = User::factory()->create([
            'email' => 'manager@test.com',
            'role' => 'manager',
            'status' => 'active',
        ]);
        $this->assertTrue($manager->isAdmin());
    }

    #[Test]
    public function is_super_admin_or_admin_true_when_admin_assigned_via_user_role_pivot(): void
    {
        $adminRole = Role::where('slug', 'admin')->first();
        $this->assertNotNull($adminRole);
        $user = User::factory()->create([
            'email' => 'pivot-admin@test.com',
            'role' => 'employee',
            'status' => 'active',
        ]);
        $user->syncRoles([$adminRole->id]);
        $user->clearPermissionSlugsCache();

        $this->assertTrue($user->isSuperAdminOrAdmin());
    }

    #[Test]
    public function is_super_admin_or_admin_false_for_employee_without_admin_or_superadmin(): void
    {
        $employeeRole = Role::where('slug', 'employee')->first();
        $this->assertNotNull($employeeRole);
        $user = User::factory()->create([
            'email' => 'plain-employee@test.com',
            'role' => 'employee',
            'status' => 'active',
        ]);
        $user->syncRoles([$employeeRole->id]);
        $user->clearPermissionSlugsCache();

        $this->assertFalse($user->isSuperAdminOrAdmin());
    }

    #[Test]
    public function has_restricted_work_data_scope_false_for_superadmin_even_if_role_column_employee(): void
    {
        $user = User::factory()->create([
            'email' => 'scoped-super@test.com',
            'role' => 'employee',
            'status' => 'active',
        ]);
        $user->syncRoles([Role::where('slug', 'superadmin')->first()->id]);
        $user->clearPermissionSlugsCache();

        $this->assertFalse($user->hasRestrictedWorkDataScope());
    }

    #[Test]
    public function has_restricted_ticket_list_scope_true_for_partner_role(): void
    {
        $user = User::factory()->create([
            'email' => 'partner-ticket@test.com',
            'role' => 'partner',
            'status' => 'active',
        ]);
        $user->syncRoles([Role::where('slug', 'partner')->first()->id]);
        $user->clearPermissionSlugsCache();

        $this->assertTrue($user->hasRestrictedTicketListScope());
    }
}
