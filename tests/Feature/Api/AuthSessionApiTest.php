<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuthSessionApiTest extends TestCase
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
    public function sessions_list_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/sessions')->assertUnauthorized();
    }

    #[Test]
    public function sessions_list_returns_json_for_authenticated_user(): void
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $this->assertNotNull($user);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/auth/sessions')->assertOk()->assertJsonStructure(['sessions', 'current_personal_access_token_id']);
    }
}
