<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Services\ClientPortalAccountService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Auth\Concerns\PerformsLogin;
use Tests\TestCase;

/**
 * High-quality authentication flow tests.
 *
 * - PHPUnit 11 attributes: #[Test], #[Group], #[DataProvider]
 * - Data providers for roles and validation (no duplication)
 * - Run: php artisan test tests/Feature/Auth/LoginFlowTest.php
 * - Run smoke only: php artisan test --group=smoke
 * - Run auth only: php artisan test --group=auth
 */
#[Group('auth')]
#[Group('login')]
final class LoginFlowTest extends TestCase
{
    use PerformsLogin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    public static function roleCredentialsProvider(): array
    {
        return [
            'superadmin' => ['superadmin@admin.com', 'admin123'],
            'admin' => ['admin@demo.com', 'admin'],
            'staff' => ['staff@demo.com', 'staff'],
            'employee' => ['employee@demo.com', 'employee'],
            'client' => ['client@demo.com', 'client'],
            'partner' => ['partner@demo.com', 'partner'],
        ];
    }

    /** مسار الصفحة الرئيسية بعد تسجيل الدخول (الموظف → لوحة HR وليس CRM الإداري). */
    public static function roleLoginExpectedHomeProvider(): array
    {
        return [
            'superadmin' => ['superadmin@admin.com', 'admin123', '/dashboard'],
            'admin' => ['admin@demo.com', 'admin', '/dashboard'],
            'staff' => ['staff@demo.com', 'staff', '/dashboard'],
            'employee' => ['employee@demo.com', 'employee', '/hr/attendance'],
            'client' => ['client@demo.com', 'client', '/dashboard'],
            'partner' => ['partner@demo.com', 'partner', '/dashboard'],
        ];
    }

    public static function invalidCredentialsProvider(): array
    {
        return [
            'empty_email' => ['', 'admin'],
            'empty_password' => ['admin@demo.com', ''],
            'invalid_email_format' => ['not-an-email', 'admin'],
        ];
    }

    #[Test]
    #[Group('smoke')]
    public function login_page_returns_200_for_guest(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    #[Test]
    public function csrf_cookie_name_is_app_specific_and_matches_the_frontend(): void
    {
        // Sibling apps set XSRF-TOKEN on the parent domain; sharing that name broke every POST with 419.
        $this->get('/login')
            ->assertCookie(VerifyCsrfToken::COOKIE_NAME)
            ->assertCookieMissing('XSRF-TOKEN');

        $this->assertStringContainsString(
            "XSRF_COOKIE_NAME = '".VerifyCsrfToken::COOKIE_NAME."'",
            (string) file_get_contents(resource_path('js/utils/xsrfHeaders.ts'))
        );
    }

    #[Test]
    #[Group('smoke')]
    public function guest_cannot_access_dashboard_redirects_to_login(): void
    {
        $response = $this->get(route('dashboard'));

        $response->assertRedirect();
        $this->assertStringContainsString('login', (string) $response->headers->get('Location'));
        $this->assertGuest();
    }

    #[Test]
    public function get_logout_does_not_clear_session_csrf_safe(): void
    {
        $this->postLogin('admin@demo.com', 'admin');
        $this->assertAuthenticated();

        // GET /logout must not destroy the session (logout CSRF defense).
        $response = $this->get('/logout');

        $response->assertRedirect('/login');
        $this->assertAuthenticated();
    }

    #[Test]
    public function post_logout_clears_session(): void
    {
        $this->postLogin('admin@demo.com', 'admin');
        $this->assertAuthenticated();

        $response = $this->post('/logout', ['_token' => session()->token()]);

        $response->assertRedirect('/login');
        $this->assertGuest();

        $this->get(route('dashboard'))->assertRedirect();
        $this->assertGuest();
    }

    #[Test]
    public function logout_works_with_stale_csrf_token_while_other_posts_stay_protected(): void
    {
        $this->postLogin('admin@demo.com', 'admin');
        $this->assertAuthenticated();

        // CSRF checks are skipped when env is "testing".
        $this->app['env'] = 'production';

        $this->from('/dashboard')->post('/login', ['_token' => 'stale'])
            ->assertRedirect('/dashboard')
            ->assertSessionHas('error');
        $this->assertAuthenticated();

        $this->from('/dashboard')->post('/logout', ['_token' => 'stale'])->assertRedirect('/login');
        $this->assertGuest();
    }

    #[Test]
    #[DataProvider('roleLoginExpectedHomeProvider')]
    public function each_role_can_login_and_redirects_to_role_home(string $email, string $password, string $expectedPath): void
    {
        $response = $this->postLogin($email, $password);

        $response->assertRedirect();
        $response->assertRedirect($expectedPath);
        $this->assertAuthenticatedAs(User::where('email', $email)->first());
    }

    #[Test]
    #[DataProvider('roleCredentialsProvider')]
    public function after_login_role_can_access_dashboard(string $email, string $password): void
    {
        $this->postLogin($email, $password);

        if ($email === 'employee@demo.com') {
            $this->get(route('dashboard'))->assertRedirect('/hr/attendance');
            $this->get('/hr/attendance')->assertOk();

            return;
        }

        // حساب العميل مقفول على صفحته: أي شاشة أخرى تحوّله إليها
        if ($email === 'client@demo.com') {
            $client = Client::create(['tenant_id' => 1, 'name' => 'Demo Client', 'email' => $email, 'phone' => '01000000001', 'status' => 'active']);
            $this->app['auth']->forgetGuards(); // المستخدم يُقرأ من الجلسة كاملاً كما في الموقع
            $this->get(route('dashboard'))->assertRedirect(route('clients.show', $client));
            $this->get(route('clients.show', $client))->assertOk();

            return;
        }

        $this->get(route('dashboard'))->assertOk();
    }

    #[Test]
    public function login_with_remember_me_succeeds(): void
    {
        $response = $this->postLogin('admin@demo.com', 'admin', true);

        $response->assertRedirectToRoute('dashboard');
        $this->assertAuthenticated();
    }

    #[Test]
    public function invalid_password_redirects_to_login_and_guest_remains(): void
    {
        $response = $this->postLogin('admin@demo.com', 'wrong-password');

        $response->assertRedirect('/login');
        $this->assertGuest();
    }

    #[Test]
    public function unknown_email_redirects_to_login_and_guest_remains(): void
    {
        $response = $this->postLogin('unknown@example.com', 'any');

        $response->assertRedirect('/login');
        $this->assertGuest();
    }

    #[Test]
    #[DataProvider('invalidCredentialsProvider')]
    public function validation_rejects_invalid_input(string $email, string $password): void
    {
        $token = $this->getCsrfToken();
        $response = $this->post('/login', [
            'email' => $email,
            'password' => $password,
            '_token' => $token,
        ]);

        $this->assertGuest();
        $this->assertTrue(
            $response->isRedirection() || $response->getStatusCode() === 422,
            'Expected redirect or 422 for invalid input'
        );
    }

    #[Test]
    public function inactive_user_cannot_login(): void
    {
        User::where('email', 'admin@demo.com')->update(['status' => 'inactive']);

        $response = $this->postLogin('admin@demo.com', 'admin');

        $response->assertRedirect('/login');
        $this->assertGuest();
    }

    #[Test]
    public function session_persists_across_requests_after_login(): void
    {
        $this->postLogin('admin@demo.com', 'admin');

        $this->get(route('dashboard'))->assertOk();
        $this->get(route('dashboard'))->assertOk();
    }

    #[Test]
    public function logout_clears_auth_then_login_works_again(): void
    {
        $this->postLogin('admin@demo.com', 'admin');
        $this->assertAuthenticated();

        $this->get(route('dashboard'));
        $this->post('/logout', ['_token' => session()->token()]);
        $this->assertGuest();

        $response = $this->postLogin('admin@demo.com', 'admin');
        $response->assertRedirectToRoute('dashboard');
        $this->assertAuthenticated();
    }

    #[Test]
    public function authenticated_user_visiting_login_redirects_to_dashboard(): void
    {
        $this->postLogin('admin@demo.com', 'admin');

        $response = $this->get('/login');

        $response->assertRedirect();
        $this->assertStringContainsString('/dashboard', $response->headers->get('Location') ?? '');
    }

    #[Test]
    public function authenticated_employee_visiting_login_redirects_to_hr_home(): void
    {
        $this->postLogin('employee@demo.com', 'employee');

        $response = $this->get('/login');

        $response->assertRedirect();
        $this->assertStringContainsString('/hr', $response->headers->get('Location') ?? '');
    }

    #[Test]
    #[Group('smoke')]
    public function forgot_password_page_returns_200(): void
    {
        $response = $this->get(route('password.request'));

        $response->assertOk();
    }

    #[Test]
    #[Group('smoke')]
    public function register_redirects_to_login(): void
    {
        $response = $this->get(route('register'));

        $response->assertRedirect(route('login'));
    }

    #[Test]
    public function newly_created_employee_can_login_and_access_dashboard(): void
    {
        $role = Role::query()->where('slug', 'employee')->firstOrFail();
        $user = User::createTrusted([
            'name' => 'New Employee',
            'email' => 'new-employee-auth@test.com',
            'password' => Hash::make('secret12345'),
            'role' => 'employee',
            'status' => 'active',
        ]);
        $user->syncRoles([$role->id]);
        if (! $user->hasPermission('dashboard.view')) {
            $user->ensureDirectPermission('dashboard.view');
        }

        $this->postLogin('new-employee-auth@test.com', 'secret12345')
            ->assertRedirect('/hr/attendance');

        $this->get(route('dashboard'))->assertRedirect('/hr/attendance');
        $this->get('/hr/attendance')->assertOk();
    }

    #[Test]
    public function newly_created_client_portal_user_can_login_and_access_dashboard(): void
    {
        $client = Client::create([
            'tenant_id' => 1,
            'name' => 'Portal Client',
            'email' => 'new-client-auth@test.com',
            'phone' => '01000000000',
            'status' => 'active',
        ]);

        app(ClientPortalAccountService::class)->provision($client, 'secret12345');

        $this->postLogin('new-client-auth@test.com', 'secret12345')
            ->assertRedirectToRoute('dashboard');

        $this->app['auth']->forgetGuards(); // المستخدم يُقرأ من الجلسة كاملاً كما في الموقع
        // أول دخول: تغيير كلمة المرور إلزامي قبل أي صفحة
        $this->get(route('dashboard'))->assertRedirect('/account/settings');
        User::where('portal_client_id', $client->id)->firstOrFail()->forceFill(['must_change_password' => false])->save();
        $this->app['auth']->forgetGuards();
        $this->get(route('dashboard'))->assertRedirect(route('clients.show', $client));
        $this->get(route('clients.show', $client))->assertOk();
    }
}
