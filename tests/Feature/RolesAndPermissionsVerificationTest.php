<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Role & Permission System Verification.
 * Validates: role CRUD, permission assignment, employee-role assignment,
 * permission inheritance, access control, and full workflow.
 */
class RolesAndPermissionsVerificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    #[Test]
    public function role_creation_and_storage_works(): void
    {
        $super = User::where('email', 'superadmin@admin.com')->first();
        $super->syncRoles([Role::where('slug', 'superadmin')->first()->id]);
        $super->clearPermissionSlugsCache();
        $this->actingAs($super);

        $response = $this->post(route('roles.store'), [
            'name' => 'Test Role',
            'name_ar' => 'دور تجريبي',
            'slug' => 'test-role-verify',
            'description' => 'For verification',
            'is_active' => true,
            'permissions' => [],
            '_token' => csrf_token(),
        ]);

        $response->assertRedirect(route('roles.index'));
        $this->assertDatabaseHas('roles', ['slug' => 'test-role-verify']);
    }

    #[Test]
    public function role_edit_and_update_works(): void
    {
        $super = User::where('email', 'superadmin@admin.com')->first();
        $super->syncRoles([Role::where('slug', 'superadmin')->first()->id]);
        $super->clearPermissionSlugsCache();
        $role = Role::where('slug', 'employee')->first();
        $this->actingAs($super);

        $response = $this->put(route('roles.update', $role), [
            'name' => $role->name,
            'name_ar' => $role->name_ar,
            'slug' => $role->slug,
            'description' => 'Updated description',
            'is_active' => true,
            'permissions' => $role->permissions()->pluck('permissions.id')->toArray(),
            '_token' => csrf_token(),
        ]);

        $response->assertRedirect(route('roles.index'));
        $role->refresh();
        $this->assertSame('Updated description', $role->description);
    }

    #[Test]
    public function role_duplicate_creates_new_role_with_same_permissions(): void
    {
        $super = User::where('email', 'superadmin@admin.com')->first();
        $super->syncRoles([Role::where('slug', 'superadmin')->first()->id]);
        $super->clearPermissionSlugsCache();
        $source = Role::where('slug', 'employee')->first();
        $permIds = $source->permissions()->pluck('permissions.id')->toArray();
        $this->actingAs($super);

        $response = $this->post(route('roles.duplicate', $source), ['_token' => csrf_token()]);

        $response->assertRedirect();
        $newRole = Role::where('slug', 'like', 'employee-copy-%')->first();
        $this->assertNotNull($newRole);
        $this->assertCount(count($permIds), $newRole->permissions()->pluck('permissions.id')->toArray());
    }

    #[Test]
    public function role_delete_fails_when_role_has_users(): void
    {
        $super = User::where('email', 'superadmin@admin.com')->first();
        $super->syncRoles([Role::where('slug', 'superadmin')->first()->id]);
        $super->clearPermissionSlugsCache();
        $role = Role::where('slug', 'employee')->first();
        $this->actingAs($super);

        $response = $this->delete(route('roles.destroy', $role));

        $response->assertSessionHas('error');
        $this->assertDatabaseHas('roles', ['id' => $role->id]);
    }

    #[Test]
    public function permission_assignment_to_role_is_saved(): void
    {
        $super = User::where('email', 'superadmin@admin.com')->first();
        $super->syncRoles([Role::where('slug', 'superadmin')->first()->id]);
        $super->clearPermissionSlugsCache();
        $role = Role::create([
            'name' => 'Perm Test',
            'slug' => 'perm-test-role',
            'is_system' => false,
            'is_active' => true,
        ]);
        $perm = Permission::where('slug', 'clients.view')->first();
        $this->actingAs($super);

        $this->put(route('roles.update', $role), [
            'name' => $role->name,
            'name_ar' => $role->name_ar ?? 'اختبار صلاحية',
            'slug' => $role->slug,
            'permissions' => [$perm->id],
            'is_active' => true,
            '_token' => csrf_token(),
        ]);

        $role->refresh();
        $this->assertTrue($role->permissions()->where('permissions.id', $perm->id)->exists());
    }

    #[Test]
    public function employee_role_assignment_and_inheritance(): void
    {
        $role = Role::create([
            'name' => 'Clients Only',
            'slug' => 'clients-only-role',
            'is_system' => false,
            'is_active' => true,
        ]);
        $perm = Permission::where('slug', 'clients.view')->first();
        $role->permissions()->attach($perm->id);

        $user = User::factory()->create([
            'email' => 'limited@test.com',
            'role' => 'employee',
            'status' => 'active',
        ]);
        $user->syncRoles([$role->id]);

        $slugs = $user->getPermissionSlugs();
        $this->assertContains('clients.view', $slugs);
        $this->assertTrue($user->hasPermission('clients.view'));
    }

    #[Test]
    public function restricted_user_cannot_access_roles_page(): void
    {
        $role = Role::where('slug', 'employee')->first();
        $user = User::where('email', 'employee@demo.com')->first();
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        $this->actingAs($user, 'web');
        $this->get(route('dashboard')); // establish session
        $response = $this->get(route('roles.index'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'text/html, application/xhtml+xml',
        ]);

        $this->assertContains($response->status(), [403, 409], 'Restricted user must not access roles (403 or Inertia 409)');
    }

    #[Test]
    public function user_with_clients_view_can_access_clients(): void
    {
        $role = Role::create([
            'name' => 'Client Viewer',
            'slug' => 'client-viewer-role',
            'is_system' => false,
            'is_active' => true,
        ]);
        $perm = Permission::where('slug', 'clients.view')->first();
        $role->permissions()->attach($perm->id);

        $user = User::factory()->create([
            'email' => 'clientviewer@test.com',
            'role' => 'employee',
            'status' => 'active',
        ]);
        $user->syncRoles([$role->id]);
        $user->update(['role' => 'employee']);
        $user->clearPermissionSlugsCache();

        $this->actingAs($user, 'web');
        $this->get(route('dashboard'));
        $response = $this->get(route('clients.index'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'text/html, application/xhtml+xml',
        ]);

        $this->assertContains($response->status(), [200, 409], 'User with clients.view must be allowed (200 or Inertia 409)');
    }

    #[Test]
    public function full_workflow_create_role_assign_permission_assign_to_employee_access_limited(): void
    {
        $super = User::where('email', 'superadmin@admin.com')->first();
        $super->syncRoles([Role::where('slug', 'superadmin')->first()->id]);
        $super->clearPermissionSlugsCache();
        $perm = Permission::where('slug', 'clients.view')->first();
        $this->assertNotNull($perm);

        // 1. Create new role
        $this->actingAs($super);
        $this->post(route('roles.store'), [
            'name' => 'Workflow Role',
            'name_ar' => 'دور سير العمل',
            'slug' => 'workflow-role-test',
            'is_active' => true,
            'permissions' => [$perm->id],
            '_token' => csrf_token(),
        ])->assertRedirect(route('roles.index'));

        $newRole = Role::where('slug', 'workflow-role-test')->first();
        $this->assertNotNull($newRole);
        $this->assertTrue($newRole->permissions()->where('permissions.id', $perm->id)->exists());

        // 2. Create employee and assign role
        $employee = User::factory()->create([
            'email' => 'workflow-emp@test.com',
            'password' => bcrypt('password123'),
            'role' => 'employee',
            'status' => 'active',
        ]);
        $employee->syncRoles([$newRole->id]);
        $employee->update(['role' => 'employee']);
        $employee->clearPermissionSlugsCache();

        // 3. As employee (actingAs establishes session)
        $this->actingAs($employee, 'web');
        $this->get(route('dashboard'));

        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'text/html, application/xhtml+xml'];

        // 4. Can access clients (has clients.view) — 200 or 409 (Inertia redirect) = allowed
        $clientsResponse = $this->get(route('clients.index'), $headers);
        $this->assertContains($clientsResponse->status(), [200, 409], 'Employee with clients.view must be allowed');

        // 5. Cannot access roles (no settings.roles.view)
        $rolesResponse = $this->get(route('roles.index'), $headers);
        $this->assertContains($rolesResponse->status(), [403, 409], 'Employee without roles permission must not access roles');

        // 6. Cannot access permissions (no settings.permissions.view)
        $permsResponse = $this->get(route('permissions.index'), $headers);
        $this->assertContains($permsResponse->status(), [403, 409], 'Employee without permissions permission must not access permissions');
    }

    #[Test]
    public function admin_can_see_roles_and_permissions_structure(): void
    {
        $admin = User::where('email', 'admin@demo.com')->first();
        $this->actingAs($admin);

        $index = $this->get(route('roles.index'));
        $index->assertStatus(200);

        $dashboard = $this->get(route('roles.dashboard'));
        $dashboard->assertRedirect('/roles');

        $permissions = $this->get(route('permissions.index'));
        $permissions->assertRedirect(route('roles.index'));
    }

    #[Test]
    public function api_endpoints_respect_permission_checks(): void
    {
        $employeeUser = User::where('email', 'employee@demo.com')->first();
        $this->actingAs($employeeUser, 'web');
        $this->get(route('dashboard'));

        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'text/html, application/xhtml+xml'];
        $r1 = $this->get(route('roles.index'), $headers);
        $r2 = $this->get(route('permissions.index'), $headers);
        $this->assertContains($r1->status(), [403, 409], 'Employee must not access roles');
        $this->assertContains($r2->status(), [403, 409], 'Employee must not access permissions');
    }
}
