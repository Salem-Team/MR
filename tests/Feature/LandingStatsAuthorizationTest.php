<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class LandingStatsAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function actingAsSuperAdmin(): self
    {
        $user = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $role = Role::where('slug', 'superadmin')->firstOrFail();
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $this->actingAs($user, 'web');
    }

    private function actingAsAdmin(): self
    {
        $user = User::where('email', 'admin@demo.com')->firstOrFail();
        $role = Role::where('slug', 'admin')->firstOrFail();
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $this->actingAs($user, 'web');
    }

    public function test_guest_redirected_from_landing_stats(): void
    {
        $response = $this->get('/landing/stats');
        $response->assertRedirect(route('login'));
    }

    public function test_superadmin_can_open_landing_stats_index(): void
    {
        $response = $this->actingAsSuperAdmin()->get('/landing/stats');
        $response->assertOk();
        $this->assertInertiaLike($response, 'LandingStats/Index', ['section', 'stats', 'statsTablesReady']);
    }

    public function test_admin_can_open_landing_stats_index(): void
    {
        $response = $this->actingAsAdmin()->get('/landing/stats');
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page->component('LandingStats/Index'));
    }
}
