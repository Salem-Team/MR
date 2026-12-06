<?php

namespace Tests\Feature\Resilience;

use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class ThrottleWebGuestBucketsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('web:g:login:127.0.0.1');
        RateLimiter::clear('web:ip:127.0.0.1');
        RateLimiter::clear('web:trusted:127.0.0.1');
        RateLimiter::clear('web:trusted:203.0.113.50');
    }

    public function test_guest_login_path_uses_separate_rate_limit_bucket_from_other_guest_paths(): void
    {
        config([
            'resilience.web_throttle_per_minute' => 2,
            'resilience.web_throttle_guest_login_per_minute' => 100,
            'resilience.web_throttle_trusted_ips' => [],
        ]);

        $this->get('/login')->assertOk();
        $this->get('/login')->assertOk();
        $this->get('/login')->assertOk();

        // General guest budget exhausted (2/min on non-login paths) but /login uses its own bucket
        $this->get('/robots.txt')->assertOk();
        $this->get('/robots.txt')->assertOk();
        $this->get('/robots.txt')->assertStatus(429);

        $this->get('/login')->assertOk();
    }

    public function test_trusted_ip_uses_high_guest_bucket(): void
    {
        config([
            'resilience.web_throttle_per_minute' => 1,
            'resilience.web_throttle_trusted_guest_per_minute' => 500,
            'resilience.web_throttle_trusted_ips' => ['203.0.113.50'],
        ]);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.50'])
            ->get('/')
            ->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.50'])
            ->get('/')
            ->assertOk();
    }
}
