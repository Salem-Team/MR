<?php

namespace Tests\Feature\Api;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Ensures api.crud middleware enforces method-specific permissions before the controller runs.
 */
class ApiCrudPermissionMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    #[Test]
    public function clients_store_returns_403_when_user_has_only_view_permission(): void
    {
        $viewId = Permission::where('slug', 'clients.view')->value('id');
        $this->assertNotNull($viewId);

        $role = Role::create([
            'name' => 'Clients View API',
            'slug' => 'clients-view-api-test',
            'is_system' => false,
            'is_active' => true,
        ]);
        $role->assignPermissions([(int) $viewId]);

        $user = User::factory()->create([
            'email' => 'view-only-api-'.uniqid().'@test.com',
            'role' => 'employee',
            'status' => 'active',
        ]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        $this->actingAs($user, 'sanctum');

        $response = $this->postJson('/api/v1/clients', [
            'name' => 'Should Fail',
            'email' => 'blocked-'.uniqid().'@test.com',
            'status' => 'active',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('clients', ['name' => 'Should Fail']);
    }

    #[Test]
    public function clients_index_ok_when_user_has_view_permission(): void
    {
        $viewId = Permission::where('slug', 'clients.view')->value('id');
        $role = Role::create([
            'name' => 'Clients View Only',
            'slug' => 'clients-view-only-idx',
            'is_system' => false,
            'is_active' => true,
        ]);
        $role->assignPermissions([(int) $viewId]);

        $user = User::factory()->create([
            'email' => 'view-idx-'.uniqid().'@test.com',
            'role' => 'employee',
            'status' => 'active',
        ]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        $this->actingAs($user, 'sanctum');
        $this->getJson('/api/v1/clients')->assertOk();
    }
}
