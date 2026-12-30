<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * اختبارات تسجيل الدخول بكل الأدوار والطرق: superadmin, admin, staff, employee, client, partner،
 * تذكرني، حقول فارغة، بريد غير صالح، حساب غير نشط، والوصول للوحة التحكم بعد الدخول.
 * للتشغيل: php artisan test tests/Feature/LoginTest.php
 */
class LoginTest extends TestCase
{
    /** بيانات كل الأدوار من السيدر (email, password, role) */
    private static function roleCredentials(): array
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

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function getCsrfToken(): string
    {
        $this->get('/login');
        $token = session()->token();
        $this->assertNotEmpty($token);

        return $token;
    }

    private function postLogin(string $email, string $password, bool $remember = false): \Illuminate\Testing\TestResponse
    {
        return $this->post('/login', [
            'email' => $email,
            'password' => $password,
            'remember' => $remember,
            '_token' => $this->getCsrfToken(),
        ]);
    }

    public function test_login_page_returns_success(): void
    {
        $response = $this->get('/login');
        $response->assertStatus(200);
    }

    public function test_login_all_roles_redirect_to_dashboard_and_are_authenticated(): void
    {
        foreach (self::roleCredentials() as $role => [$email, $password]) {
            $response = $this->postLogin($email, $password);
            $response->assertRedirect();
            $location = (string) $response->headers->get('Location');
            $user = User::where('email', $email)->first();
            $this->assertNotNull($user, "User for role [{$role}] should exist");
            $expectedHome = $user->defaultHomePath();
            $this->assertStringContainsString(
                $expectedHome,
                $location,
                "Role [{$role}] should redirect to {$expectedHome}"
            );
            $this->assertAuthenticatedAs($user);
            // تسجيل خروج قبل الدور التالي حتى يُختبر الدخول من جديد
            $this->get($expectedHome);
            $this->post('/logout', ['_token' => session()->token()]);
            $this->assertGuest();
        }
    }

    public function test_after_login_each_role_can_access_dashboard(): void
    {
        foreach (self::roleCredentials() as $role => [$email, $password]) {
            $this->postLogin($email, $password);
            $this->assertAuthenticated();
            $user = User::where('email', $email)->firstOrFail();
            $home = $user->defaultHomePath();
            // حساب العميل مقفول على صفحته: الداشبورد تحوّله إليها
            if ($role === 'client') {
                $client = Client::create(['tenant_id' => 1, 'name' => 'Demo Client', 'email' => $email, 'phone' => '01000000001', 'status' => 'active']);
                $this->app['auth']->forgetGuards(); // المستخدم يُقرأ من الجلسة كاملاً كما في الموقع
                $home = route('clients.show', $client, false);
                $this->get('/dashboard')->assertRedirect($home);
            } elseif ($home !== '/dashboard') {
                $this->get('/dashboard')->assertRedirect($home);
            }
            $this->get($home)->assertStatus(200, "Role [{$role}] should get 200 on {$home}");
            $this->post('/logout', ['_token' => session()->token()]);
            $this->assertGuest();
        }
    }

    public function test_login_admin_redirects_to_dashboard(): void
    {
        $response = $this->postLogin('admin@demo.com', 'admin');
        $response->assertRedirect();
        $this->assertStringContainsString('/dashboard', $response->headers->get('Location'));
        $this->assertAuthenticated();
    }

    public function test_login_superadmin_succeeds(): void
    {
        $response = $this->postLogin('superadmin@admin.com', 'admin123');
        $response->assertRedirect();
        $this->assertStringContainsString('dashboard', $response->headers->get('Location'));
        $this->assertAuthenticated();
    }

    public function test_login_staff_succeeds(): void
    {
        $response = $this->postLogin('staff@demo.com', 'staff');
        $response->assertRedirect();
        $this->assertStringContainsString('/dashboard', $response->headers->get('Location'));
        $this->assertAuthenticated();
    }

    public function test_login_client_succeeds(): void
    {
        $response = $this->postLogin('client@demo.com', 'client');
        $response->assertRedirect();
        $this->assertStringContainsString('/dashboard', $response->headers->get('Location'));
        $this->assertAuthenticated();
    }

    public function test_login_employee_succeeds(): void
    {
        $response = $this->postLogin('employee@demo.com', 'employee');
        $response->assertRedirect();
        $this->assertStringContainsString('/hr/attendance', $response->headers->get('Location'));
        $this->assertAuthenticated();
    }

    public function test_login_partner_succeeds(): void
    {
        $response = $this->postLogin('partner@demo.com', 'partner');
        $response->assertRedirect();
        $this->assertStringContainsString('/dashboard', $response->headers->get('Location'));
        $this->assertAuthenticated();
    }

    public function test_login_with_remember_me_succeeds(): void
    {
        $response = $this->postLogin('admin@demo.com', 'admin', true);
        $response->assertRedirect();
        $this->assertStringContainsString('/dashboard', $response->headers->get('Location'));
        $this->assertAuthenticated();
    }

    public function test_login_with_invalid_credentials_fails(): void
    {
        $response = $this->postLogin('admin@demo.com', 'wrong-password');
        $response->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_login_with_unknown_email_fails(): void
    {
        $response = $this->postLogin('unknown@example.com', 'any');
        $response->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_login_with_empty_email_fails(): void
    {
        $token = $this->getCsrfToken();
        $response = $this->post('/login', [
            'email' => '',
            'password' => 'admin',
            '_token' => $token,
        ]);
        $this->assertGuest();
        $this->assertTrue($response->isRedirection() || $response->getStatusCode() === 422, 'Expected redirect or 422 for empty email');
    }

    public function test_login_with_empty_password_fails(): void
    {
        $token = $this->getCsrfToken();
        $response = $this->post('/login', [
            'email' => 'admin@demo.com',
            'password' => '',
            '_token' => $token,
        ]);
        $this->assertGuest();
        $this->assertTrue($response->isRedirection() || $response->getStatusCode() === 422, 'Expected redirect or 422 for empty password');
    }

    public function test_login_with_invalid_email_format_fails(): void
    {
        $token = $this->getCsrfToken();
        $response = $this->post('/login', [
            'email' => 'not-an-email',
            'password' => 'admin',
            '_token' => $token,
        ]);
        $this->assertGuest();
        $this->assertTrue($response->isRedirection() || $response->getStatusCode() === 422, 'Expected redirect or 422 for invalid email format');
    }

    public function test_employee_on_leave_can_login_and_stay_in_but_terminated_cannot(): void
    {
        User::where('email', 'employee@demo.com')->update(['status' => 'on_leave']);
        $this->postLogin('employee@demo.com', 'employee');
        $this->assertAuthenticated();
        $this->get('/dashboard');
        $this->assertAuthenticated();

        // المُنهى عقده وجلسته مفتوحة يخرج عند أول طلب
        $user = User::where('email', 'employee@demo.com')->first();
        $user->update(['status' => 'terminated']);
        $this->actingAs($user->fresh())->get('/dashboard');
        $this->assertGuest();
        $this->postLogin('employee@demo.com', 'employee');
        $this->assertGuest();
    }

    public function test_inactive_user_cannot_login(): void
    {
        User::where('email', 'admin@demo.com')->update(['status' => 'inactive']);
        $response = $this->postLogin('admin@demo.com', 'admin');
        $response->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_session_persists_after_login(): void
    {
        $this->postLogin('admin@demo.com', 'admin');
        $this->assertAuthenticated();
        $this->get('/dashboard')->assertStatus(200);
        $this->get('/dashboard')->assertStatus(200);
    }

    public function test_logout_then_login_again_succeeds(): void
    {
        $this->postLogin('admin@demo.com', 'admin');
        $this->assertAuthenticated();
        $this->get('/dashboard');
        $token = session()->token();
        $this->assertNotEmpty($token);
        $this->post('/logout', ['_token' => $token]);
        $this->assertGuest();
        $response = $this->postLogin('admin@demo.com', 'admin');
        $response->assertRedirect();
        $this->assertStringContainsString('/dashboard', $response->headers->get('Location'));
        $this->assertAuthenticated();
    }

    public function test_authenticated_user_visiting_login_redirects_to_dashboard(): void
    {
        $this->postLogin('admin@demo.com', 'admin');
        $this->assertAuthenticated();

        $response = $this->get('/login');
        $response->assertRedirect();
        $this->assertStringContainsString('/dashboard', $response->headers->get('Location'));
    }

    public function test_forgot_password_page_returns_success(): void
    {
        $response = $this->get(route('password.request'));
        $response->assertStatus(200);
    }

    public function test_register_redirects_to_login(): void
    {
        $response = $this->get(route('register'));
        $response->assertRedirect(route('login'));
    }
}
