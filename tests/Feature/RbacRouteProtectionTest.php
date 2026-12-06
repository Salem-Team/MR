<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * RBAC route protection: sensitive routes require can: permission and return 401/403 when missing.
 */
class RbacRouteProtectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    #[Test]
    public function unauthenticated_user_cannot_access_protected_routes(): void
    {
        $this->get(route('clients.index'))->assertRedirect(route('login'));
        $this->get(route('roles.index'))->assertRedirect(route('login'));
        $this->get(route('permissions.index'))->assertRedirect(route('login'));
        $this->get(route('finance.index'))->assertRedirect(route('login'));
    }

    #[Test]
    public function user_without_finance_permission_gets_403_on_finance_routes(): void
    {
        $role = Role::create([
            'name' => 'No Finance',
            'slug' => 'no-finance-role',
            'is_system' => false,
            'is_active' => true,
        ]);
        $role->permissions()->attach(Permission::where('slug', 'clients.view')->value('id'));

        $user = User::factory()->create([
            'email' => 'no-finance@test.com',
            'role' => 'employee',
            'status' => 'active',
        ]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        $this->assertFalse($user->hasPermission('finance.dashboard.view'));

        $this->actingAs($user, 'web');
        $response = $this->get(route('finance.index'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
        ]);

        $this->assertContains($response->status(), [403, 409], 'User without finance.dashboard.view must get 403 or Inertia 409');
    }

    #[Test]
    public function user_with_finance_dashboard_view_can_access_finance_index(): void
    {
        $role = Role::where('slug', 'admin')->first();
        $user = User::where('email', 'admin@demo.com')->first();
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        $this->actingAs($user, 'web');
        $response = $this->get(route('finance.index'), [
            'X-Inertia' => 'true',
            'Accept' => 'text/html, application/xhtml+xml',
        ]);

        $this->assertContains($response->status(), [200, 409], 'Admin with finance permission must access finance dashboard');
    }

    #[Test]
    public function permission_matrix_route_requires_settings_permissions_view(): void
    {
        $admin = User::where('email', 'admin@demo.com')->first();
        $this->assertNotNull($admin);
        $adminRole = Role::where('slug', 'admin')->first();
        $this->assertNotNull($adminRole);
        $admin->syncRoles([$adminRole->id]);
        $admin->clearPermissionSlugsCache();

        $this->actingAs($admin, 'web');
        $response = $this->get(route('permissions.matrix'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'text/html, application/xhtml+xml',
        ]);
        $response->assertOk();
    }

    #[Test]
    public function user_has_permission_returns_correctly_from_role(): void
    {
        $role = Role::create([
            'name' => 'Test Role',
            'slug' => 'test-rbac-role',
            'is_system' => false,
            'is_active' => true,
        ]);
        $perm = Permission::where('slug', 'clients.delete')->first();
        $role->permissions()->attach($perm->id);

        $user = User::factory()->create([
            'email' => 'rbac-test@test.com',
            'role' => 'employee',
            'status' => 'active',
        ]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        $this->assertTrue($user->hasPermission('clients.delete'));
        $this->assertFalse($user->hasPermission('settings.roles.delete'));
    }

    #[Test]
    public function permission_matrix_toggle_requires_superadmin_and_updates_role(): void
    {
        $superAdmin = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($superAdmin);
        $superAdmin->syncRoles([Role::where('slug', 'superadmin')->first()->id]);
        $superAdmin->clearPermissionSlugsCache();
        $this->actingAs($superAdmin, 'web');

        $role = Role::where('slug', 'employee')->first();
        $permission = Permission::where('slug', 'clients.view')->first();
        $hadBefore = $role->permissions()->where('permission_id', $permission->id)->exists();

        $response = $this->postJson(route('permissions.matrix.toggle'), [
            'role_id' => $role->id,
            'permission_id' => $permission->id,
            'granted' => ! $hadBefore,
        ], ['X-Inertia' => 'false', 'Accept' => 'application/json']);

        $response->assertOk();
        $response->assertJsonPath('ok', true);
        $this->assertEquals(! $hadBefore, $role->fresh()->permissions()->where('permission_id', $permission->id)->exists());
    }

    #[Test]
    public function admin_cannot_toggle_permission_matrix(): void
    {
        $admin = User::where('email', 'admin@demo.com')->first();
        $this->assertNotNull($admin);
        $admin->syncRoles([Role::where('slug', 'admin')->first()->id]);
        $admin->clearPermissionSlugsCache();
        $this->actingAs($admin, 'web');

        $role = Role::where('slug', 'employee')->first();
        $permission = Permission::where('slug', 'clients.view')->first();

        $this->postJson(route('permissions.matrix.toggle'), [
            'role_id' => $role->id,
            'permission_id' => $permission->id,
            'granted' => true,
        ], ['X-Inertia' => 'false', 'Accept' => 'application/json'])->assertForbidden();
    }

    /** Super Admin bypass: can access any permission-protected route (full CRUD control). */
    #[Test]
    public function super_admin_can_access_any_permission_protected_route(): void
    {
        $superAdmin = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($superAdmin, 'UserSeeder must create superadmin@admin.com');
        $this->assertSame('superadmin', $superAdmin->role);
        $superAdmin->syncRoles([Role::where('slug', 'superadmin')->first()->id]);
        $superAdmin->clearPermissionSlugsCache();

        $this->actingAs($superAdmin, 'web');

        $this->get(route('clients.index'), ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'text/html'])->assertOk();
        $this->get(route('roles.index'), ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'text/html'])->assertOk();
        $this->get(route('permissions.index'), ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'text/html'])->assertOk();
        $this->get(route('permissions.matrix'), ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'text/html'])->assertOk();
        $this->get(route('finance.index'), ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'text/html'])->assertOk();
        $this->get(route('hr.index'), ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'text/html'])->assertOk();
    }
}
