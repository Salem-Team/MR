<?php

namespace Tests\Feature\HR;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Ensures Super Admin is recognized from role column variants and pivot, and can reach HR employees index.
 */
class SuperAdminEmployeesAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function inertiaHeaders(): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ];
    }

    #[Test]
    public function user_with_super_admin_spaced_role_column_passes_employees_gate_and_index(): void
    {
        $user = User::factory()->create([
            'email' => 'spaced-super-'.uniqid('', true).'@test.com',
            'role' => 'Super Admin',
            'status' => 'active',
        ]);

        $this->assertTrue($user->isSuperAdmin());
        $this->assertTrue($user->can('hr.employees.view'));

        $this->actingAs($user, 'web');
        $response = $this->get(route('hr.employees.index'), $this->inertiaHeaders());
        $response->assertOk();
        $this->assertInertiaLike($response, 'HR/Employees/Index', ['employees', 'departments']);
    }

    #[Test]
    public function user_with_only_superadmin_pivot_and_employee_column_still_superadmin(): void
    {
        $superRole = Role::query()->where('slug', 'superadmin')->firstOrFail();
        $user = User::factory()->create([
            'email' => 'pivot-super-'.uniqid('', true).'@test.com',
            'role' => 'employee',
            'status' => 'active',
        ]);
        $user->syncRoles([$superRole->id]);
        $user->clearPermissionSlugsCache();

        $fresh = User::query()->findOrFail($user->id);
        $this->assertTrue($fresh->isSuperAdmin());
        $this->assertTrue($fresh->can('hr.employees.view'));

        $this->actingAs($fresh, 'web');
        $response = $this->get(route('hr.employees.index'), $this->inertiaHeaders());
        $response->assertOk();
    }
}
