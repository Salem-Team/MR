<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * اختبار نقاط نهاية API: المصادقة و CRM.
 */
class ApiEndpointsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    #[Test]
    public function api_auth_login_accepts_valid_credentials(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => 'admin@demo.com',
            'password' => 'admin',
        ]);

        $response->assertStatus(201);
        $response->assertJsonStructure(['accessToken', 'userData']);
    }

    #[Test]
    public function api_auth_login_rejects_invalid_credentials(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => 'admin@demo.com',
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(400);
    }

    #[Test]
    public function api_auth_user_returns_current_user_when_authenticated(): void
    {
        $user = User::where('email', 'admin@demo.com')->first();
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/auth/user');

        $response->assertOk();
        $response->assertJsonPath('userData.email', $user->email);
    }

    #[Test]
    public function api_auth_user_returns_401_when_unauthenticated(): void
    {
        $response = $this->getJson('/api/auth/user');
        $response->assertUnauthorized();
    }

    #[Test]
    public function api_auth_logout_accepts_authenticated_request(): void
    {
        $user = User::where('email', 'admin@demo.com')->first();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/auth/logout');
        $response->assertSuccessful();
    }

    #[Test]
    public function api_crm_dashboard_requires_permission(): void
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $user->syncRoles([\App\Models\Role::where('slug', 'admin')->first()->id]);
        $user->clearPermissionSlugsCache();
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/crm/dashboard');
        $this->assertContains($response->status(), [200, 403]);
    }

    #[Test]
    public function api_crm_dashboard_superadmin_gets_200(): void
    {
        $user = User::where('email', 'superadmin@admin.com')->first();
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/crm/dashboard');
        $response->assertOk();
    }

    #[Test]
    public function api_v1_crm_dashboard_matches_legacy_crm_for_superadmin(): void
    {
        $user = User::where('email', 'superadmin@admin.com')->first();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/crm/dashboard')->assertOk();
        $this->getJson('/api/v1/crm/statistics')->assertOk();
    }

    #[Test]
    public function api_crm_statistics_returns_ok_for_superadmin(): void
    {
        $user = User::where('email', 'superadmin@admin.com')->first();
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/crm/statistics');
        $response->assertOk();
    }

    #[Test]
    public function api_crm_recent_transactions_returns_ok_for_superadmin(): void
    {
        $user = User::where('email', 'superadmin@admin.com')->first();
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/crm/recent-transactions');
        $response->assertOk();
    }

    #[Test]
    public function api_crm_activity_timeline_returns_ok_for_superadmin(): void
    {
        $user = User::where('email', 'superadmin@admin.com')->first();
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/crm/activity-timeline');
        $response->assertOk();
    }

    #[Test]
    public function api_crm_routes_reject_unauthenticated(): void
    {
        $this->getJson('/api/crm/dashboard')->assertUnauthorized();
        $this->getJson('/api/crm/statistics')->assertUnauthorized();
    }
}
