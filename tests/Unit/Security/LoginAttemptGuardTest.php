<?php

declare(strict_types=1);

namespace Tests\Unit\Security;

use App\Services\Security\LoginAttemptGuard;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class LoginAttemptGuardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'security.login_lockout.enabled' => true,
            'security.login_lockout.max_attempts' => 3,
            'security.login_lockout.attempt_window_seconds' => 900,
            'security.login_lockout.lock_seconds' => [60, 120],
        ]);
    }

    #[Test]
    public function locks_after_max_failed_attempts(): void
    {
        $guard = app(LoginAttemptGuard::class);
        $email = 'lockout@example.com';

        $guard->recordFailure($email, '127.0.0.1');
        $guard->recordFailure($email, '127.0.0.1');
        $this->assertFalse($guard->isLocked($email));

        $guard->recordFailure($email, '127.0.0.1');
        $this->assertTrue($guard->isLocked($email));
        $this->assertGreaterThan(0, $guard->availableIn($email));

        $this->expectException(ValidationException::class);
        $guard->assertNotLocked($email);
    }

    #[Test]
    public function clear_removes_lockout(): void
    {
        $guard = app(LoginAttemptGuard::class);
        $email = 'clear@example.com';

        for ($i = 0; $i < 3; $i++) {
            $guard->recordFailure($email);
        }
        $this->assertTrue($guard->isLocked($email));

        $guard->clear($email);
        $this->assertFalse($guard->isLocked($email));
        $guard->assertNotLocked($email);
    }
}
