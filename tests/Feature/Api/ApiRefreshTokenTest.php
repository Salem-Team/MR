<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ApiRefreshTokenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->seed(\Database\Seeders\UserSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    #[Test]
    public function refresh_returns_503_when_feature_disabled(): void
    {
        Config::set('security.api_refresh_tokens_enabled', false);

        $this->postJson('/api/v1/auth/refresh', [
            'refresh_token' => str_repeat('a', 24),
        ])->assertStatus(503);
    }

    #[Test]
    public function login_and_refresh_rotation_when_enabled(): void
    {
        Config::set('security.api_refresh_tokens_enabled', true);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@demo.com',
            'password' => 'admin',
        ]);

        $login->assertStatus(201);
        $refresh = $login->json('refreshToken');
        $this->assertNotEmpty($refresh);
        $this->assertIsString($refresh);

        $second = $this->postJson('/api/v1/auth/refresh', [
            'refresh_token' => $refresh,
        ]);

        $second->assertOk();
        $second->assertJsonStructure(['accessToken', 'refreshToken', 'userData']);
        $this->assertNotSame($refresh, $second->json('refreshToken'));

        $replay = $this->postJson('/api/v1/auth/refresh', [
            'refresh_token' => $refresh,
        ]);
        $replay->assertStatus(401);
        $replay->assertJsonPath('code', 'refresh_token_replay');
    }

    #[Test]
    public function machine_client_header_exposes_bearer_in_production_mode(): void
    {
        Config::set('app.env', 'production');
        Config::set('security.api_token_http_only', true);
        Config::set('security.api_token_expose_in_json', false);
        Config::set('security.api_machine_client_bearer', true);

        $plain = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@demo.com',
            'password' => 'admin',
        ]);
        $this->assertArrayNotHasKey('accessToken', $plain->json());

        $withMachine = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@demo.com',
            'password' => 'admin',
        ], [
            'X-API-Client' => 'machine',
        ]);

        $withMachine->assertStatus(201);
        $this->assertNotEmpty($withMachine->json('accessToken'));
    }
}
