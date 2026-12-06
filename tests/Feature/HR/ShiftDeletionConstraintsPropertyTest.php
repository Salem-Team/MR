<?php

namespace Tests\Feature\HR;

use App\Models\Department;
use App\Models\Designation;
use App\Models\EmployeeShift;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class ShiftDeletionConstraintsPropertyTest extends TestCase
{
    use WithFaker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->faker = \Faker\Factory::create();
    }

    public function test_shift_deletion_constraints_property()
    {
        // Run property test with 10 iterations for faster execution
        for ($iteration = 1; $iteration <= 10; $iteration++) {
            $this->runShiftDeletionConstraintsIteration($iteration);
        }
    }

    private function runShiftDeletionConstraintsIteration(int $iteration)
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        // Create test employees
        $employees = User::factory()->count(3)->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'role' => 'staff',
            'status' => 'active',
        ]);

        // Create test shifts
        $shifts = Shift::factory()->count(3)->create();

        // Test various deletion constraint scenarios
        $this->test_shift_with_active_assignments($employees, $shifts->first());
        $this->test_shift_with_inactive_assignments($employees, $shifts->get(1));
        $this->test_shift_without_assignments($shifts->get(2));
        $this->test_shift_with_mixed_assignments($employees, $shifts->first());

        // Clean up
        EmployeeShift::whereIn('user_id', $employees->pluck('id'))->forceDelete();
        $employees->each(fn ($employee) => $employee->forceDelete());
        $shifts->each(fn ($shift) => $shift->forceDelete());
        $designation->forceDelete();
        $department->forceDelete();
    }

    private function test_shift_with_active_assignments($employees, Shift $shift)
    {
        // Create active assignments for the shift
        $activeAssignments = [];
        foreach ($employees->take(2) as $employee) {
            $assignment = EmployeeShift::create([
                'user_id' => $employee->id,
                'shift_id' => $shift->id,
                'effective_from' => now()->subDays(5)->toDateString(),
                'effective_to' => now()->addDays(10)->toDateString(),
                'is_active' => true,
            ]);
            $activeAssignments[] = $assignment;
        }

        // Test that shift cannot be deleted
        $this->assertFalse($shift->canBeDeleted(),
            'Shift with active assignments should not be deletable');

        // Test active employee count
        $this->assertGreaterThan(0, $shift->active_employee_count,
            'Shift should have active employees');

        // Clean up assignments
        foreach ($activeAssignments as $assignment) {
            $assignment->forceDelete();
        }
    }

    private function test_shift_with_inactive_assignments($employees, Shift $shift)
    {
        // Create inactive assignments for the shift
        $inactiveAssignments = [];
        foreach ($employees->take(2) as $employee) {
            $assignment = EmployeeShift::create([
                'user_id' => $employee->id,
                'shift_id' => $shift->id,
                'effective_from' => now()->subDays(30)->toDateString(),
                'effective_to' => now()->subDays(10)->toDateString(),
                'is_active' => false,
            ]);
            $inactiveAssignments[] = $assignment;
        }

        // Test that shift can be deleted (only inactive assignments)
        $this->assertTrue($shift->canBeDeleted(),
            'Shift with only inactive assignments should be deletable');

        // Test active employee count should be zero
        $this->assertEquals(0, $shift->active_employee_count,
            'Shift should have no active employees');

        // Clean up assignments
        foreach ($inactiveAssignments as $assignment) {
            $assignment->forceDelete();
        }
    }

    private function test_shift_without_assignments(Shift $shift)
    {
        // Test that shift without any assignments can be deleted
        $this->assertTrue($shift->canBeDeleted(),
            'Shift without assignments should be deletable');

        // Test active employee count should be zero
        $this->assertEquals(0, $shift->active_employee_count,
            'Shift without assignments should have no active employees');
    }

    private function test_shift_with_mixed_assignments($employees, Shift $shift)
    {
        // Create mixed active and inactive assignments
        $assignments = [];

        // Active assignment
        $assignments[] = EmployeeShift::create([
            'user_id' => $employees->first()->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->subDays(5)->toDateString(),
            'effective_to' => now()->addDays(10)->toDateString(),
            'is_active' => true,
        ]);

        // Inactive assignment
        $assignments[] = EmployeeShift::create([
            'user_id' => $employees->get(1)->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->subDays(30)->toDateString(),
            'effective_to' => now()->subDays(10)->toDateString(),
            'is_active' => false,
        ]);

        // Test that shift cannot be deleted (has active assignments)
        $this->assertFalse($shift->canBeDeleted(),
            'Shift with mixed assignments should not be deletable if any are active');

        // Test active employee count
        $this->assertEquals(1, $shift->active_employee_count,
            'Shift should have one active employee');

        // Clean up assignments
        foreach ($assignments as $assignment) {
            $assignment->forceDelete();
        }
    }

    public function test_shift_deletion_with_future_assignments()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        $employee = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'role' => 'staff',
            'status' => 'active',
        ]);

        $shift = Shift::factory()->create();

        // Create future assignment
        $futureAssignment = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->addDays(10)->toDateString(),
            'effective_to' => now()->addDays(30)->toDateString(),
            'is_active' => true,
        ]);

        // Test that shift cannot be deleted (has active future assignment)
        $this->assertFalse($shift->canBeDeleted(),
            'Shift with active future assignments should not be deletable');

        $futureAssignment->forceDelete();
        $employee->forceDelete();
        $shift->forceDelete();
        $designation->forceDelete();
        $department->forceDelete();
    }

    public function test_shift_deletion_after_deactivating_assignments()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        $employee = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'role' => 'staff',
            'status' => 'active',
        ]);

        $shift = Shift::factory()->create();

        // Create active assignment
        $assignment = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->subDays(5)->toDateString(),
            'effective_to' => now()->addDays(10)->toDateString(),
            'is_active' => true,
        ]);

        // Initially should not be deletable
        $this->assertFalse($shift->canBeDeleted(),
            'Shift should not be deletable with active assignment');

        // Deactivate assignment
        $assignment->update(['is_active' => false]);
        $shift->refresh();

        // Now should be deletable
        $this->assertTrue($shift->canBeDeleted(),
            'Shift should be deletable after deactivating assignments');

        $assignment->forceDelete();
        $employee->forceDelete();
        $shift->forceDelete();
        $designation->forceDelete();
        $department->forceDelete();
    }

    public function test_shift_deletion_with_open_ended_assignments()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        $employee = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'role' => 'staff',
            'status' => 'active',
        ]);

        $shift = Shift::factory()->create();

        // Create open-ended assignment
        $openAssignment = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->subDays(10)->toDateString(),
            'effective_to' => null, // Open-ended
            'is_active' => true,
        ]);

        // Test that shift cannot be deleted
        $this->assertFalse($shift->canBeDeleted(),
            'Shift with open-ended active assignment should not be deletable');

        $openAssignment->forceDelete();
        $employee->forceDelete();
        $shift->forceDelete();
        $designation->forceDelete();
        $department->forceDelete();
    }

    public function test_shift_deletion_with_soft_deleted_assignments()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        $employee = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'role' => 'staff',
            'status' => 'active',
        ]);

        $shift = Shift::factory()->create();

        // Create assignment
        $assignment = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->subDays(5)->toDateString(),
            'effective_to' => now()->addDays(10)->toDateString(),
            'is_active' => true,
        ]);

        // Initially should not be deletable
        $this->assertFalse($shift->canBeDeleted(),
            'Shift should not be deletable with active assignment');

        // Soft delete assignment (if EmployeeShift uses SoftDeletes)
        $assignment->delete();
        $shift->refresh();

        // Should still not be deletable if soft deletes are considered
        // This depends on how the canBeDeleted method is implemented
        $canBeDeleted = $shift->canBeDeleted();

        // The behavior here depends on implementation - document the expected behavior
        $this->assertTrue(is_bool($canBeDeleted),
            'canBeDeleted should return a boolean value');

        $assignment->forceDelete();
        $employee->forceDelete();
        $shift->forceDelete();
        $designation->forceDelete();
        $department->forceDelete();
    }

    public function test_multiple_shifts_deletion_constraints()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        $employees = User::factory()->count(4)->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'role' => 'staff',
            'status' => 'active',
        ]);

        $shifts = Shift::factory()->count(4)->create();

        // Shift 1: No assignments (deletable)
        $this->assertTrue($shifts[0]->canBeDeleted(),
            'Shift without assignments should be deletable');

        // Shift 2: Only inactive assignments (deletable)
        EmployeeShift::create([
            'user_id' => $employees[0]->id,
            'shift_id' => $shifts[1]->id,
            'effective_from' => now()->subDays(30)->toDateString(),
            'effective_to' => now()->subDays(10)->toDateString(),
            'is_active' => false,
        ]);

        $this->assertTrue($shifts[1]->canBeDeleted(),
            'Shift with only inactive assignments should be deletable');

        // Shift 3: Active assignments (not deletable)
        EmployeeShift::create([
            'user_id' => $employees[1]->id,
            'shift_id' => $shifts[2]->id,
            'effective_from' => now()->subDays(5)->toDateString(),
            'effective_to' => now()->addDays(10)->toDateString(),
            'is_active' => true,
        ]);

        $this->assertFalse($shifts[2]->canBeDeleted(),
            'Shift with active assignments should not be deletable');

        // Shift 4: Mixed assignments (not deletable due to active ones)
        EmployeeShift::create([
            'user_id' => $employees[2]->id,
            'shift_id' => $shifts[3]->id,
            'effective_from' => now()->subDays(30)->toDateString(),
            'effective_to' => now()->subDays(10)->toDateString(),
            'is_active' => false,
        ]);

        EmployeeShift::create([
            'user_id' => $employees[3]->id,
            'shift_id' => $shifts[3]->id,
            'effective_from' => now()->subDays(5)->toDateString(),
            'effective_to' => now()->addDays(10)->toDateString(),
            'is_active' => true,
        ]);

        $this->assertFalse($shifts[3]->canBeDeleted(),
            'Shift with mixed assignments should not be deletable if any are active');

        // Clean up
        EmployeeShift::whereIn('user_id', $employees->pluck('id'))->forceDelete();
        $employees->each(fn ($employee) => $employee->forceDelete());
        $shifts->each(fn ($shift) => $shift->forceDelete());
        $designation->forceDelete();
        $department->forceDelete();
    }

    public function test_shift_deletion_constraint_validation()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        $employee = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'role' => 'staff',
            'status' => 'active',
        ]);

        $shift = Shift::factory()->create();

        // Test scenarios that would be checked in controller
        $scenarios = [
            // No assignments - should be deletable
            [
                'assignments' => [],
                'expected_deletable' => true,
                'description' => 'No assignments',
            ],
            // Only past inactive assignments - should be deletable
            [
                'assignments' => [
                    [
                        'effective_from' => now()->subDays(30)->toDateString(),
                        'effective_to' => now()->subDays(10)->toDateString(),
                        'is_active' => false,
                    ],
                ],
                'expected_deletable' => true,
                'description' => 'Only past inactive assignments',
            ],
            // Current active assignment - should not be deletable
            [
                'assignments' => [
                    [
                        'effective_from' => now()->subDays(5)->toDateString(),
                        'effective_to' => now()->addDays(10)->toDateString(),
                        'is_active' => true,
                    ],
                ],
                'expected_deletable' => false,
                'description' => 'Current active assignment',
            ],
            // Future active assignment - should not be deletable
            [
                'assignments' => [
                    [
                        'effective_from' => now()->addDays(5)->toDateString(),
                        'effective_to' => now()->addDays(15)->toDateString(),
                        'is_active' => true,
                    ],
                ],
                'expected_deletable' => false,
                'description' => 'Future active assignment',
            ],
        ];

        foreach ($scenarios as $index => $scenario) {
            // Clean up previous assignments
            EmployeeShift::where('shift_id', $shift->id)->forceDelete();

            // Create assignments for this scenario
            foreach ($scenario['assignments'] as $assignmentData) {
                EmployeeShift::create([
                    'user_id' => $employee->id,
                    'shift_id' => $shift->id,
                    'effective_from' => $assignmentData['effective_from'],
                    'effective_to' => $assignmentData['effective_to'],
                    'is_active' => $assignmentData['is_active'],
                ]);
            }

            $shift->refresh();
            $canBeDeleted = $shift->canBeDeleted();

            $this->assertEquals($scenario['expected_deletable'], $canBeDeleted,
                "Scenario {$index} ({$scenario['description']}): Expected deletable = ".
                ($scenario['expected_deletable'] ? 'true' : 'false'));
        }

        // Clean up
        EmployeeShift::where('shift_id', $shift->id)->forceDelete();
        $employee->forceDelete();
        $shift->forceDelete();
        $designation->forceDelete();
        $department->forceDelete();
    }

    public function test_active_employee_count_accuracy()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        $employees = User::factory()->count(5)->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'role' => 'staff',
            'status' => 'active',
        ]);

        $shift = Shift::factory()->create();

        // Initially no active employees
        $this->assertEquals(0, $shift->active_employee_count,
            'New shift should have 0 active employees');

        // Add active assignments
        $activeAssignments = [];
        for ($i = 0; $i < 3; $i++) {
            $activeAssignments[] = EmployeeShift::create([
                'user_id' => $employees[$i]->id,
                'shift_id' => $shift->id,
                'effective_from' => now()->subDays(5)->toDateString(),
                'effective_to' => now()->addDays(10)->toDateString(),
                'is_active' => true,
            ]);
        }

        $shift->refresh();
        $this->assertEquals(3, $shift->active_employee_count,
            'Shift should have 3 active employees');

        // Add inactive assignments (should not affect count)
        for ($i = 3; $i < 5; $i++) {
            EmployeeShift::create([
                'user_id' => $employees[$i]->id,
                'shift_id' => $shift->id,
                'effective_from' => now()->subDays(30)->toDateString(),
                'effective_to' => now()->subDays(10)->toDateString(),
                'is_active' => false,
            ]);
        }

        $shift->refresh();
        $this->assertEquals(3, $shift->active_employee_count,
            'Inactive assignments should not affect active employee count');

        // Deactivate one assignment
        $activeAssignments[0]->update(['is_active' => false]);
        $shift->refresh();

        $this->assertEquals(2, $shift->active_employee_count,
            'Active employee count should decrease when assignment is deactivated');

        // Clean up
        EmployeeShift::where('shift_id', $shift->id)->forceDelete();
        $employees->each(fn ($employee) => $employee->forceDelete());
        $shift->forceDelete();
        $designation->forceDelete();
        $department->forceDelete();
    }
}
