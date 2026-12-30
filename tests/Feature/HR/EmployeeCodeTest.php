<?php

namespace Tests\Feature\HR;

use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class EmployeeCodeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Gate::before(fn () => true);
        $this->actingAs(User::factory()->create(['role' => 'Super Admin', 'status' => 'active']), 'web');
    }

    public function test_employee_gets_an_automatic_code_and_client_gets_none(): void
    {
        $data = ['name' => 'Ali', 'password' => 'x'];

        $employee = User::createTrusted($data + ['email' => 'e@example.com', 'role' => 'employee']);
        $client = User::createTrusted($data + ['email' => 'c@example.com', 'role' => 'client']);

        $this->assertMatchesRegularExpression('/^EMP\d{4}$/', $employee->employee_code);
        $this->assertNull($client->fresh()->employee_code);
    }

    public function test_employee_code_input_is_ignored_on_create_and_update(): void
    {
        Role::firstOrCreate(['slug' => 'employee'], ['name' => 'employee', 'is_active' => true]);
        $payload = [
            'name' => 'Mona', 'email' => 'mona@example.com', 'password' => 'password123', 'role' => 'employee', 'status' => 'active',
            'phone' => '01000000000', 'date_of_birth' => '1990-01-01', 'experience_years' => 3, 'marital_status' => 'married', 'gender' => 'female',
        ];

        $this->post('/hr/employees', $payload + ['employee_code' => 'HACK1'])->assertSessionHasNoErrors();
        $employee = User::where('email', 'mona@example.com')->firstOrFail();
        $code = $employee->employee_code;
        $this->assertMatchesRegularExpression('/^EMP\d{4}$/', $code);

        foreach (['HACK2', ''] as $input) {
            $this->put("/hr/employees/{$employee->id}", ['employee_code' => $input] + $payload)
                ->assertSessionHasNoErrors();
            $this->assertSame($code, $employee->fresh()->employee_code);
        }
    }

    public function test_department_code_input_is_ignored_on_create_and_update(): void
    {
        $this->post('/hr/departments', ['name' => 'Finance', 'code' => 'HACK', 'is_active' => true])
            ->assertSessionHasNoErrors();
        $department = Department::where('name', 'Finance')->firstOrFail();
        $code = $department->code;
        $this->assertStringStartsWith('DEP-', $code);

        $this->put("/hr/departments/{$department->id}", ['name' => 'Money', 'code' => 'HACK', 'is_active' => true])
            ->assertSessionHasNoErrors();
        $this->assertSame(['Money', $code], [$department->fresh()->name, $department->fresh()->code]);
    }

    public function test_migration_backfills_missing_codes_but_not_clients(): void
    {
        $employee = User::factory()->create(['role' => 'employee']);
        $client = User::factory()->create(['role' => 'client']);
        User::whereKey([$employee->id, $client->id])->update(['employee_code' => null]);
        $employee->delete();

        (require database_path('migrations/2026_12_30_400000_backfill_employee_codes.php'))->up();

        $this->assertNotEmpty(User::withTrashed()->find($employee->id)->employee_code);
        $this->assertNull($client->fresh()->employee_code);
    }
}
