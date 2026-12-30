<?php

namespace Tests\Feature\Api;

use App\Models\Client;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Verifies CRUD API for priority entities: projects, clients, tasks, contracts, branches, employees.
 * Endpoints: GET/POST /api/v1/{resource}, GET/PUT/PATCH/DELETE /api/v1/{resource}/{id}.
 */
class PriorityCrudApiTest extends TestCase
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
        $role = \App\Models\Role::where('slug', 'admin')->first();
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    #[Test]
    public function unauthenticated_requests_to_crud_apis_return_401(): void
    {
        $endpoints = [
            'GET' => ['/api/v1/projects', '/api/v1/clients', '/api/v1/tasks', '/api/v1/contracts', '/api/v1/branches', '/api/v1/employees'],
        ];
        foreach ($endpoints['GET'] as $url) {
            $response = $this->getJson($url);
            $response->assertStatus(401);
        }
    }

    #[Test]
    public function projects_api_index_returns_paginated_list(): void
    {
        $this->actingAs($this->adminUser(), 'sanctum');
        $response = $this->getJson('/api/v1/projects?per_page=5');
        $response->assertOk();
        $response->assertJsonStructure(['data', 'current_page', 'last_page', 'per_page', 'total']);
    }

    #[Test]
    public function projects_api_store_creates_and_returns_201(): void
    {
        $client = Client::create([
            'name' => 'API Test Client',
            'email' => 'api-test-client-'.uniqid().'@test.com',
            'status' => 'active',
        ]);
        $this->actingAs($this->adminUser(), 'sanctum');
        $response = $this->postJson('/api/v1/projects', [
            'name' => 'API Test Project',
            'code' => 'API-TEST-1',
            'client_id' => $client->id,
            'status' => 'planning',
            'start_date' => now()->format('Y-m-d'),
        ]);
        $response->assertStatus(201);
        $response->assertJsonPath('name', 'API Test Project');
        $this->assertDatabaseHas('projects', ['code' => 'API-TEST-1']);
    }

    #[Test]
    public function projects_api_show_update_destroy_work(): void
    {
        $client = Client::create(['name' => 'C', 'email' => 'c-'.uniqid().'@t.com', 'status' => 'active']);
        $project = Project::create([
            'name' => 'To Update',
            'code' => 'UPD-1',
            'client_id' => $client->id,
            'status' => 'planning',
            'start_date' => now()->subDays(10),
        ]);
        $this->actingAs($this->adminUser(), 'sanctum');

        $show = $this->getJson("/api/v1/projects/{$project->id}");
        $show->assertOk();
        $show->assertJsonPath('name', 'To Update');

        $update = $this->putJson("/api/v1/projects/{$project->id}", [
            'name' => 'Updated Name',
            'code' => $project->code,
            'client_id' => $project->client_id,
            'status' => $project->status,
            'start_date' => $project->start_date?->format('Y-m-d') ?? now()->format('Y-m-d'),
        ]);
        $update->assertOk();
        $update->assertJsonPath('name', 'Updated Name');

        $destroy = $this->deleteJson("/api/v1/projects/{$project->id}");
        $destroy->assertStatus(204);
        $this->assertSoftDeleted('projects', ['id' => $project->id]);
    }

    #[Test]
    public function clients_api_crud_works(): void
    {
        $this->actingAs($this->adminUser(), 'sanctum');

        $index = $this->getJson('/api/v1/clients?per_page=5');
        $index->assertOk();
        $index->assertJsonStructure(['data', 'current_page']);

        $store = $this->postJson('/api/v1/clients', [
            'name' => 'API Client',
            'email' => 'api-client@test.com',
            'phone' => '+201000000001', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'unit_finishing' => 'محارة', 'unit_area' => '150',
            'status' => 'active',
        ]);
        $store->assertStatus(201);
        $clientId = $store->json('id');

        $show = $this->getJson("/api/v1/clients/{$clientId}");
        $show->assertOk();

        $this->putJson("/api/v1/clients/{$clientId}", [
            'name' => 'API Client Updated',
            'email' => 'api-client@test.com',
            'phone' => '+201000000001', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'unit_finishing' => 'محارة', 'unit_area' => '150',
            'status' => 'active',
        ])->assertOk();

        $this->deleteJson("/api/v1/clients/{$clientId}")->assertStatus(204);
        $this->assertSoftDeleted('clients', ['id' => $clientId]);
    }

    #[Test]
    public function tasks_api_crud_works(): void
    {
        $client = Client::create(['name' => 'C', 'email' => 'c-'.uniqid().'@t.com', 'status' => 'active']);
        $project = Project::create([
            'name' => 'P',
            'code' => 'P-'.uniqid(),
            'client_id' => $client->id,
            'status' => 'planning',
            'start_date' => now()->subDays(5),
        ]);
        $this->actingAs($this->adminUser(), 'sanctum');

        $index = $this->getJson('/api/v1/tasks?per_page=5');
        $index->assertOk();

        $store = $this->postJson('/api/v1/tasks', [
            'name' => 'API Task',
            'project_id' => $project->id,
            'priority' => 'medium',
            'status' => 'todo',
        ]);
        $store->assertStatus(201);
        $taskId = $store->json('id');

        $this->getJson("/api/v1/tasks/{$taskId}")->assertOk();
        $this->putJson("/api/v1/tasks/{$taskId}", [
            'name' => 'API Task Updated',
            'project_id' => $project->id,
            'priority' => 'medium',
            'status' => 'in_progress',
        ])->assertOk();
        $this->deleteJson("/api/v1/tasks/{$taskId}")->assertStatus(204);
        $this->assertSoftDeleted('tasks', ['id' => $taskId]);
    }

    #[Test]
    public function contracts_api_crud_works(): void
    {
        $client = Client::create(['name' => 'C', 'email' => 'c-'.uniqid().'@t.com', 'status' => 'active']);
        $this->actingAs($this->adminUser(), 'sanctum');

        $index = $this->getJson('/api/v1/contracts?per_page=5');
        $index->assertOk();

        $store = $this->postJson('/api/v1/contracts', [
            'subject' => 'API Contract',
            'title' => 'API Contract Title',
            'client_id' => $client->id,
            'type' => 'service',
            'status' => 'draft',
        ]);
        $store->assertStatus(201);
        $contractId = $store->json('id');

        $this->getJson("/api/v1/contracts/{$contractId}")->assertOk();
        $this->putJson("/api/v1/contracts/{$contractId}", [
            'subject' => 'API Contract Updated',
            'title' => 'API Contract Title',
            'client_id' => $client->id,
            'type' => 'service',
            'value' => 1000, 'status' => 'active',
        ])->assertOk();
        $this->deleteJson("/api/v1/contracts/{$contractId}")->assertStatus(204);
        $this->assertSoftDeleted('contracts', ['id' => $contractId]);
    }

    #[Test]
    public function branches_api_crud_works(): void
    {
        $this->actingAs($this->adminUser(), 'sanctum');

        $index = $this->getJson('/api/v1/branches?per_page=5');
        $index->assertOk();

        $store = $this->postJson('/api/v1/branches', [
            'name' => 'API Branch',
            'code' => 'API-BR-'.substr(uniqid(), -4),
            'address' => 'Address',
            'is_active' => true,
        ]);
        $store->assertStatus(201);
        $branchId = $store->json('id');

        $this->getJson("/api/v1/branches/{$branchId}")->assertOk();
        $this->putJson("/api/v1/branches/{$branchId}", [
            'name' => 'API Branch Updated',
            'code' => 'API-BR',
            'address' => 'Address',
            'is_active' => true,
        ])->assertOk();
        $this->deleteJson("/api/v1/branches/{$branchId}")->assertStatus(204);
        $this->assertSoftDeleted('branches', ['id' => $branchId]);
    }

    #[Test]
    public function employees_api_index_and_show_work(): void
    {
        $employee = User::createTrusted([
            'name' => 'Emp',
            'email' => 'emp-'.uniqid().'@test.com',
            'password' => bcrypt('password'),
            'role' => 'employee',
            'status' => 'active',
        ]);
        $this->actingAs($this->adminUser(), 'sanctum');

        $index = $this->getJson('/api/v1/employees?per_page=5');
        $index->assertOk();

        $show = $this->getJson("/api/v1/employees/{$employee->id}");
        $show->assertOk();
    }

    #[Test]
    public function employees_api_index_invalid_per_page_returns_422(): void
    {
        $this->actingAs($this->adminUser(), 'sanctum');
        $this->getJson('/api/v1/employees?per_page=0')->assertStatus(422);
        $this->getJson('/api/v1/employees?per_page=101')->assertStatus(422);
    }

    #[Test]
    public function crud_api_index_rejects_invalid_per_page_with_422(): void
    {
        $this->actingAs($this->adminUser(), 'sanctum');
        $bases = [
            '/api/v1/branches',
            '/api/v1/tasks',
            '/api/v1/contracts',
            '/api/v1/clients',
            '/api/v1/projects',
        ];
        foreach ($bases as $base) {
            $this->getJson($base.'?per_page=-3')->assertStatus(422, $base);
            $this->getJson($base.'?per_page=0')->assertStatus(422, $base);
            $this->getJson($base.'?per_page=101')->assertStatus(422, $base);
        }
    }

    #[Test]
    public function branches_api_index_rejects_invalid_is_active_with_422(): void
    {
        $this->actingAs($this->adminUser(), 'sanctum');
        $this->getJson('/api/v1/branches?is_active=maybe')->assertStatus(422);
    }

    #[Test]
    public function branches_api_index_rejects_oversized_search_with_422(): void
    {
        $this->actingAs($this->adminUser(), 'sanctum');
        $this->getJson('/api/v1/branches?search='.str_repeat('a', 256))->assertStatus(422);
    }

    #[Test]
    public function crud_api_forbidden_returns_standard_envelope_when_missing_permission(): void
    {
        Cache::forget('app_permission_slugs');

        $role = Role::create([
            'name' => 'No API Access',
            'slug' => 'no-api-'.uniqid(),
            'is_system' => false,
            'is_active' => true,
        ]);
        $role->assignPermissions([]);

        $user = User::createTrusted([
            'name' => 'Locked Down User',
            'email' => 'locked-'.uniqid().'@test.com',
            'password' => bcrypt('password'),
            'role' => 'employee',
            'status' => 'active',
        ]);
        $user->syncRoles([$role->id]);

        $this->actingAs($user, 'sanctum');

        $response = $this->getJson('/api/v1/branches');
        $response->assertStatus(403);
        $response->assertJson([
            'success' => false,
            'code' => 'UNAUTHORIZED',
        ]);
    }
}
