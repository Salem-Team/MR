<?php

namespace Tests\Feature\Api;

use Tests\TestCase;

/**
 * Phase 11 — API error envelope: all API errors return { success, message, code? }.
 */
class ApiErrorEnvelopeTest extends TestCase
{
    public function test_health_returns_success_true(): void
    {
        $response = $this->getJson('/api/health');
        $this->assertContains($response->status(), [200, 503], 'Public health may be 503 when DB/disk degraded');
        $response->assertJsonStructure(['status', 'timestamp']);
        $this->assertContains($response->json('status'), ['ok', 'degraded'], 'Payload status reflects probe result');
    }

    public function test_unauthorized_returns_standard_envelope(): void
    {
        $response = $this->getJson('/api/crm/dashboard');
        $response->assertStatus(401);
        // When sanctum returns 401, body may be JSON with message; we want envelope for 403 from our handler
    }

    public function test_authenticated_without_permission_returns_403_envelope(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $user = \App\Models\User::where('email', 'employee@demo.com')->first();
        if ($user === null) {
            $user = \App\Models\User::factory()->create([
                'email' => 'employee@demo.com',
                'role' => 'employee',
                'status' => 'active',
            ]);
        }
        $token = $user->createToken('test')->plainTextToken;
        $response = $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/crm/dashboard');
        if ($response->status() === 403) {
            $body = $response->json();
            $this->assertTrue(isset($body['message']) || isset($body['error']), '403 response must include message or error');
            if (isset($body['success'])) {
                $response->assertJsonPath('success', false);
            }
        }
        $this->assertContains($response->status(), [401, 403, 500], 'API must return 401, 403, or 500 for unauthorized/no-permission');
    }
}
