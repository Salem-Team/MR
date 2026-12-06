<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * v1 contracts, branches, employees — validation & auth boundaries (extends PriorityCrudApiTest).
 */
final class ApiContractsBranchesEmployeesValidationTest extends TestCase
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
    public function contracts_store_requires_subject(): void
    {
        Sanctum::actingAs($this->adminUser());

        $response = $this->postJson('/api/v1/contracts', []);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['subject']);
    }

    #[Test]
    public function contracts_store_rejects_invalid_client_id(): void
    {
        Sanctum::actingAs($this->adminUser());

        $response = $this->postJson('/api/v1/contracts', [
            'subject' => 'API contract subject',
            'title' => 'Title',
            'client_id' => 999999999,
            'type' => 'service',
            'status' => 'draft',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['client_id']);
    }

    #[Test]
    public function contracts_index_rejects_invalid_per_page(): void
    {
        Sanctum::actingAs($this->adminUser());

        $this->getJson('/api/v1/contracts?per_page=0')->assertStatus(422);
        $this->getJson('/api/v1/contracts?per_page=200')->assertStatus(422);
    }

    #[Test]
    public function branches_store_requires_name(): void
    {
        Sanctum::actingAs($this->adminUser());

        $response = $this->postJson('/api/v1/branches', [
            'name' => '',
            'is_active' => true,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name']);
    }

    #[Test]
    public function branches_store_rejects_invalid_email(): void
    {
        Sanctum::actingAs($this->adminUser());

        $response = $this->postJson('/api/v1/branches', [
            'name' => 'Branch',
            'code' => 'BR-'.substr(uniqid(), -5),
            'email' => 'not-an-email',
            'is_active' => true,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['email']);
    }

    #[Test]
    public function employees_store_requires_core_fields(): void
    {
        Sanctum::actingAs($this->adminUser());

        $response = $this->postJson('/api/v1/employees', []);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    #[Test]
    public function employees_store_rejects_invalid_department_id(): void
    {
        Sanctum::actingAs($this->adminUser());

        $response = $this->postJson('/api/v1/employees', [
            'name' => 'Emp Test',
            'email' => 'emp-val-'.uniqid().'@test.com',
            'password' => 'Password1!',
            'department_id' => 999999999,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['department_id']);
    }

    #[Test]
    public function employees_index_rejects_invalid_department_filter(): void
    {
        Sanctum::actingAs($this->adminUser());

        $this->getJson('/api/v1/employees?department_id=999999999')->assertStatus(422);
    }
}
