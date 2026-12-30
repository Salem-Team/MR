<?php

namespace Tests\Feature\HR;

use App\Models\Department;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class DepartmentPropertyTest extends TestCase
{
    use WithFaker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->faker = \Faker\Factory::create();
    }

    public function test_department_code_uniqueness_property()
    {
        // Run property test with 10 iterations for faster execution
        for ($iteration = 1; $iteration <= 10; $iteration++) {
            $this->runDepartmentCodeUniquenessIteration($iteration);
        }
    }

    private function runDepartmentCodeUniquenessIteration(int $iteration)
    {
        // Generate a unique code for this iteration
        $uniqueCode = 'TEST'.$iteration.'_'.$this->faker->randomNumber(4);

        // Create a department with a specific code
        $existingDepartment = Department::factory()->create([
            'code' => $uniqueCode,
            'name' => 'Test Department '.$iteration,
        ]);

        // Verify the department was created successfully
        $this->assertDatabaseHas('departments', [
            'code' => $uniqueCode,
            'name' => 'Test Department '.$iteration,
        ]);

        // Attempt to create another department with the same code
        $duplicateCreated = false;
        try {
            \Illuminate\Support\Facades\DB::transaction(fn () => Department::factory()->create([
                'code' => $uniqueCode, // Same code as existing department
                'name' => 'Duplicate Test Department '.$iteration,
            ]));
            $duplicateCreated = true;
        } catch (QueryException $e) {
            // Expected behavior - unique constraint violation
            $this->assertInstanceOf(\Illuminate\Database\UniqueConstraintViolationException::class, $e);
        }

        // Assert that duplicate was not created
        $this->assertFalse($duplicateCreated, 'Department with duplicate code should not be created');

        // Verify only one department exists with this code
        $this->assertEquals(1, Department::where('code', $uniqueCode)->count());

        // Clean up for next iteration
        $existingDepartment->forceDelete();
    }

    public function test_different_department_codes_can_be_created()
    {
        $codes = ['DEPT1', 'DEPT2', 'DEPT3', 'SALES', 'HR', 'IT'];

        foreach ($codes as $code) {
            $department = Department::factory()->create(['code' => $code]);
            $this->assertDatabaseHas('departments', ['code' => $code]);
        }

        // Verify all departments were created
        $this->assertEquals(count($codes), Department::count());
    }

    public function test_department_model_enforces_code_uniqueness()
    {
        // Create first department
        $dept1 = Department::factory()->create(['code' => 'UNIQUE']);

        // Attempt to create second department with same code
        $this->expectException(QueryException::class);
        Department::factory()->create(['code' => 'UNIQUE']);
    }

    public function test_soft_deleted_departments_maintain_unique_constraint()
    {
        // Create and soft delete a department
        $department = Department::factory()->create(['code' => 'UNIQUE_CODE']);
        $department->delete(); // Soft delete

        // Should NOT be able to create new department with same code
        $this->expectException(QueryException::class);
        Department::factory()->create(['code' => 'UNIQUE_CODE']);
    }
}
