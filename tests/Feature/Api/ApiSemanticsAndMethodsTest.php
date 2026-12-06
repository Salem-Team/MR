<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * HTTP semantics for public API routes: methods, JSON shape, no accidental HTML redirects.
 */
final class ApiSemanticsAndMethodsTest extends TestCase
{
    #[Test]
    public function health_get_returns_json(): void
    {
        $response = $this->getJson('/api/health');
        $this->assertContains($response->status(), [200, 503], 'Health should be JSON 200 or 503');
        $this->assertStringContainsString('application/json', strtolower((string) $response->headers->get('Content-Type')));
        $this->assertIsArray($response->json());
    }

    #[Test]
    public function health_post_is_not_allowed(): void
    {
        $this->postJson('/api/health', [])->assertStatus(405);
    }

    #[Test]
    public function auth_login_get_is_not_allowed(): void
    {
        // Laravel may answer 404 (no matching route) or 405 (method not allowed) depending on router version.
        $status = $this->getJson('/api/auth/login')->status();
        $this->assertContains($status, [404, 405], 'GET login must not succeed as a resource read');
    }

    #[Test]
    public function auth_login_v1_get_is_not_allowed(): void
    {
        $status = $this->getJson('/api/v1/auth/login')->status();
        $this->assertContains($status, [404, 405], 'GET v1 login must not succeed as a resource read');
    }

    #[Test]
    public function auth_login_missing_fields_returns_422_json(): void
    {
        $response = $this->postJson('/api/auth/login', []);
        $response->assertUnprocessable();
        $response->assertJsonStructure(['errors']);
    }

    #[Test]
    public function internal_sync_disabled_returns_403_json(): void
    {
        if (config('sync.enabled', false)) {
            $this->markTestSkipped('SYNC_ENABLED is true in this environment.');
        }
        $response = $this->postJson('/api/internal/sync', []);
        $response->assertForbidden();
        $response->assertJson([
            'success' => false,
            'message' => 'Sync API is disabled.',
            'code' => 'SYNC_DISABLED',
        ]);
    }
}
