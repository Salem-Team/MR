<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Ensures malformed login payloads return 422 without consuming the IP brute-force bucket
 * (regression guard for AuthController::login ordering).
 */
class ApiLoginValidationRateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Route uses throttle:10,1 — bypass so we exercise AuthController RateLimiter only.
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    #[Test]
    public function validation_failures_do_not_consume_ip_login_rate_limit(): void
    {
        $user = User::factory()->create([
            'email' => 'rate-test@example.com',
            'password' => Hash::make('correct-password'),
            'role' => 'admin',
            'status' => 'active',
        ]);

        RateLimiter::clear('login.ip.127.0.0.1');
        RateLimiter::clear('login.email.rate-test@example.com');

        for ($i = 0; $i < 12; $i++) {
            $this->postJson('/api/auth/login', [
                'email' => 'not-a-valid-email',
                'password' => 'x',
            ])->assertStatus(422);
        }

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', [
                'email' => $user->email,
                'password' => 'wrong-password',
            ])->assertStatus(400);
        }

        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertStatus(429);
    }
}
