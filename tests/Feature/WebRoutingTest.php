<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class WebRoutingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    public function test_critical_route_names_exist(): void
    {
        $this->assertTrue(Route::has('login'), 'route login should exist');
        $this->assertTrue(Route::has('logout'), 'route logout should exist');
        $this->assertTrue(Route::has('dashboard'), 'route dashboard should exist');
        $this->assertTrue(Route::has('unauthorized'), 'route unauthorized should exist');
        $this->assertTrue(Route::has('roles.index'), 'route roles.index should exist');
        $this->assertTrue(Route::has('permissions.index'), 'route permissions.index should exist');
        $this->assertTrue(Route::has('work.projects.index'), 'route work.projects.index should exist');
        $this->assertTrue(Route::has('hr.employees.index'), 'route hr.employees.index should exist');
        $this->assertTrue(Route::has('clients.index'), 'route clients.index should exist');
        $this->assertTrue(Route::has('landing'), 'route landing should exist');
        $this->assertTrue(Route::has('landing.contact'), 'route landing.contact should exist');
        $this->assertTrue(Route::has('landing.contacts.index'), 'route landing.contacts.index should exist');
        $this->assertTrue(Route::has('landing.trust.index'), 'route landing.trust.index should exist');
        $this->assertTrue(Route::has('landing.content.index'), 'route landing.content.index should exist');
        $this->assertTrue(Route::has('account.settings'), 'route account.settings should exist');
        $this->assertTrue(Route::has('account.security'), 'route account.security should exist');
    }

    /** Guest on / sees landing page (200), not redirect to login. */
    public function test_guest_root_shows_landing_page(): void
    {
        $response = $this->get('/');
        $response->assertOk();
    }

    public function test_guest_dashboard_redirects_to_login(): void
    {
        $response = $this->get('/dashboard');
        $response->assertRedirect('/login');
    }

    /** مسجّل الدخول يمكنه فتح الصفحة العامة / دون إجبار التوجيه إلى لوحة التحكم */
    public function test_authenticated_root_shows_landing_page(): void
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $this->actingAs($user);

        $response = $this->get('/');
        $response->assertOk();
    }

    public function test_authenticated_dashboard_succeeds(): void
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $this->assertContains($response->status(), [200, 302], 'dashboard should return 200 or 302');
        if ($response->status() === 302) {
            $this->assertStringContainsString('dashboard', $response->headers->get('Location') ?? '');
        }
    }

    public function test_unauthorized_page_accessible_when_authenticated(): void
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $this->actingAs($user);

        $response = $this->get(route('unauthorized', ['intended' => '/work/projects']));
        $response->assertSuccessful();
        $this->assertNotEmpty($response->getContent());
    }

    public function test_work_projects_does_not_redirect_to_dashboard(): void
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $this->actingAs($user);

        $response = $this->get('/work/projects');
        $status = $response->status();
        $location = $response->headers->get('Location') ?? '';

        $this->assertContains($status, [200, 302, 403], 'work/projects should return 200, 302 (Inertia), or 403');
        if ($status === 302) {
            $this->assertFalse(
                $location === url('/dashboard') || str_ends_with($location, '/dashboard'),
                'Must not redirect to dashboard; 403 should redirect to /unauthorized'
            );
        }
    }

    public function test_403_redirects_to_unauthorized_not_back(): void
    {
        $user = User::where('email', 'client@demo.com')->first();
        $this->actingAs($user);

        // Client role has work.projects.view; use a route they cannot access (RBAC-accurate).
        $response = $this->get('/roles');
        $status = $response->status();
        $location = $response->headers->get('Location') ?? '';

        $this->assertSame(302, $status);
        $this->assertStringContainsString('/unauthorized', $location);
        $this->assertStringContainsString('intended', $location);
    }

    public function test_login_page_returns_200_for_guest(): void
    {
        $response = $this->get(route('login'));
        $response->assertOk();
    }
}
