<?php

namespace Tests\Feature\HR;

use App\Models\Department;
use App\Models\Designation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class EmployeeStatusTransitionsPropertyTest extends TestCase
{
    use WithFaker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Obsolete vs Inertia+RBAC HR controllers; needs rewrite.');
        $this->faker = \Faker\Factory::create();
    }

    public function test_employee_status_transition_preservation_property()
    {
        // Run property test with 10 iterations for faster execution
        for ($iteration = 1; $iteration <= 10; $iteration++) {
            $this->runEmployeeStatusTransitionIteration($iteration);
        }
    }

    private function runEmployeeStatusTransitionIteration(int $iteration)
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        // Create active employee
        $employee = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'status' => 'active',
            'termination_date' => null,
            'role' => 'staff',
            'employment_type' => 'full-time',
        ]);

        // Test active to inactive transition (termination)
        $this->testTerminationTransition($employee);

        // Test inactive to active transition (reactivation)
        $this->testReactivationTransition($employee);

        // Test active to suspended transition
        $this->testSuspensionTransition($employee);

        // Test suspended to active transition
        $this->testUnsuspensionTransition($employee);

        // Test status preservation during other updates
        $this->testStatusPreservationDuringUpdates($employee);

        // Clean up
        $employee->forceDelete();
        $designation->forceDelete();
        $department->forceDelete();
    }

    private function test_termination_transition(User $employee)
    {
        $originalStatus = $employee->status;
        $terminationDate = now()->startOfDay(); // Use date only since it's cast as date

        // Simulate termination
        $employee->update([
            'status' => 'inactive',
            'termination_date' => $terminationDate,
        ]);

        $employee->refresh();

        // Verify status change
        $this->assertEquals('inactive', $employee->status,
            'Employee status should be updated to inactive after termination');

        // Verify termination date is set
        $this->assertNotNull($employee->termination_date,
            'Termination date should be set when employee is terminated');

        // Use date-only comparison since termination_date is cast as date
        $this->assertEquals(
            $terminationDate->format('Y-m-d'),
            $employee->termination_date->format('Y-m-d'),
            'Termination date should match the provided date'
        );

        // Verify employee is no longer active
        $this->assertFalse($employee->isActiveEmployee(),
            'Employee should not be considered active after termination');

        // Verify database persistence
        $this->assertDatabaseHas('users', [
            'id' => $employee->id,
            'status' => 'inactive',
        ]);

        $this->assertDatabaseMissing('users', [
            'id' => $employee->id,
            'termination_date' => null,
        ]);
    }

    private function test_reactivation_transition(User $employee)
    {
        // Ensure employee is terminated first
        $employee->update([
            'status' => 'inactive',
            'termination_date' => now(),
        ]);

        // Simulate reactivation
        $employee->update([
            'status' => 'active',
            'termination_date' => null,
        ]);

        $employee->refresh();

        // Verify status change
        $this->assertEquals('active', $employee->status,
            'Employee status should be updated to active after reactivation');

        // Verify termination date is cleared
        $this->assertNull($employee->termination_date,
            'Termination date should be cleared when employee is reactivated');

        // Verify employee is active again
        $this->assertTrue($employee->isActiveEmployee(),
            'Employee should be considered active after reactivation');

        // Verify database persistence
        $this->assertDatabaseHas('users', [
            'id' => $employee->id,
            'status' => 'active',
            'termination_date' => null,
        ]);
    }

    private function test_suspension_transition(User $employee)
    {
        // Ensure employee is active first
        $employee->update([
            'status' => 'active',
            'termination_date' => null,
        ]);

        $originalTerminationDate = $employee->termination_date;

        // Simulate suspension
        $employee->update([
            'status' => 'suspended',
        ]);

        $employee->refresh();

        // Verify status change
        $this->assertEquals('suspended', $employee->status,
            'Employee status should be updated to suspended');

        // Verify termination date is preserved (should remain null for suspension)
        $this->assertEquals($originalTerminationDate, $employee->termination_date,
            'Termination date should be preserved during suspension');

        // Verify employee is not active
        $this->assertFalse($employee->isActiveEmployee(),
            'Employee should not be considered active when suspended');

        // Verify database persistence
        $this->assertDatabaseHas('users', [
            'id' => $employee->id,
            'status' => 'suspended',
        ]);
    }

    private function test_unsuspension_transition(User $employee)
    {
        // Ensure employee is suspended first
        $employee->update([
            'status' => 'suspended',
        ]);

        // Simulate unsuspension (reactivation from suspension)
        $employee->update([
            'status' => 'active',
        ]);

        $employee->refresh();

        // Verify status change
        $this->assertEquals('active', $employee->status,
            'Employee status should be updated to active after unsuspension');

        // Verify employee is active again
        $this->assertTrue($employee->isActiveEmployee(),
            'Employee should be considered active after unsuspension');

        // Verify database persistence
        $this->assertDatabaseHas('users', [
            'id' => $employee->id,
            'status' => 'active',
        ]);
    }

    private function test_status_preservation_during_updates(User $employee)
    {
        // Set employee to active status
        $employee->update(['status' => 'active']);
        $originalStatus = $employee->status;

        // Update other fields without changing status
        $employee->update([
            'name' => 'Updated Name',
            'phone' => '1234567890',
            'address' => 'Updated Address',
        ]);

        $employee->refresh();

        // Verify status is preserved
        $this->assertEquals($originalStatus, $employee->status,
            'Employee status should be preserved when updating other fields');

        // Verify database persistence
        $this->assertDatabaseHas('users', [
            'id' => $employee->id,
            'status' => $originalStatus,
            'name' => 'Updated Name',
        ]);
    }

    public function test_valid_status_transitions()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        $validTransitions = [
            'active' => ['inactive', 'suspended'],
            'inactive' => ['active'],
            'suspended' => ['active'],
        ];

        foreach ($validTransitions as $fromStatus => $toStatuses) {
            foreach ($toStatuses as $toStatus) {
                $employee = User::factory()->create([
                    'department_id' => $department->id,
                    'designation_id' => $designation->id,
                    'status' => $fromStatus,
                    'role' => 'staff',
                    'employment_type' => 'full-time',
                ]);

                // Perform transition
                $employee->update(['status' => $toStatus]);
                $employee->refresh();

                // Verify transition
                $this->assertEquals($toStatus, $employee->status,
                    "Should be able to transition from {$fromStatus} to {$toStatus}");

                $employee->forceDelete();
            }
        }

        $department->forceDelete();
        $designation->forceDelete();
    }

    public function test_termination_date_handling()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        $employee = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'status' => 'active',
            'termination_date' => null,
            'role' => 'staff',
            'employment_type' => 'full-time',
        ]);

        // Test termination with specific date
        $terminationDate = Carbon::parse('2024-12-31');
        $employee->update([
            'status' => 'inactive',
            'termination_date' => $terminationDate,
        ]);

        $employee->refresh();

        $this->assertEquals('inactive', $employee->status);
        $this->assertEquals(
            $terminationDate->format('Y-m-d'),
            $employee->termination_date->format('Y-m-d')
        );

        // Test reactivation clears termination date
        $employee->update([
            'status' => 'active',
            'termination_date' => null,
        ]);

        $employee->refresh();

        $this->assertEquals('active', $employee->status);
        $this->assertNull($employee->termination_date);

        $employee->forceDelete();
        $department->forceDelete();
        $designation->forceDelete();
    }

    public function test_status_transition_with_concurrent_updates()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        $employee = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'status' => 'active',
            'role' => 'staff',
            'employment_type' => 'full-time',
        ]);

        // Simulate concurrent update with status change
        $employee->update([
            'status' => 'inactive',
            'termination_date' => now(),
            'name' => 'Updated Name During Termination',
            'phone' => '9876543210',
        ]);

        $employee->refresh();

        // Verify all updates are applied correctly
        $this->assertEquals('inactive', $employee->status);
        $this->assertNotNull($employee->termination_date);
        $this->assertEquals('Updated Name During Termination', $employee->name);
        $this->assertEquals('9876543210', $employee->phone);

        $employee->forceDelete();
        $department->forceDelete();
        $designation->forceDelete();
    }

    public function test_status_consistency_across_operations()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        $employee = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'status' => 'active',
            'role' => 'staff',
            'employment_type' => 'full-time',
        ]);

        // Perform multiple status changes
        $statusSequence = ['suspended', 'active', 'inactive', 'active'];

        foreach ($statusSequence as $status) {
            $employee->update([
                'status' => $status,
                'termination_date' => $status === 'inactive' ? now() : null,
            ]);

            $employee->refresh();

            $this->assertEquals($status, $employee->status,
                "Status should be consistently updated to {$status}");

            // Verify database consistency
            $this->assertDatabaseHas('users', [
                'id' => $employee->id,
                'status' => $status,
            ]);
        }

        $employee->forceDelete();
        $department->forceDelete();
        $designation->forceDelete();
    }

    public function test_is_active_employee_method_consistency()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        $statuses = ['active', 'inactive', 'suspended'];

        foreach ($statuses as $status) {
            $employee = User::factory()->create([
                'department_id' => $department->id,
                'designation_id' => $designation->id,
                'status' => $status,
                'role' => 'staff',
                'employment_type' => 'full-time',
            ]);

            $expectedActive = ($status === 'active');

            $this->assertEquals($expectedActive, $employee->isActiveEmployee(),
                "isActiveEmployee() should return {$expectedActive} for status {$status}");

            $employee->forceDelete();
        }

        $department->forceDelete();
        $designation->forceDelete();
    }
}
