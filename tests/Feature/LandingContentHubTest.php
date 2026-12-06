<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class LandingContentHubTest extends TestCase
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

    private function actingAsStaff(): self
    {
        $user = User::where('email', 'staff@demo.com')->firstOrFail();
        $role = Role::where('slug', 'staff')->firstOrFail();
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $this->actingAs($user, 'web');
    }

    public function test_guest_redirected_from_landing_content_hub(): void
    {
        $response = $this->get('/landing/content');
        $response->assertRedirect(route('login'));
    }

    public function test_superadmin_can_open_landing_content_hub(): void
    {
        $response = $this->actingAsSuperAdmin()->get('/landing/content');
        $response->assertOk();
        $this->assertInertiaLike($response, 'LandingContent/Index', ['accessSlugs']);
    }

    public function test_admin_can_open_landing_content_hub(): void
    {
        $response = $this->actingAsAdmin()->get('/landing/content');
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page->component('LandingContent/Index'));
    }

    public function test_staff_forbidden_on_landing_content_hub(): void
    {
        $response = $this->actingAsStaff()->get('/landing/content');
        $response->assertRedirect();
        $this->assertStringContainsString('/unauthorized', (string) $response->headers->get('Location'));
    }

    public function test_user_with_only_site_services_view_can_open_landing_content_hub(): void
    {
        $perm = Permission::where('slug', 'site.services.view')->firstOrFail();
        $role = Role::firstOrCreate(
            ['slug' => 'hub-test-site-services'],
            [
                'name' => 'Hub test site services',
                'name_ar' => 'اختبار مركز محتوى',
                'description' => '',
                'description_ar' => '',
                'is_system' => false,
                'is_active' => true,
            ]
        );
        $role->assignPermissions([$perm->id]);

        $user = User::factory()->create(['role' => 'employee']);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        $response = $this->actingAs($user, 'web')->get('/landing/content');
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page->component('LandingContent/Index')->has('accessSlugs'));
    }
}
