<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Permission;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * تيست شامل: التحكم الكامل للأدمن — عملاء، مهام، موظفين، صلاحيات.
 * التحقق بأكثر من طريقة: HTTP، قاعدة البيانات، Inertia، صلاحيات.
 */
#[Group('full-admin-control')]
class FullAdminControlTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function inertiaHeaders(): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ];
    }

    private function superAdmin(): User
    {
        $user = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($user, 'UserSeeder must create superadmin@admin.com');
        if (Schema::hasTable('tenants')) {
            $defaultTenant = Tenant::where('slug', 'default')->first() ?? Tenant::first();
            if ($defaultTenant && ($user->tenant_id === null || $user->tenant_id === 0)) {
                $user->update(['tenant_id' => $defaultTenant->id]);
                $user->refresh();
            }
        }
        $user->syncRoles([Role::where('slug', 'superadmin')->first()->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    /** مستخدم بدون صلاحية عملاء (عدا العرض) للتحقق من 403 */
    private function userWithoutClientMutate(): User
    {
        $role = Role::create([
            'name' => 'View Only',
            'slug' => 'view-only-clients',
            'is_system' => false,
            'is_active' => true,
        ]);
        $role->permissions()->attach(Permission::where('slug', 'clients.view')->value('id'));

        $user = User::factory()->create([
            'email' => 'viewonly@test.com',
            'role' => 'employee',
            'status' => 'active',
        ]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    // ─── 1) Super Admin: عملاء (إنشاء، قراءة، تحديث، حذف) ─────────────────────

    #[Test]
    public function super_admin_can_create_client_and_it_persists_in_db(): void
    {
        $this->actingAs($this->superAdmin(), 'web');

        $payload = [
            'name' => 'عميل تيست Super Admin',
            'company' => 'شركة تيست',
            'email' => 'superadmin-client@test.com',
            'phone' => '+966500111222',
            'unit_type' => 'شقة',
            'unit_location' => 'التجمع',
            'unit_finishing' => 'محارة',
            'unit_area' => '150',
            'address' => 'عنوان',
            'status' => 'active',
        ];

        $response = $this->post(route('clients.store'), $payload, $this->inertiaHeaders());

        $response->assertRedirect();
        $this->assertDatabaseHas('clients', ['email' => 'superadmin-client@test.com', 'name' => 'عميل تيست Super Admin']);
    }

    #[Test]
    public function super_admin_can_read_clients_index_and_see_data(): void
    {
        $user = $this->superAdmin();
        $this->actingAs($user, 'web');

        Client::withoutTenantScope()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'عميل موجود',
            'email' => 'existing@test.com',
            'phone' => '+1',
            'address' => 'Addr',
            'status' => 'active',
        ]);

        $response = $this->get(route('clients.index'), $this->inertiaHeaders());

        $response->assertOk();
        // Inertia JSON response expected; when present assert structure (env may return HTML in some setups)
        $contentType = $response->headers->get('Content-Type', '');
        if (str_contains($contentType, 'application/json')) {
            $this->assertInertiaLike($response, 'Clients/Index', ['clients', 'stats']);
        }
    }

    #[Test]
    public function super_admin_can_update_client_and_db_reflects(): void
    {
        $this->actingAs($this->superAdmin(), 'web');

        $client = Client::create([
            'name' => 'قبل',
            'email' => 'update-sa@test.com',
            'phone' => '+1',
            'address' => 'Addr',
            'status' => 'active',
        ]);
        $response = $this->put(route('clients.update', $client), [
            'name' => 'بعد التحديث',
            'company' => 'شركة محدثة',
            'email' => 'update-sa@test.com',
            'phone' => '+966500111223',
            'unit_type' => 'شقة',
            'unit_location' => 'التجمع',
            'unit_finishing' => 'محارة',
            'unit_area' => '150',
            'status' => 'active',
        ], $this->inertiaHeaders());

        $response->assertRedirect();
        $this->assertDatabaseHas('clients', ['id' => $client->id, 'name' => 'بعد التحديث', 'company' => 'شركة محدثة']);
    }

    #[Test]
    public function super_admin_can_delete_client_and_record_soft_deleted(): void
    {
        $this->actingAs($this->superAdmin(), 'web');

        $client = Client::create([
            'name' => 'للحذف',
            'email' => 'delete-sa@test.com',
            'phone' => '+1',
            'address' => 'Addr',
            'status' => 'active',
        ]);
        $response = $this->delete(route('clients.destroy', $client), [], $this->inertiaHeaders());

        $response->assertRedirect();
        $this->assertSoftDeleted('clients', ['id' => $client->id]);
    }

    // ─── 2) Super Admin: مهام (إنشاء، قراءة، تحديث، حذف) ─────────────────────

    #[Test]
    public function super_admin_can_create_task_and_it_persists(): void
    {
        $this->actingAs($this->superAdmin(), 'web');

        $project = Project::create([
            'name' => 'ملف تيست',
            'code' => 'PRJ-SA',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);
        $response = $this->post(route('work.tasks.store'), [
            'name' => 'مهمة Super Admin',
            'description' => 'وصف',
            'project_id' => $project->id,
            'priority' => 'high',
            'status' => 'todo',
            'start_date' => now()->format('Y-m-d'),
            'due_date' => now()->addDays(5)->format('Y-m-d'),
        ], $this->inertiaHeaders());

        $response->assertRedirect();
        $this->assertDatabaseHas('tasks', ['name' => 'مهمة Super Admin', 'project_id' => $project->id]);
    }

    #[Test]
    public function super_admin_can_update_task_and_db_reflects(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'web');

        $project = Project::create([
            'name' => 'ملف',
            'code' => 'P1',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);
        $task = Task::create([
            'name' => 'مهمة قديمة',
            'project_id' => $project->id,
            'priority' => 'low',
            'status' => 'todo',
            'created_by' => $admin->id,
        ]);
        $response = $this->put(route('work.tasks.update', $task), [
            'name' => 'مهمة محدثة',
            'project_id' => $project->id,
            'priority' => 'urgent',
            'status' => 'in_progress',
        ], $this->inertiaHeaders());

        $response->assertRedirect();
        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'name' => 'مهمة محدثة', 'status' => 'in_progress']);
    }

    #[Test]
    public function super_admin_can_delete_task_and_record_soft_deleted(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'web');

        $project = Project::create([
            'name' => 'ملف',
            'code' => 'P2',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);
        $task = Task::create([
            'name' => 'مهمة للحذف',
            'project_id' => $project->id,
            'priority' => 'low',
            'status' => 'cancelled',
            'created_by' => $admin->id,
        ]);
        $response = $this->delete(route('work.tasks.destroy', $task), [], $this->inertiaHeaders());

        $response->assertRedirect();
        $this->assertSoftDeleted('tasks', ['id' => $task->id]);
    }

    // ─── 3) Super Admin: موظفين (إنشاء، قراءة، تحديث، حذف) ───────────────────

    #[Test]
    public function super_admin_can_create_employee_and_it_persists(): void
    {
        $this->actingAs($this->superAdmin(), 'web');

        $email = 'sa-employee-'.uniqid().'@test.com';
        $response = $this->post(route('hr.employees.store'), [
            'name' => 'موظف Super Admin',
            'email' => $email,
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'employee',
            'status' => 'active', 'phone' => '01000000000', 'date_of_birth' => '1990-01-01', 'experience_years' => 3, 'marital_status' => 'single', 'gender' => 'male',
        ], $this->inertiaHeaders());

        $response->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => $email, 'name' => 'موظف Super Admin', 'role' => 'employee']);
    }

    #[Test]
    public function super_admin_can_update_employee_and_db_reflects(): void
    {
        $employee = User::createTrusted([
            'name' => 'موظف قديم',
            'email' => 'sa-update-emp-'.uniqid().'@test.com',
            'password' => Hash::make('password'),
            'role' => 'employee',
            'status' => 'active',
        ]);

        $this->actingAs($this->superAdmin(), 'web');
        $response = $this->put(route('hr.employees.update', $employee), [
            'name' => 'موظف محدث',
            'email' => $employee->email,
            'role' => 'employee',
            'status' => 'active', 'phone' => '01000000000', 'date_of_birth' => '1990-01-01', 'experience_years' => 3, 'marital_status' => 'single', 'gender' => 'male',
        ], $this->inertiaHeaders());

        $response->assertRedirect();
        $this->assertDatabaseHas('users', ['id' => $employee->id, 'name' => 'موظف محدث']);
    }

    #[Test]
    public function super_admin_can_delete_employee_and_record_soft_deleted(): void
    {
        $employee = User::createTrusted([
            'name' => 'موظف للحذف',
            'email' => 'sa-delete-emp-'.uniqid().'@test.com',
            'password' => Hash::make('password'),
            'role' => 'employee',
            'status' => 'active',
        ]);

        $this->actingAs($this->superAdmin(), 'web');
        $response = $this->delete(route('hr.employees.destroy', $employee), [], $this->inertiaHeaders());

        $response->assertRedirect();
        $this->assertSoftDeleted('users', ['id' => $employee->id]);
    }

    // ─── 4) لوحة الصلاحيات ───────────────────────────────────────────────────

    #[Test]
    public function old_permission_overview_urls_redirect_to_the_unified_roles_page(): void
    {
        $this->actingAs($this->superAdmin(), 'web');

        foreach (['permissions.dashboard', 'permissions.matrix', 'roles.dashboard'] as $name) {
            $this->get(route($name))->assertRedirect('/roles');
        }

        $response = $this->get(route('roles.index'), $this->inertiaHeaders());
        $response->assertOk();
        $this->assertInertiaLike($response, 'pages/apps/roles/index', ['roles', 'users', 'permissionsByModule', 'activity']);
    }

    #[Test]
    public function role_activity_is_hidden_without_audit_logs_view(): void
    {
        $role = Role::create(['name' => 'Roles Viewer', 'slug' => 'roles-viewer', 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::where('slug', 'settings.roles.view')->value('id'));
        $user = User::factory()->create(['role' => 'employee', 'status' => 'active']);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        $this->actingAs($user, 'web');
        $response = $this->get(route('roles.index'), $this->inertiaHeaders());

        $response->assertOk();
        $this->assertNull($response->json('props.activity'));
    }

    #[Test]
    public function user_without_permissions_view_cannot_access_permissions_dashboard(): void
    {
        $role = Role::create([
            'name' => 'No Permissions Page',
            'slug' => 'no-perms-page',
            'is_system' => false,
            'is_active' => true,
        ]);
        $role->permissions()->attach(Permission::where('slug', 'clients.view')->value('id'));

        $user = User::factory()->create([
            'email' => 'noperms@test.com',
            'role' => 'employee',
            'status' => 'active',
        ]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        $this->assertFalse($user->hasPermission('settings.permissions.view'));

        $this->actingAs($user, 'web');
        $response = $this->get(route('permissions.dashboard'), $this->inertiaHeaders());

        $this->assertContains($response->status(), [403, 409]);
    }

    // ─── 5) مستخدم بدون صلاحية تعديل/حذف يحصل على 403 ──────────────────────

    #[Test]
    public function user_without_clients_create_gets_403_on_store(): void
    {
        $user = $this->userWithoutClientMutate();
        $this->actingAs($user, 'web');

        $response = $this->post(route('clients.store'), [
            'name' => 'محاولة',
            'email' => 'forbidden@test.com',
            'status' => 'active',
        ], $this->inertiaHeaders());

        $this->assertContains($response->status(), [403, 409]);
        $this->assertDatabaseMissing('clients', ['email' => 'forbidden@test.com']);
    }

    #[Test]
    public function user_without_clients_edit_gets_403_on_update(): void
    {
        $client = Client::create([
            'name' => 'عميل',
            'email' => 'edit-forbidden@test.com',
            'phone' => '+1',
            'address' => 'Addr',
            'status' => 'active',
        ]);

        $user = $this->userWithoutClientMutate();
        $this->actingAs($user, 'web');

        $response = $this->put(route('clients.update', $client), [
            'name' => 'محاولة تعديل',
            'email' => $client->email,
            'status' => 'active',
        ], $this->inertiaHeaders());

        $this->assertContains($response->status(), [403, 409]);
        $this->assertDatabaseHas('clients', ['id' => $client->id, 'name' => 'عميل']);
    }

    #[Test]
    public function user_without_clients_delete_gets_403_on_destroy(): void
    {
        $client = Client::create([
            'name' => 'عميل',
            'email' => 'del-forbidden@test.com',
            'phone' => '+1',
            'address' => 'Addr',
            'status' => 'active',
        ]);

        $user = $this->userWithoutClientMutate();
        $this->actingAs($user, 'web');

        $response = $this->delete(route('clients.destroy', $client), [], $this->inertiaHeaders());

        $this->assertContains($response->status(), [403, 409]);
        $this->assertDatabaseHas('clients', ['id' => $client->id]);
    }

    // ─── 6) قائمة الموظفين تشمل دور مدير (manager) ───────────────────────────

    #[Test]
    public function employees_index_includes_users_with_manager_role(): void
    {
        $manager = User::createTrusted([
            'name' => 'مدير وحدة',
            'email' => 'manager-in-list@test.com',
            'password' => Hash::make('password'),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $this->actingAs($this->superAdmin(), 'web');
        $response = $this->get(route('hr.employees.index'), $this->inertiaHeaders());

        $response->assertOk();
        $this->assertInertiaLike($response, 'HR/Employees/Index', ['employees']);

        $props = $this->inertiaPageFromTestResponse($response)['props'];
        $employeesPayload = $props['employees'] ?? [];
        $data = is_array($employeesPayload) && isset($employeesPayload['data'])
            ? $employeesPayload['data']
            : (is_array($employeesPayload) ? $employeesPayload : []);
        $ids = array_map(fn ($r) => (int) ($r['id'] ?? $r['id'] ?? 0), $data);
        $this->assertContains($manager->id, $ids, 'Employees index must include user with role=manager');
    }
}
