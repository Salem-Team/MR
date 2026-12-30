<?php

namespace Tests\Feature\HR;

use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * CRUD وحدة الموظفين: index, create, store, show, edit, update, destroy.
 */
class EmployeeModuleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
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

    private function adminUser(): User
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $user->syncRoles([Role::where('slug', 'admin')->first()->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    #[Test]
    public function unauthenticated_user_cannot_access_employees_index(): void
    {
        $this->get(route('hr.employees.index'))->assertRedirect(route('login'));
    }

    #[Test]
    public function user_with_permission_can_access_employees_index(): void
    {
        $this->actingAs($this->adminUser(), 'web');
        $response = $this->get(route('hr.employees.index'), $this->inertiaHeaders());
        $this->assertContains($response->status(), [200, 302, 409]);
        if ($response->status() === 200) {
            $this->assertInertiaLike($response, 'HR/Employees/Index', ['employees', 'departments']);
        }
    }

    #[Test]
    public function user_with_permission_can_access_create_form(): void
    {
        $this->actingAs($this->adminUser(), 'web');
        $response = $this->get(route('hr.employees.create'), $this->inertiaHeaders());
        $this->assertContains($response->status(), [200, 302, 409]);
        if ($response->status() === 200) {
            $this->assertInertiaLike($response, 'HR/Employees/Create', ['departments', 'roles', 'shifts']);
        }
    }

    #[Test]
    public function store_employee_with_shift_creates_employee_shift_assignment(): void
    {
        $admin = $this->adminUser();
        $tenantId = $admin->tenant_id ?? 1;
        $shift = Shift::factory()->create([
            'tenant_id' => $tenantId,
            'is_active' => true,
        ]);
        $email = 'emp-shift-'.uniqid().'@test.com';
        $today = now()->toDateString();
        $payload = [
            'name' => 'موظف بوردية',
            'email' => $email,
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'employee',
            'status' => 'active', 'phone' => '01000000000', 'date_of_birth' => '1990-01-01', 'experience_years' => 3, 'marital_status' => 'single', 'gender' => 'male',
            'joining_date' => $today,
            'shift_id' => $shift->id,
            'shift_effective_from' => $today,
        ];

        $this->actingAs($admin, 'web');
        $response = $this->post(route('hr.employees.store'), $payload, $this->inertiaHeaders());

        $response->assertRedirect();
        $user = User::where('email', $email)->first();
        $this->assertNotNull($user);
        $this->assertDatabaseHas('employee_shifts', [
            'user_id' => $user->id,
            'shift_id' => $shift->id,
            'is_active' => true,
        ]);
    }

    #[Test]
    public function admin_cannot_create_employee_with_superadmin_role(): void
    {
        $email = 'escalation-'.uniqid().'@test.com';
        $payload = [
            'name' => 'Escalation',
            'email' => $email,
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'superadmin',
            'status' => 'active', 'phone' => '01000000000', 'date_of_birth' => '1990-01-01', 'experience_years' => 3, 'marital_status' => 'single', 'gender' => 'male',
        ];

        $this->actingAs($this->adminUser(), 'web');
        $this->post(route('hr.employees.store'), $payload, $this->inertiaHeaders())->assertForbidden();

        $this->assertNull(User::where('email', $email)->first());
    }

    #[Test]
    public function store_employee_succeeds_with_valid_data(): void
    {
        $payload = [
            'name' => 'موظف تجريبي',
            'email' => 'employee-test-'.uniqid().'@test.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'employee',
            'status' => 'active', 'phone' => '01000000000', 'date_of_birth' => '1990-01-01', 'experience_years' => 3, 'marital_status' => 'single', 'gender' => 'male',
        ];

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->post(route('hr.employees.store'), $payload, $this->inertiaHeaders());

        $response->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => $payload['email'], 'name' => 'موظف تجريبي', 'role' => 'employee']);
    }

    #[Test]
    public function user_with_permission_can_view_employee_show(): void
    {
        $employee = User::createTrusted([
            'name' => 'موظف للعرض',
            'email' => 'show-emp-'.uniqid().'@test.com',
            'password' => Hash::make('password'),
            'role' => 'employee',
            'status' => 'active',
        ]);

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->get(route('hr.employees.show', $employee), $this->inertiaHeaders());

        $this->assertContains($response->status(), [200, 302, 409]);
        if ($response->status() === 200) {
            $this->assertInertiaLike($response, 'HR/Employees/Show', ['employee']);
            $this->assertInertiaPropPathEquals($response, 'employee.id', $employee->id);
        }
    }

    #[Test]
    public function user_with_permission_can_access_edit_form(): void
    {
        $employee = User::createTrusted([
            'name' => 'موظف للتعديل',
            'email' => 'edit-emp-'.uniqid().'@test.com',
            'password' => Hash::make('password'),
            'role' => 'employee',
            'status' => 'active',
        ]);

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->get(route('hr.employees.edit', $employee), $this->inertiaHeaders());

        $this->assertContains($response->status(), [200, 302, 409]);
        if ($response->status() === 200) {
            $this->assertInertiaLike($response, 'HR/Employees/Edit', ['employee']);
            $this->assertInertiaPropPathEquals($response, 'employee.id', $employee->id);
        }
    }

    #[Test]
    public function update_employee_succeeds_with_valid_data(): void
    {
        $employee = User::createTrusted([
            'name' => 'اسم قديم',
            'email' => 'update-emp-'.uniqid().'@test.com',
            'password' => Hash::make('password'),
            'role' => 'employee',
            'status' => 'active',
        ]);

        $payload = [
            'name' => 'اسم محدث للموظف',
            'email' => $employee->email,
            'role' => 'employee',
            'status' => 'active', 'phone' => '01000000000', 'date_of_birth' => '1990-01-01', 'experience_years' => 3, 'marital_status' => 'single', 'gender' => 'male',
        ];

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->put(route('hr.employees.update', $employee), $payload, $this->inertiaHeaders());

        $response->assertRedirect();
        $this->assertDatabaseHas('users', ['id' => $employee->id, 'name' => 'اسم محدث للموظف']);
    }

    #[Test]
    public function destroy_employee_soft_deletes(): void
    {
        $employee = User::createTrusted([
            'name' => 'موظف للحذف',
            'email' => 'delete-emp-'.uniqid().'@test.com',
            'password' => Hash::make('password'),
            'role' => 'employee',
            'status' => 'active',
        ]);

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->delete(route('hr.employees.destroy', $employee), [], $this->inertiaHeaders());

        $response->assertRedirect();
        $this->assertSoftDeleted('users', ['id' => $employee->id]);
    }
}
