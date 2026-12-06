<?php

namespace Tests\Feature\Api;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HealthControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    /**
     * Basic health returns 200 and ok status.
     */
    public function test_health_returns_ok(): void
    {
        $response = $this->getJson('/api/health');
        $response->assertOk();
        $cacheControl = (string) $response->headers->get('Cache-Control', '');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('no-cache', $cacheControl);
        $this->assertStringContainsString('must-revalidate', $cacheControl);
        $response->assertHeader('Pragma', 'no-cache');
        $response->assertJsonPath('status', 'ok');
        $response->assertJsonPath('database', 'connected');
        $response->assertJsonStructure([
            'timestamp',
            'database',
            'redis',
            'queue',
            'disk',
            'uptime',
            'latency_ms',
            'cache',
            'queue_driver',
        ]);
    }

    /**
     * When performance.health_response_cache_ttl > 0, index() should memoize JSON (see config/performance.php).
     */
    public function test_health_index_populates_cache_when_ttl_positive(): void
    {
        config(['performance.health_response_cache_ttl' => 120]);
        Cache::flush();
        $this->assertFalse(Cache::has('api:health:index:v3'));

        $this->getJson('/api/health')->assertOk()->assertJsonPath('status', 'ok');

        $this->assertTrue(Cache::has('api:health:index:v3'));
    }

    /**
     * Detailed health requires authentication when API_SECURE_SENSITIVE_HEALTH is on.
     */
    public function test_health_detailed_requires_authentication_when_secured(): void
    {
        config(['api_security.secure_sensitive_health' => true]);
        $this->getJson('/api/health/detailed')->assertUnauthorized();
    }

    /**
     * Detailed health returns checks for a user with permission (e.g. Super Admin).
     */
    public function test_health_detailed_returns_checks_for_authorized_user(): void
    {
        config(['api_security.secure_sensitive_health' => true]);
        $user = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($user);
        $user->syncRoles([Role::where('slug', 'superadmin')->first()->id]);
        $user->clearPermissionSlugsCache();
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/health/detailed');
        $response->assertOk();
        $response->assertJsonStructure([
            'status',
            'timestamp',
            'checks' => [
                'database' => ['status'],
                'cache' => ['status'],
            ],
        ]);
    }

    /**
     * When sensitive health is disabled, detailed stays reachable without auth (legacy probes).
     */
    public function test_health_detailed_public_when_security_disabled(): void
    {
        config(['api_security.secure_sensitive_health' => false]);
        $response = $this->getJson('/api/health/detailed');
        $response->assertOk();
        $response->assertJsonStructure([
            'status',
            'timestamp',
            'checks' => [
                'database' => ['status'],
                'cache' => ['status'],
            ],
        ]);
    }
}
