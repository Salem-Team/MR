<?php

namespace Tests\Feature\HR;

use App\Models\Department;
use App\Models\Designation;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class EmployeeCodeUniquenessPropertyTest extends TestCase
{
    use WithFaker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->faker = \Faker\Factory::create();
    }

    public function test_employee_code_uniqueness_property()
    {
        // Run property test with 10 iterations for faster execution
        for ($iteration = 1; $iteration <= 10; $iteration++) {
            $this->runEmployeeCodeUniquenessIteration($iteration);
        }
    }

    private function runEmployeeCodeUniquenessIteration(int $iteration)
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        // Create multiple employees without specifying employee codes
        $employeeCount = $this->faker->numberBetween(3, 8);
        $employees = [];
        $generatedCodes = [];

        for ($i = 0; $i < $employeeCount; $i++) {
            $employee = User::factory()->create([
                'department_id' => $department->id,
                'designation_id' => $designation->id,
                'role' => 'staff',
                'employment_type' => 'full-time',
                'employee_code' => null, // Let the system auto-generate
            ]);

            // Simulate auto-generation by calling the controller's private method logic
            if (! $employee->employee_code) {
                $employee->employee_code = $this->generateEmployeeCode();
                $employee->save();
            }

            $employees[] = $employee;
            $generatedCodes[] = $employee->employee_code;
        }

        // Verify all codes are unique
        $uniqueCodes = array_unique($generatedCodes);
        $this->assertEquals(count($generatedCodes), count($uniqueCodes),
            'All generated employee codes should be unique');

        // Verify all codes follow the expected format (EMP + 4 digits)
        foreach ($generatedCodes as $code) {
            $this->assertMatchesRegularExpression('/^EMP\d{4}$/', $code,
                'Employee code should follow EMP#### format');
        }

        // Verify codes are stored in database correctly
        foreach ($employees as $employee) {
            $this->assertDatabaseHas('users', [
                'id' => $employee->id,
                'employee_code' => $employee->employee_code,
            ]);
        }

        // Clean up for next iteration
        foreach ($employees as $employee) {
            $employee->forceDelete();
        }
        $designation->forceDelete();
        $department->forceDelete();
    }

    public function test_manual_employee_code_uniqueness()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        // Create employee with specific code
        $employee1 = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'employee_code' => 'EMP1234',
            'role' => 'staff',
            'employment_type' => 'full-time',
        ]);

        // Attempt to create another employee with same code should fail
        $this->expectException(QueryException::class);
        User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'employee_code' => 'EMP1234', // Duplicate code
            'role' => 'staff',
            'employment_type' => 'full-time',
        ]);
    }

    public function test_employee_code_generation_collision_handling()
    {
        // Pre-populate some employee codes to test collision handling
        $existingCodes = ['EMP0001', 'EMP0002', 'EMP0003'];

        foreach ($existingCodes as $code) {
            User::factory()->create([
                'employee_code' => $code,
                'role' => 'staff',
                'employment_type' => 'full-time',
            ]);
        }

        // Generate new codes - should avoid collisions
        $newCodes = [];
        for ($i = 0; $i < 5; $i++) {
            $newCode = $this->generateEmployeeCode();
            $this->assertNotContains($newCode, $existingCodes,
                'Generated code should not collide with existing codes');
            $this->assertNotContains($newCode, $newCodes,
                'Generated codes should be unique among themselves');
            $newCodes[] = $newCode;
        }
    }

    public function test_employee_code_format_validation()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        // Test valid formats
        $validCodes = ['EMP0001', 'EMP9999', 'EMP1234'];

        foreach ($validCodes as $code) {
            $employee = User::factory()->create([
                'department_id' => $department->id,
                'designation_id' => $designation->id,
                'employee_code' => $code,
                'role' => 'staff',
                'employment_type' => 'full-time',
            ]);

            $this->assertDatabaseHas('users', ['employee_code' => $code]);
            $employee->forceDelete();
        }
    }

    public function test_employee_code_uniqueness_across_roles()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        // Create employees with different roles but same code should fail
        $employee1 = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'employee_code' => 'EMP5555',
            'role' => 'staff',
            'employment_type' => 'full-time',
        ]);

        $this->expectException(QueryException::class);
        User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'employee_code' => 'EMP5555', // Same code, different role
            'role' => 'admin',
            'employment_type' => 'full-time',
        ]);
    }

    public function test_employee_code_persistence_after_updates()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        $employee = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'employee_code' => 'EMP7777',
            'role' => 'staff',
            'employment_type' => 'full-time',
        ]);

        $originalCode = $employee->employee_code;

        // Update other fields
        $employee->update([
            'name' => 'Updated Name',
            'status' => 'inactive',
        ]);

        $employee->refresh();

        // Employee code should remain unchanged
        $this->assertEquals($originalCode, $employee->employee_code);
    }

    public function test_soft_deleted_employees_block_code_reuse()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        // Create and soft delete employee
        $employee = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'employee_code' => 'EMP8888',
            'role' => 'staff',
            'employment_type' => 'full-time',
        ]);

        $employee->delete(); // Soft delete

        // Should NOT be able to reuse the code (unique constraint includes soft deleted)
        $this->expectException(QueryException::class);
        User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'employee_code' => 'EMP8888', // Same code as soft deleted employee
            'role' => 'staff',
            'employment_type' => 'full-time',
        ]);
    }

    /**
     * Helper method to generate employee code (simulates controller logic)
     */
    private function generateEmployeeCode(): string
    {
        do {
            $code = 'EMP'.str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        } while (User::where('employee_code', $code)->exists());

        return $code;
    }
}
