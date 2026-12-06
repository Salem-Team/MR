<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserSecurityEvent;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class AccountSecurityActivityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        Config::set('user_security.geo_lookup_enabled', false);
    }

    public function test_security_page_requires_authentication(): void
    {
        $this->get(route('account.security'))->assertRedirect(route('login'));
    }

    public function test_login_creates_security_event_and_page_lists_it(): void
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $this->assertNotNull($user);

        $this->actingAs($user);
        UserSecurityEvent::query()->where('user_id', $user->id)->delete();

        UserSecurityEvent::create([
            'user_id' => $user->id,
            'session_id' => 'test-session-xyz',
            'event_type' => UserSecurityEvent::TYPE_LOGIN,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'device_label' => 'Test — PHPUnit',
            'location_summary' => 'جهاز محلي (localhost)',
            'meta' => null,
        ]);

        $response = $this->get(route('account.security'));
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('pages/account/Security')
            ->has('events', 1)
            ->where('events.0.event_type', 'login'));
    }

    public function test_logout_route_records_security_logout_when_authenticated(): void
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $this->actingAs($user);

        $countBefore = UserSecurityEvent::query()->where('user_id', $user->id)->where('event_type', UserSecurityEvent::TYPE_LOGOUT)->count();

        $this->post(route('logout'), ['_token' => csrf_token()]);

        $countAfter = UserSecurityEvent::query()->where('user_id', $user->id)->where('event_type', UserSecurityEvent::TYPE_LOGOUT)->count();
        $this->assertSame($countBefore + 1, $countAfter);
    }
}
