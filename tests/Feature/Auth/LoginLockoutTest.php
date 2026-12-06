<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Security\LoginAttemptGuard;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Auth\Concerns\PerformsLogin;
use Tests\TestCase;

#[Group('auth')]
#[Group('security')]
final class LoginLockoutTest extends TestCase
{
    use PerformsLogin;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'security.login_lockout.enabled' => true,
            'security.login_lockout.max_attempts' => 3,
            'security.login_lockout.attempt_window_seconds' => 900,
            'security.login_lockout.lock_seconds' => [60],
            'security.force_api_login_rate_limit' => false,
        ]);

        User::factory()->create([
            'email' => 'lockme@example.com',
            'password' => Hash::make('CorrectPass1!'),
            'role' => 'employee',
            'status' => 'active',
        ]);
    }

    #[Test]
    public function web_login_locks_after_repeated_failures(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->postLogin('lockme@example.com', 'wrong-password')->assertRedirect('/login');
            $this->assertGuest();
        }

        $this->assertTrue(app(LoginAttemptGuard::class)->isLocked('lockme@example.com'));

        $response = $this->postLogin('lockme@example.com', 'CorrectPass1!');
        $response->assertRedirect('/login');
        $this->assertGuest();
        $response->assertSessionHasErrors('email');
    }

    #[Test]
    public function api_login_returns_429_when_locked(): void
    {
        $guard = app(LoginAttemptGuard::class);
        for ($i = 0; $i < 3; $i++) {
            $guard->recordFailure('lockme@example.com', '127.0.0.1');
        }

        $this->postJson('/api/auth/login', [
            'email' => 'lockme@example.com',
            'password' => 'CorrectPass1!',
        ])->assertStatus(429)
            ->assertJsonStructure(['errors' => ['email']]);
    }

    #[Test]
    public function successful_web_login_clears_lockout_counters(): void
    {
        $guard = app(LoginAttemptGuard::class);
        $guard->recordFailure('lockme@example.com');
        $guard->recordFailure('lockme@example.com');

        $this->postLogin('lockme@example.com', 'CorrectPass1!')->assertRedirect();
        $this->assertAuthenticated();
        $this->assertFalse($guard->isLocked('lockme@example.com'));
    }
}
