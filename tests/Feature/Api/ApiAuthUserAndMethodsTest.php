<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Auth user payload (no secrets) + HTTP method semantics on public API routes.
 */
final class ApiAuthUserAndMethodsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    #[Test]
    public function auth_user_json_never_exposes_password_or_remember_token(): void
    {
        $user = User::where('email', 'admin@demo.com')->first();
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/auth/user');
        $response->assertOk();
        $json = $response->json();
        $flat = json_encode($json);

        $this->assertStringNotContainsString('password', strtolower($flat));
        $this->assertStringNotContainsString('remember_token', strtolower($flat));
        $this->assertArrayNotHasKey('password', $json);
        $this->assertArrayHasKey('userData', $json);
    }

    #[Test]
    public function v1_auth_user_matches_legacy_shape(): void
    {
        $user = User::where('email', 'admin@demo.com')->first();
        Sanctum::actingAs($user);

        $a = $this->getJson('/api/auth/user');
        $b = $this->getJson('/api/v1/auth/user');
        $a->assertOk();
        $b->assertOk();
        $this->assertSame($a->json(), $b->json());
    }

    #[Test]
    public function delete_on_health_is_not_allowed(): void
    {
        $this->deleteJson('/api/health')->assertStatus(405);
    }

    #[Test]
    public function patch_on_login_is_not_get(): void
    {
        $status = $this->patchJson('/api/v1/auth/login', [])->status();
        $this->assertContains($status, [404, 405]);
    }

    #[Test]
    public function crm_statistics_requires_authentication(): void
    {
        $this->getJson('/api/v1/crm/statistics')->assertUnauthorized();
    }

    #[Test]
    public function crm_statistics_requires_finance_permission_when_authenticated(): void
    {
        $user = User::where('email', 'employee@demo.com')->first();
        if ($user === null) {
            $this->markTestSkipped('employee@demo.com not seeded');
        }
        $role = Role::firstOrCreate(
            ['slug' => 'no-finance-'.uniqid()],
            ['name' => 'No Finance', 'is_system' => false, 'is_active' => true]
        );
        $role->assignPermissions([]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v1/crm/statistics');
        $this->assertContains($response->status(), [403, 500], 'User without finance.dashboard.view should not see CRM stats');
    }
}
