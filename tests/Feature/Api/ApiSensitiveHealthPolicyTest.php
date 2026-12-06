<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * /api/health/detailed|metrics|… must respect api_security.secure_sensitive_health.
 */
final class ApiSensitiveHealthPolicyTest extends TestCase
{
    #[Test]
    public function sensitive_health_routes_require_auth_when_secured(): void
    {
        Cache::flush();
        Config::set('api_security.secure_sensitive_health', true);

        foreach (['/api/health/detailed', '/api/health/metrics', '/api/health/system-status', '/api/health/api-health'] as $path) {
            $response = $this->getJson($path);
            $response->assertUnauthorized();
            $response->assertJson(['message' => 'Unauthenticated.']);
        }
    }

    #[Test]
    public function sensitive_health_routes_allow_anonymous_when_legacy_unsecured(): void
    {
        Cache::flush();
        Config::set('api_security.secure_sensitive_health', false);

        $response = $this->getJson('/api/health/detailed');
        $this->assertContains($response->status(), [200, 503], $response->getContent());
        $this->assertIsArray($response->json());
    }
}
