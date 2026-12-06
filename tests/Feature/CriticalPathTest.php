<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Phase 11 — Critical path: login → dashboard → one protected module.
 * Simulates real user flow for regression safety.
 */
class CriticalPathTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    public function test_login_then_dashboard_returns_200(): void
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $this->assertNotNull($user);

        $this->actingAs($user);
        $response = $this->get(route('dashboard'));
        $response->assertOk();
        $this->assertInertiaLike($response, 'pages/dashboards/crm');
    }

    public function test_authenticated_user_can_access_dashboard(): void
    {
        $user = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($user);

        $this->actingAs($user);
        $response = $this->get('/dashboard');
        $response->assertOk();
    }

    public function test_guest_redirected_to_login_from_dashboard(): void
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect('/login');
    }
}
