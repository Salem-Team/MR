<?php

namespace Tests\Feature\HR;

use App\Models\Department;
use App\Models\Designation;
use App\Models\User;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class DesignationEmployeeCountPropertyTest extends TestCase
{
    use WithFaker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->faker = \Faker\Factory::create();
    }

    public function test_designation_employee_count_consistency_property()
    {
        // Run property test with 10 iterations for faster execution
        for ($iteration = 1; $iteration <= 10; $iteration++) {
            $this->runDesignationEmployeeCountConsistencyIteration($iteration);
        }
    }

    private function runDesignationEmployeeCountConsistencyIteration(int $iteration)
    {
        // Create a department for the users
        $department = Department::factory()->create();

        // Create a designation
        $designation = Designation::factory()->create([
            'name' => 'Test Designation '.$iteration,
            'employee_count' => 0,
        ]);

        // Initially, employee count should be 0
        $this->assertEquals(0, $designation->employee_count);
        $this->assertEquals(0, $designation->employees()->count());

        // Create random number of employees (1-5) and assign to this designation
        $employeeCount = $this->faker->numberBetween(1, 5);
        $employees = [];

        for ($i = 0; $i < $employeeCount; $i++) {
            $employee = User::factory()->create([
                'department_id' => $department->id,
                'designation_id' => $designation->id,
                'role' => 'staff',
                'employment_type' => 'full-time',
            ]);
            $employees[] = $employee;
        }

        // Update the employee count manually to test the consistency
        $designation->updateEmployeeCount();
        $designation->refresh();

        // Verify employee count is consistent
        $this->assertEquals($employeeCount, $designation->employee_count);
        $this->assertEquals($employeeCount, $designation->employees()->count());

        // Test removing an employee
        $employeeToRemove = array_pop($employees);
        $employeeToRemove->update(['designation_id' => null]);

        $designation->updateEmployeeCount();
        $designation->refresh();

        $this->assertEquals($employeeCount - 1, $designation->employee_count);
        $this->assertEquals($employeeCount - 1, $designation->employees()->count());

        // Test adding another employee
        $newEmployee = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'role' => 'staff',
            'employment_type' => 'full-time',
        ]);

        $designation->updateEmployeeCount();
        $designation->refresh();

        $this->assertEquals($employeeCount, $designation->employee_count);
        $this->assertEquals($employeeCount, $designation->employees()->count());

        // Clean up for next iteration
        foreach ($employees as $employee) {
            $employee->forceDelete();
        }
        $employeeToRemove->forceDelete();
        $newEmployee->forceDelete();
        $designation->forceDelete();
        $department->forceDelete();
    }

    public function test_employee_count_with_observer()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create(['employee_count' => 0]);

        // Create employee - observer should update count automatically
        $employee = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'role' => 'staff',
            'employment_type' => 'full-time',
        ]);

        $designation->refresh();
        $this->assertEquals(1, $designation->employee_count);

        // Update employee designation - observer should update both old and new counts
        $newDesignation = Designation::factory()->create(['employee_count' => 0]);

        $employee->update(['designation_id' => $newDesignation->id]);

        $designation->refresh();
        $newDesignation->refresh();

        $this->assertEquals(0, $designation->employee_count);
        $this->assertEquals(1, $newDesignation->employee_count);

        // Delete employee - observer should update count
        $employee->delete();

        $newDesignation->refresh();
        $this->assertEquals(0, $newDesignation->employee_count);

        // Restore employee - observer should update count
        $employee->restore();

        $newDesignation->refresh();
        $this->assertEquals(1, $newDesignation->employee_count);
    }

    public function test_multiple_designations_employee_count()
    {
        $department = Department::factory()->create();

        // Create multiple designations
        $designation1 = Designation::factory()->create(['name' => 'Designation 1', 'employee_count' => 0]);
        $designation2 = Designation::factory()->create(['name' => 'Designation 2', 'employee_count' => 0]);
        $designation3 = Designation::factory()->create(['name' => 'Designation 3', 'employee_count' => 0]);

        // Create employees and distribute them across designations
        $employees1 = [];
        $employees2 = [];
        $employees3 = [];

        for ($i = 0; $i < 3; $i++) {
            $employees1[] = User::factory()->create([
                'department_id' => $department->id,
                'designation_id' => $designation1->id,
                'role' => 'staff',
                'employment_type' => 'full-time',
            ]);

            $employees2[] = User::factory()->create([
                'department_id' => $department->id,
                'designation_id' => $designation2->id,
                'role' => 'staff',
                'employment_type' => 'full-time',
            ]);

            $employees3[] = User::factory()->create([
                'department_id' => $department->id,
                'designation_id' => $designation3->id,
                'role' => 'staff',
                'employment_type' => 'full-time',
            ]);
        }

        // Update all designation counts
        $designation1->updateEmployeeCount();
        $designation2->updateEmployeeCount();
        $designation3->updateEmployeeCount();

        $designation1->refresh();
        $designation2->refresh();
        $designation3->refresh();

        // Each designation should have 3 employees
        $this->assertEquals(3, $designation1->employee_count);
        $this->assertEquals(3, $designation2->employee_count);
        $this->assertEquals(3, $designation3->employee_count);

        // Move all employees from first designation to second
        foreach ($employees1 as $employee) {
            $employee->update(['designation_id' => $designation2->id]);
        }

        // Update counts manually
        $designation1->updateEmployeeCount();
        $designation2->updateEmployeeCount();
        $designation3->updateEmployeeCount();

        $designation1->refresh();
        $designation2->refresh();
        $designation3->refresh();

        // Verify new distribution
        $this->assertEquals(0, $designation1->employee_count);
        $this->assertEquals(6, $designation2->employee_count);
        $this->assertEquals(3, $designation3->employee_count);
    }

    public function test_employee_count_with_soft_deleted_employees()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create(['employee_count' => 0]);

        // Create employees
        $employees = [];
        for ($i = 0; $i < 3; $i++) {
            $employees[] = User::factory()->create([
                'department_id' => $department->id,
                'designation_id' => $designation->id,
                'role' => 'staff',
                'employment_type' => 'full-time',
            ]);
        }

        $designation->updateEmployeeCount();
        $designation->refresh();
        $this->assertEquals(3, $designation->employee_count);

        // Soft delete one employee
        $employees[0]->delete();

        $designation->updateEmployeeCount();
        $designation->refresh();
        $this->assertEquals(2, $designation->employee_count);

        // Restore the employee
        $employees[0]->restore();

        $designation->updateEmployeeCount();
        $designation->refresh();
        $this->assertEquals(3, $designation->employee_count);
    }

    public function test_manual_employee_count_update()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create(['employee_count' => 999]); // Wrong count

        // Create actual employees
        for ($i = 0; $i < 5; $i++) {
            User::factory()->create([
                'department_id' => $department->id,
                'designation_id' => $designation->id,
                'role' => 'staff',
                'employment_type' => 'full-time',
            ]);
        }

        // Count should still be wrong
        $this->assertEquals(999, $designation->employee_count);
        $this->assertEquals(5, $designation->employees()->count());

        // Update count manually
        $designation->updateEmployeeCount();
        $designation->refresh();

        // Now count should be correct
        $this->assertEquals(5, $designation->employee_count);
        $this->assertEquals(5, $designation->employees()->count());
    }
}
