<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class LoginSuccessNotificationTest extends TestCase
{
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

    public function test_when_feature_enabled_non_superadmin_gets_login_notification(): void
    {
        config(['features.notify_user_on_login_success' => true]);

        $user = User::where('email', 'employee@demo.com')->first();
        $this->assertNotNull($user);
        $this->assertSame(0, $user->notifications()->count());

        $response = $this->post('/login', [
            'email' => 'employee@demo.com',
            'password' => 'employee',
            'remember' => false,
            '_token' => $this->getCsrfToken(),
        ]);
        $response->assertRedirect();

        $user->refresh();
        $loginSuccess = $user->notifications()->get()->filter(function ($n) {
            $d = $n->data;

            return ($d['meta']['event'] ?? '') === 'login_success';
        });
        $this->assertCount(1, $loginSuccess);
        $data = $loginSuccess->first()->data;
        $this->assertSame('info', $data['type'] ?? null);
        $this->assertSame('تسجيل دخول ناجح', $data['title'] ?? null);
        $this->assertSame('login_success', $data['meta']['event'] ?? null);
    }

    public function test_when_feature_enabled_superadmin_does_not_get_login_notification(): void
    {
        config(['features.notify_user_on_login_success' => true]);

        $user = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($user);
        $this->assertSame(0, $user->notifications()->count());

        $response = $this->post('/login', [
            'email' => 'superadmin@admin.com',
            'password' => 'admin123',
            'remember' => false,
            '_token' => $this->getCsrfToken(),
        ]);
        $response->assertRedirect();

        $user->refresh();
        $loginSuccess = $user->notifications()->get()->filter(fn ($n) => ($n->data['meta']['event'] ?? '') === 'login_success');
        $this->assertCount(0, $loginSuccess);
    }

    public function test_when_user_muted_login_success_no_in_app_notification(): void
    {
        config(['features.notify_user_on_login_success' => true]);

        $user = User::where('email', 'employee@demo.com')->first();
        $this->assertNotNull($user);
        $user->update([
            'notification_preferences' => ['mute' => ['login_success']],
        ]);

        $response = $this->post('/login', [
            'email' => 'employee@demo.com',
            'password' => 'employee',
            'remember' => false,
            '_token' => $this->getCsrfToken(),
        ]);
        $response->assertRedirect();

        $user->refresh();
        $loginSuccess = $user->notifications()->get()->filter(fn ($n) => ($n->data['meta']['event'] ?? '') === 'login_success');
        $this->assertCount(0, $loginSuccess);
    }

    public function test_when_feature_disabled_no_login_notification(): void
    {
        config(['features.notify_user_on_login_success' => false]);

        $user = User::where('email', 'employee@demo.com')->first();
        $this->assertNotNull($user);

        $response = $this->post('/login', [
            'email' => 'employee@demo.com',
            'password' => 'employee',
            'remember' => false,
            '_token' => $this->getCsrfToken(),
        ]);
        $response->assertRedirect();

        $user->refresh();
        $loginSuccess = $user->notifications()->get()->filter(fn ($n) => ($n->data['meta']['event'] ?? '') === 'login_success');
        $this->assertCount(0, $loginSuccess);
    }
}
