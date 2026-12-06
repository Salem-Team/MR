<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Sanctum: revoked personal access token must not authorize API calls.
 */
final class ApiRevokedTokenTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    #[Test]
    public function requests_with_revoked_token_are_unauthorized(): void
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $token = $user->createToken('revoke-test');
        $plain = $token->plainTextToken;
        $token->accessToken->delete();

        $response = $this->getJson('/api/auth/user', [
            'Authorization' => 'Bearer '.$plain,
            'Accept' => 'application/json',
        ]);

        $response->assertUnauthorized();
    }
}
