<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Models\UserSession;
use App\Services\UserSessionRegistry;
use App\Support\CacheKeyRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class MultiSessionConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_last_activity_only_update_does_not_clear_auth_user_cache(): void
    {
        $user = User::factory()->create();
        Cache::put(CacheKeyRegistry::authUser($user->id), ['cached' => true], 600);

        foreach (range(1, 25) as $_) {
            $user->refresh();
            $user->updateLastActivity();
        }

        $this->assertTrue(Cache::has(CacheKeyRegistry::authUser($user->id)));

        $user->update(['name' => 'Renamed User']);

        $this->assertFalse(Cache::has(CacheKeyRegistry::authUser($user->id)));
    }

    public function test_each_sanctum_token_gets_its_own_user_session_row(): void
    {
        $user = User::factory()->create();

        foreach (range(0, 9) as $i) {
            $plain = $user->createToken('auth-token');
            UserSessionRegistry::touchApiSession(
                $user->id,
                (int) $plain->accessToken->getKey(),
                '127.0.0.1',
                'ConcurrencyTest/'.$i
            );
        }

        $this->assertSame(10, PersonalAccessToken::query()->where('tokenable_id', $user->id)->count());
        $this->assertSame(10, UserSession::query()->where('user_id', $user->id)->count());
    }

    public function test_api_logout_deletes_matching_user_session(): void
    {
        $user = User::factory()->create(['password' => Hash::make('secret')]);
        $new = $user->createToken('auth-token');
        UserSessionRegistry::touchApiSession(
            $user->id,
            (int) $new->accessToken->getKey(),
            '127.0.0.1',
            'LogoutTest'
        );
        $this->assertDatabaseCount('user_sessions', 1);

        $this->withHeader('Authorization', 'Bearer '.$new->plainTextToken)
            ->postJson('/api/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('user_sessions', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_repeated_api_login_creates_multiple_tokens_under_throttle_cap(): void
    {
        $user = User::factory()->create([
            'email' => 'multi@example.test',
            'password' => Hash::make('password'),
            'status' => 'active',
        ]);

        $tokens = 0;
        foreach (range(1, 8) as $_) {
            $res = $this->postJson('/api/auth/login', [
                'email' => 'multi@example.test',
                'password' => 'password',
            ]);
            if ($res->status() === 201) {
                $tokens++;
            }
        }

        $this->assertSame(8, $tokens);
        $this->assertSame(8, UserSession::query()->where('user_id', $user->id)->count());
    }

    public function test_ten_api_logins_create_ten_distinct_sessions_without_conflict(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);

        $user = User::factory()->create([
            'email' => 'ten@example.test',
            'password' => Hash::make('password'),
            'status' => 'active',
        ]);

        $ok = 0;
        foreach (range(1, 10) as $_) {
            $res = $this->postJson('/api/auth/login', [
                'email' => 'ten@example.test',
                'password' => 'password',
            ]);
            if ($res->status() === 201) {
                $ok++;
            }
        }

        $this->assertSame(10, $ok);
        $this->assertSame(10, PersonalAccessToken::query()->where('tokenable_id', $user->id)->count());
        $this->assertSame(10, UserSession::query()->where('user_id', $user->id)->count());
    }

    /**
     * Simulates “spam login” without route throttle skewing counts (production still throttled per IP).
     */
    public function test_one_hundred_api_logins_without_throttle_yield_one_hundred_distinct_sessions(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);

        $user = User::factory()->create([
            'email' => 'spam@example.test',
            'password' => Hash::make('password'),
            'status' => 'active',
        ]);

        $ok = 0;
        foreach (range(1, 100) as $_) {
            $res = $this->postJson('/api/auth/login', [
                'email' => 'spam@example.test',
                'password' => 'password',
            ]);
            if ($res->status() === 201) {
                $ok++;
            }
        }

        $this->assertSame(100, $ok);
        $this->assertSame(100, PersonalAccessToken::query()->where('tokenable_id', $user->id)->count());
        $this->assertSame(100, UserSession::query()->where('user_id', $user->id)->count());
    }

    /**
     * Logout revokes only the current bearer token; other devices stay authenticated (multi-session safe).
     */
    public function test_logout_on_one_device_preserves_other_device_sessions(): void
    {
        $user = User::factory()->create(['password' => Hash::make('secret')]);

        $a = $user->createToken('auth-token');
        $b = $user->createToken('auth-token');
        UserSessionRegistry::touchApiSession($user->id, (int) $a->accessToken->getKey(), '127.0.0.1', 'Device-A');
        UserSessionRegistry::touchApiSession($user->id, (int) $b->accessToken->getKey(), '127.0.0.1', 'Device-B');

        $this->assertSame(2, UserSession::query()->where('user_id', $user->id)->count());

        $this->withHeader('Authorization', 'Bearer '.$a->plainTextToken)
            ->postJson('/api/auth/logout')
            ->assertOk();

        $this->assertSame(1, PersonalAccessToken::query()->where('tokenable_id', $user->id)->count());
        $this->assertSame(1, UserSession::query()->where('user_id', $user->id)->count());

        $this->withHeader('Authorization', 'Bearer '.$b->plainTextToken)
            ->getJson('/api/auth/user')
            ->assertOk()
            ->assertJsonPath('userData.email', $user->email);
    }

    /** Repeated registry touch for the same token must not duplicate rows (idempotent under retries). */
    public function test_touch_api_session_twice_same_token_yields_one_row(): void
    {
        $user = User::factory()->create();
        $plain = $user->createToken('auth-token');
        $id = (int) $plain->accessToken->getKey();

        UserSessionRegistry::touchApiSession($user->id, $id, '127.0.0.1', 'UA/1');
        UserSessionRegistry::touchApiSession($user->id, $id, '127.0.0.2', 'UA/2');

        $this->assertSame(1, UserSession::query()->where('personal_access_token_id', $id)->count());
        $row = UserSession::query()->where('personal_access_token_id', $id)->first();
        $this->assertSame('127.0.0.2', $row->ip_address);
    }

    public function test_relogin_then_old_token_logout_does_not_break_new_token_session(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);

        $user = User::factory()->create([
            'email' => 'refresh-like@example.test',
            'password' => Hash::make('password'),
            'status' => 'active',
        ]);

        $oldToken = $this->postJson('/api/auth/login', [
            'email' => 'refresh-like@example.test',
            'password' => 'password',
        ])->assertStatus(201)->json('accessToken');

        $newToken = $this->postJson('/api/auth/login', [
            'email' => 'refresh-like@example.test',
            'password' => 'password',
        ])->assertStatus(201)->json('accessToken');

        $this->withHeader('Authorization', 'Bearer '.$oldToken)
            ->postJson('/api/auth/logout')
            ->assertOk();

        $this->withHeader('Authorization', 'Bearer '.$newToken)
            ->getJson('/api/auth/user')
            ->assertOk()
            ->assertJsonPath('userData.email', 'refresh-like@example.test');

        $this->assertSame(1, PersonalAccessToken::query()->where('tokenable_id', $user->id)->count());
        $this->assertSame(1, UserSession::query()->where('user_id', $user->id)->count());
    }
}
