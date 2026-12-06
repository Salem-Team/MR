<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Load-test target endpoint: /ping must return 200 with no-store (for wrk/load balancer health).
 */
class PingEndpointTest extends TestCase
{
    public function test_ping_returns_200(): void
    {
        $response = $this->get('/ping');
        $response->assertStatus(200);
    }

    public function test_ping_head_returns_200(): void
    {
        $response = $this->head('/ping');
        $response->assertStatus(200);
    }

    public function test_ping_has_no_store_cache_control(): void
    {
        $response = $this->get('/ping');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control') ?? '');
    }
}
