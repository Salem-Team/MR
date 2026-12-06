<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class LandingFooterSettingAuthorizationTest extends TestCase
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

    public function test_guest_redirected_from_landing_footer(): void
    {
        $this->get('/landing/footer')->assertRedirect(route('login'));
    }

    public function test_superadmin_can_open_landing_footer_index(): void
    {
        $response = $this->actingAsSuperAdmin()->get('/landing/footer');
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('LandingFooter/Index')
            ->has('settings'));
    }

    public function test_admin_forbidden_on_landing_footer_index(): void
    {
        $response = $this->actingAsAdmin()->get('/landing/footer');
        $response->assertRedirect();
        $this->assertStringContainsString('/unauthorized', (string) $response->headers->get('Location'));
    }
}
