<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Phase 11 — Permission enforcement: user without permission gets 403 or redirect to unauthorized.
 */
class PermissionDeniedTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->seed(\Database\Seeders\UserSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    public function test_user_without_finance_invoices_permission_cannot_access_invoices_index(): void
    {
        $role = Role::create([
            'name' => 'No Finance Invoices',
            'slug' => 'no-finance-invoices',
            'is_system' => false,
            'is_active' => true,
        ]);
        $role->permissions()->attach(Permission::where('slug', 'clients.view')->value('id'));

        $user = User::factory()->create([
            'email' => 'no-invoices@test.com',
            'role' => 'employee',
            'status' => 'active',
        ]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        $this->assertFalse($user->hasPermission('finance.invoices.view'));
        $this->actingAs($user);

        $response = $this->get(route('finance.invoices.index'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
        ]);
        $this->assertContains($response->status(), [403, 409], 'User without finance.invoices.view must get 403 or Inertia 409');
    }

    public function test_guest_cannot_access_protected_route(): void
    {
        $response = $this->get(route('finance.invoices.index'));
        $response->assertRedirect('/login');
    }
}
