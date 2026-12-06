<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Models\UserSession;
use App\Services\UserSessionRegistry;
use App\Support\CacheKeyRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Multi-device / concurrent login stability: shared auth cache must not thrash on activity pings;
 * user_sessions must allow one row per device/session key.
 */
class MultiDeviceSessionStabilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    public function test_update_last_activity_does_not_invalidate_auth_user_cache(): void
    {
        $user = User::query()->where('email', 'admin@demo.com')->first();
        $this->assertNotNull($user);

        $key = CacheKeyRegistry::authUser($user->id);
        Cache::put($key, ['pinned' => true], 600);

        $user->updateLastActivity();

        $this->assertTrue(Cache::has($key));
        $this->assertTrue((bool) (Cache::get($key)['pinned'] ?? false));
    }

    public function test_eloquent_touch_last_activity_only_does_not_invalidate_auth_user_cache(): void
    {
        $user = User::query()->where('email', 'admin@demo.com')->first();
        $this->assertNotNull($user);

        $key = CacheKeyRegistry::authUser($user->id);
        Cache::put($key, ['pinned' => true], 600);

        $user->update(['last_activity_at' => now()]);

        $this->assertTrue(Cache::has($key));
    }

    public function test_meaningful_user_update_still_invalidates_auth_user_cache(): void
    {
        $user = User::query()->where('email', 'admin@demo.com')->first();
        $this->assertNotNull($user);

        $key = CacheKeyRegistry::authUser($user->id);
        Cache::put($key, ['pinned' => true], 600);

        $user->update(['name' => 'Renamed Admin '.$user->id]);

        $this->assertFalse(Cache::has($key));
    }

    public function test_multiple_web_session_keys_for_same_user_create_distinct_rows(): void
    {
        $user = User::query()->where('email', 'admin@demo.com')->first();
        $this->assertNotNull($user);

        UserSessionRegistry::touchWebSession($user->id, 'fake-session-aaa', '10.0.0.1', 'Mozilla/5.0', 'Chrome — Windows');
        UserSessionRegistry::touchWebSession($user->id, 'fake-session-bbb', '10.0.0.2', 'Mozilla/5.0', 'Safari — iOS');

        $this->assertSame(2, UserSession::query()->where('user_id', $user->id)->count());
    }

    public function test_web_logout_removes_user_session_row(): void
    {
        $user = User::query()->where('email', 'admin@demo.com')->first();
        $this->assertNotNull($user);

        $sid = 'logout-test-session';
        UserSessionRegistry::touchWebSession($user->id, $sid, '127.0.0.1', 'Mozilla/5.0', 'Edge — Windows');
        $this->assertSame(1, UserSession::query()->where('laravel_session_id', $sid)->count());

        UserSessionRegistry::deleteByLaravelSessionId($sid);
        $this->assertSame(0, UserSession::query()->where('laravel_session_id', $sid)->count());
    }

    public function test_rapid_update_last_activity_from_same_user_is_stable(): void
    {
        $user = User::query()->where('email', 'staff@demo.com')->first();
        $this->assertNotNull($user);

        $key = CacheKeyRegistry::authUser($user->id);
        Cache::put($key, ['ok' => true], 600);

        for ($i = 0; $i < 25; $i++) {
            $user->updateLastActivity();
        }

        $this->assertTrue(Cache::has($key));
        $user->refresh();
        $this->assertNotNull($user->last_activity_at);
    }
}
