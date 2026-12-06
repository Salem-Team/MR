<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Strict validation: oversized fields, invalid enums, bad types on v1 CRUD APIs.
 */
final class ApiCrudValidationHardeningTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function adminWithClientPermissions(): User
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $role = Role::where('slug', 'admin')->first();
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    #[Test]
    public function clients_store_rejects_name_longer_than_255(): void
    {
        Sanctum::actingAs($this->adminWithClientPermissions());

        $response = $this->postJson('/api/v1/clients', [
            'name' => str_repeat('ن', 256),
            'email' => 'long-name-'.uniqid().'@test.com',
            'status' => 'active',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name']);
    }

    #[Test]
    public function clients_store_rejects_invalid_status_enum(): void
    {
        Sanctum::actingAs($this->adminWithClientPermissions());

        $response = $this->postJson('/api/v1/clients', [
            'name' => 'Valid Name',
            'email' => 'enum-'.uniqid().'@test.com',
            'status' => 'not-a-real-status',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['status']);
    }

    #[Test]
    public function clients_update_rejects_invalid_email_type(): void
    {
        Sanctum::actingAs($this->adminWithClientPermissions());

        $client = Client::create([
            'name' => 'Email Type Test',
            'email' => 'email-type-'.uniqid().'@test.com',
            'status' => 'active',
        ]);

        $response = $this->putJson("/api/v1/clients/{$client->id}", [
            'name' => $client->name,
            'email' => 'not-an-email',
            'status' => 'active',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['email']);
    }

    #[Test]
    public function auth_register_rejects_invalid_email_without_crashing(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'username' => 'X',
            'email' => 'bad-email',
            'password' => 'Password1aa',
        ]);

        $response->assertStatus(422);
        $response->assertJsonStructure(['errors']);
    }

    #[Test]
    public function clients_store_rejects_oversized_notes(): void
    {
        Sanctum::actingAs($this->adminWithClientPermissions());

        $response = $this->postJson('/api/v1/clients', [
            'name' => 'Notes Size',
            'email' => 'notes-size-'.uniqid().'@test.com',
            'status' => 'active',
            'notes' => str_repeat('n', 5001),
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['notes']);
    }
}
