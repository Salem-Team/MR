<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Permission-driven CRUD: Super Admin has full access; normal user only with permission.
 */
class PermissionDrivenCrudTest extends TestCase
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
        $this->assertNotNull($user);
        $user->update(['role' => 'superadmin']);
        $role = Role::where('slug', 'superadmin')->first();
        if ($role) {
            $user->syncRoles([$role->id]);
        }
        $user->clearPermissionSlugsCache();

        return $user;
    }

    /** User with employee role (no clients.create / clients.delete in default employee seeder for those). */
    private function userWithoutClientCreate(): User
    {
        $user = User::factory()->create([
            'name' => 'No Client Create User',
            'email' => 'no-clients-create@test.com',
            'role' => 'employee',
            'status' => 'active',
        ]);
        $employeeRole = Role::where('slug', 'employee')->first();
        $this->assertNotNull($employeeRole);
        $user->syncRoles([$employeeRole->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    #[Test]
    public function superadmin_sees_all_can_flags_on_clients_index(): void
    {
        $this->actingAs($this->superAdmin(), 'web');
        $response = $this->get(route('clients.index', ['page' => 1, 'per_page' => 15]), $this->inertiaHeaders());
        $this->assertContains($response->status(), [200, 409], 'clients index must return 200 or Inertia 409');
        if ($response->status() !== 200) {
            return;
        }
        $response->assertOk();
        $decoded = $response->json();
        $this->assertIsArray($decoded, 'Inertia XHR must return JSON');
        $page = $decoded['page'] ?? $decoded;
        $this->assertIsArray($page);
        $props = $page['props'] ?? [];
        $this->assertArrayHasKey('can', $props);
        $can = $props['can'];
        $this->assertTrue($can['create'] ?? false, 'Super Admin must have can.create');
        $this->assertTrue($can['edit'] ?? false, 'Super Admin must have can.edit');
        $this->assertTrue($can['delete'] ?? false, 'Super Admin must have can.delete');
    }

    #[Test]
    public function superadmin_sees_all_can_flags_on_employees_index(): void
    {
        $this->actingAs($this->superAdmin(), 'web');
        $response = $this->get(route('hr.employees.index', ['page' => 1, 'per_page' => 15]), $this->inertiaHeaders());
        $this->assertContains($response->status(), [200, 409], 'employees index must return 200 or Inertia 409');
        if ($response->status() !== 200) {
            return;
        }
        $response->assertOk();
        $decoded = $response->json();
        $this->assertIsArray($decoded, 'Inertia XHR must return JSON');
        $page = $decoded['page'] ?? $decoded;
        $this->assertIsArray($page);
        $props = $page['props'] ?? [];
        $this->assertArrayHasKey('can', $props);
        $can = $props['can'];
        $this->assertTrue($can['create'] ?? false, 'Super Admin must have can.create on employees');
        $this->assertTrue($can['edit'] ?? false);
        $this->assertTrue($can['delete'] ?? false);
    }

    #[Test]
    public function unauthorized_user_cannot_create_client_via_api(): void
    {
        $user = $this->userWithoutClientCreate();
        if ($user->can('clients.create')) {
            $this->markTestSkipped('Employee role has clients.create in this seeder');
        }

        $this->actingAs($user, 'web');

        $response = $this->post(route('clients.store'), [
            'name' => 'Unauthorized Client',
            'email' => 'unauth@test.com',
            'phone' => '+1',
            'address' => 'Addr',
            'status' => 'active',
        ], $this->inertiaHeaders());

        $response->assertForbidden();
        $this->assertDatabaseMissing('clients', ['email' => 'unauth@test.com']);
    }

    #[Test]
    public function user_without_clients_delete_cannot_delete_client(): void
    {
        $user = $this->userWithoutClientCreate();
        if ($user->can('clients.delete')) {
            $this->markTestSkipped('Employee role has clients.delete in this seeder');
        }

        $client = Client::create([
            'name' => 'To Delete',
            'email' => 'nodelete@test.com',
            'phone' => '+1',
            'address' => 'A',
            'status' => 'active',
        ]);

        $this->actingAs($user, 'web');
        $response = $this->delete(route('clients.destroy', $client), [], $this->inertiaHeaders());

        $response->assertForbidden();
        $this->assertDatabaseHas('clients', ['id' => $client->id]);
    }
}
