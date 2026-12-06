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
 * v1 Projects & Tasks API: validation, types, missing fields (Sanctum + CRUD middleware).
 */
final class ApiProjectsTasksValidationHardeningTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function adminUser(): User
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $role = Role::where('slug', 'admin')->first();
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    #[Test]
    public function projects_store_rejects_missing_required_fields(): void
    {
        Sanctum::actingAs($this->adminUser());

        $response = $this->postJson('/api/v1/projects', []);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name', 'status', 'start_date']);
    }

    #[Test]
    public function projects_store_rejects_unknown_client_id(): void
    {
        Sanctum::actingAs($this->adminUser());

        $response = $this->postJson('/api/v1/projects', [
            'name' => 'P',
            'code' => 'P-'.uniqid(),
            'client_id' => 999999999,
            'status' => 'planning',
            'start_date' => now()->format('Y-m-d'),
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['client_id']);
    }

    #[Test]
    public function projects_store_rejects_invalid_status(): void
    {
        Sanctum::actingAs($this->adminUser());

        $client = Client::create([
            'name' => 'C',
            'email' => 'pval-'.uniqid().'@test.com',
            'status' => 'active',
        ]);

        $response = $this->postJson('/api/v1/projects', [
            'name' => 'Project',
            'code' => 'PV-'.substr(uniqid(), -6),
            'client_id' => $client->id,
            'status' => 'not-a-status',
            'start_date' => now()->format('Y-m-d'),
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['status']);
    }

    #[Test]
    public function projects_store_rejects_name_exceeding_max(): void
    {
        Sanctum::actingAs($this->adminUser());

        $client = Client::create([
            'name' => 'C2',
            'email' => 'pval2-'.uniqid().'@test.com',
            'status' => 'active',
        ]);

        $response = $this->postJson('/api/v1/projects', [
            'name' => str_repeat('ن', 256),
            'code' => 'PV2-'.substr(uniqid(), -6),
            'client_id' => $client->id,
            'status' => 'planning',
            'start_date' => now()->format('Y-m-d'),
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name']);
    }

    #[Test]
    public function tasks_store_rejects_missing_required_fields(): void
    {
        Sanctum::actingAs($this->adminUser());

        $response = $this->postJson('/api/v1/tasks', []);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name', 'project_id', 'priority', 'status']);
    }

    #[Test]
    public function tasks_store_rejects_nonexistent_project_id(): void
    {
        Sanctum::actingAs($this->adminUser());

        $response = $this->postJson('/api/v1/tasks', [
            'name' => 'T',
            'project_id' => 999999999,
            'priority' => 'medium',
            'status' => 'todo',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['project_id']);
    }

    #[Test]
    public function projects_index_rejects_invalid_per_page(): void
    {
        Sanctum::actingAs($this->adminUser());

        $this->getJson('/api/v1/projects?per_page=0')->assertStatus(422);
        $this->getJson('/api/v1/projects?per_page=500')->assertStatus(422);
    }

    #[Test]
    public function crm_dashboard_rejects_unauthenticated(): void
    {
        $this->getJson('/api/v1/crm/dashboard')->assertUnauthorized();
        $this->getJson('/api/crm/dashboard')->assertUnauthorized();
    }
}
