<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SecurityHeadersMiddlewareTest extends TestCase
{
    #[Test]
    public function api_health_includes_core_security_headers(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertOk();
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-XSS-Protection', '1; mode=block');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy');
        $this->assertNotEmpty($response->headers->get('Content-Security-Policy'));
    }

    #[Test]
    public function web_ok_route_includes_security_headers(): void
    {
        // /ping and /up short-circuit before SecurityHeaders (PingEarlyResponse / Laravel health).
        // /ok is a normal web route that runs the full stack including SecurityHeaders.
        $response = $this->get('/ok');

        $response->assertOk();
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Permissions-Policy');
    }
}
