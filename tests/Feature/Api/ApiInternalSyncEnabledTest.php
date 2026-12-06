<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Internal sync POST /api/internal/sync when SYNC is enabled (token gate + controller payload rules).
 */
final class ApiInternalSyncEnabledTest extends TestCase
{
    private function enableSyncWithSecret(string $secret): void
    {
        Config::set('sync.enabled', true);
        Config::set('sync.secret', $secret);
    }

    private function resetSyncConfig(): void
    {
        Config::set('sync.enabled', false);
        Config::set('sync.secret', null);
    }

    #[Test]
    public function wrong_token_returns_401_envelope(): void
    {
        $this->enableSyncWithSecret('correct-secret');

        try {
            $response = $this->postJson('/api/internal/sync', [
                'dry_run' => true,
                'payload' => [],
            ], [
                'X-Internal-Sync-Token' => 'wrong-token',
            ]);

            $response->assertUnauthorized();
            $response->assertJson([
                'success' => false,
                'code' => 'SYNC_UNAUTHORIZED',
            ]);
        } finally {
            $this->resetSyncConfig();
        }
    }

    #[Test]
    public function dry_run_with_valid_token_returns_json(): void
    {
        $this->enableSyncWithSecret('correct-secret');

        try {
            $response = $this->postJson('/api/internal/sync', [
                'dry_run' => true,
                'payload' => [],
            ], [
                'X-Internal-Sync-Token' => 'correct-secret',
            ]);

            $response->assertOk();
            $response->assertJsonStructure(['message', 'report']);
        } finally {
            $this->resetSyncConfig();
        }
    }

    #[Test]
    public function non_array_payload_returns_422_envelope(): void
    {
        $this->enableSyncWithSecret('correct-secret');

        try {
            $response = $this->postJson('/api/internal/sync', [
                'dry_run' => true,
                'payload' => 'not-an-array',
            ], [
                'X-Internal-Sync-Token' => 'correct-secret',
            ]);

            $response->assertStatus(422);
            $response->assertJson([
                'success' => false,
                'code' => 'SYNC_PAYLOAD_INVALID',
            ]);
        } finally {
            $this->resetSyncConfig();
        }
    }
}
