<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LandingTrustAuthorizationTest extends TestCase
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

    public function test_guest_redirected_from_landing_trust(): void
    {
        $response = $this->get('/landing/trust');
        $response->assertRedirect(route('login'));
    }

    public function test_superadmin_can_open_landing_trust_index(): void
    {
        $response = $this->actingAsSuperAdmin()->get('/landing/trust');
        $response->assertOk();
        $this->assertInertiaLike($response, 'LandingTrust/Index', ['settings', 'partners', 'trustTablesReady']);
    }

    public function test_landing_trust_index_renders_without_db_tables(): void
    {
        Schema::dropIfExists('landing_trusted_partners');
        Schema::dropIfExists('landing_trust_settings');

        $response = $this->actingAsSuperAdmin()->get('/landing/trust');
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('LandingTrust/Index')
            ->where('trustTablesReady', false));
    }

    public function test_admin_forbidden_on_landing_trust_index(): void
    {
        $response = $this->actingAsAdmin()->get('/landing/trust');
        // تطبيق Laravel يحوّل 403 لطلبات الويب بدون X-Inertia إلى إعادة توجيه لصفحة /unauthorized
        $response->assertRedirect();
        $this->assertStringContainsString('/unauthorized', (string) $response->headers->get('Location'));
    }
}
