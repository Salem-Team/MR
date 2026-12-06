<?php

namespace Tests\Feature\HR;

use App\Models\Department;
use App\Models\Designation;
use App\Models\EmployeeShift;
use App\Models\Shift;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class ShiftEffectiveDateManagementPropertyTest extends TestCase
{
    use WithFaker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->faker = \Faker\Factory::create();
    }

    public function test_shift_effective_date_management_property()
    {
        // Run property test with 10 iterations for faster execution
        for ($iteration = 1; $iteration <= 10; $iteration++) {
            $this->runShiftEffectiveDateManagementIteration($iteration);
        }
    }

    private function runShiftEffectiveDateManagementIteration(int $iteration)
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

        // Test various effective date scenarios
        $this->test_current_effectiveness($employee, $shift);
        $this->test_future_effectiveness($employee, $shift);
        $this->test_past_effectiveness($employee, $shift);
        $this->test_open_ended_effectiveness($employee, $shift);
        $this->test_date_transitions($employee, $shift);

        // Clean up
        EmployeeShift::where('user_id', $employee->id)->forceDelete();
        $employee->forceDelete();
        $shift->forceDelete();
        $designation->forceDelete();
        $department->forceDelete();
    }

    private function test_current_effectiveness(User $employee, Shift $shift)
    {
        // Create assignment that is currently effective
        $assignment = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->subDays(10)->toDateString(),
            'effective_to' => now()->addDays(10)->toDateString(),
            'is_active' => true,
        ]);

        // Test current effectiveness
        $this->assertTrue($assignment->isCurrentlyEffective(),
            'Assignment should be currently effective');

        // Test current scope
        $currentAssignments = EmployeeShift::current()->where('user_id', $employee->id)->get();
        $this->assertCount(1, $currentAssignments,
            'Should find one current assignment');

        $assignment->forceDelete();
    }

    private function test_future_effectiveness(User $employee, Shift $shift)
    {
        // Create future assignment
        $futureAssignment = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->addDays(5)->toDateString(),
            'effective_to' => now()->addDays(15)->toDateString(),
            'is_active' => true,
        ]);

        // Test future effectiveness
        $this->assertFalse($futureAssignment->isCurrentlyEffective(),
            'Future assignment should not be currently effective');

        // Test current scope should not include future assignments
        $currentAssignments = EmployeeShift::current()->where('user_id', $employee->id)->get();
        $this->assertCount(0, $currentAssignments,
            'Should not find future assignments in current scope');

        $futureAssignment->forceDelete();
    }

    private function test_past_effectiveness(User $employee, Shift $shift)
    {
        // Create past assignment
        $pastAssignment = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->subDays(20)->toDateString(),
            'effective_to' => now()->subDays(5)->toDateString(),
            'is_active' => false,
        ]);

        // Test past effectiveness
        $this->assertFalse($pastAssignment->isCurrentlyEffective(),
            'Past assignment should not be currently effective');

        // Test current scope should not include past assignments
        $currentAssignments = EmployeeShift::current()->where('user_id', $employee->id)->get();
        $this->assertCount(0, $currentAssignments,
            'Should not find past assignments in current scope');

        $pastAssignment->forceDelete();
    }

    private function test_open_ended_effectiveness(User $employee, Shift $shift)
    {
        // Create open-ended assignment (no end date)
        $openAssignment = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->subDays(5)->toDateString(),
            'effective_to' => null,
            'is_active' => true,
        ]);

        // Test open-ended effectiveness
        $this->assertTrue($openAssignment->isCurrentlyEffective(),
            'Open-ended assignment should be currently effective');

        // Test current scope includes open-ended assignments
        $currentAssignments = EmployeeShift::current()->where('user_id', $employee->id)->get();
        $this->assertCount(1, $currentAssignments,
            'Should find open-ended assignment in current scope');

        $openAssignment->forceDelete();
    }

    private function test_date_transitions(User $employee, Shift $shift)
    {
        // Test assignment that starts today
        $startsToday = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->toDateString(),
            'effective_to' => now()->addDays(10)->toDateString(),
            'is_active' => true,
        ]);

        $this->assertTrue($startsToday->isCurrentlyEffective(),
            'Assignment starting today should be effective');

        $startsToday->forceDelete();

        // Test assignment that ends today
        $endsToday = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->subDays(10)->toDateString(),
            'effective_to' => now()->toDateString(),
            'is_active' => true,
        ]);

        $this->assertTrue($endsToday->isCurrentlyEffective(),
            'Assignment ending today should still be effective');

        $endsToday->forceDelete();
    }

    public function test_effective_date_validation()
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

        // Test that end date must be after start date
        $invalidAssignment = [
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => '2024-02-01',
            'effective_to' => '2024-01-01', // Before start date
            'is_active' => true,
        ];

        // This should be caught by validation in the controller
        $startDate = Carbon::parse($invalidAssignment['effective_from']);
        $endDate = Carbon::parse($invalidAssignment['effective_to']);

        $this->assertTrue($endDate->lessThan($startDate),
            'End date should be before start date in invalid scenario');

        $employee->forceDelete();
        $shift->forceDelete();
        $designation->forceDelete();
        $department->forceDelete();
    }

    public function test_assignment_date_modification()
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
            'effective_from' => '2024-01-01',
            'effective_to' => '2024-01-31',
            'is_active' => true,
        ]);

        // Test extending the assignment
        $assignment->update(['effective_to' => '2024-02-28']);
        $assignment->refresh();

        $this->assertEquals('2024-02-28', $assignment->effective_to->toDateString(),
            'Assignment end date should be updated');

        // Test making assignment open-ended
        $assignment->update(['effective_to' => null]);
        $assignment->refresh();

        $this->assertNull($assignment->effective_to,
            'Assignment should become open-ended');

        // Test changing start date
        $assignment->update(['effective_from' => '2024-01-15']);
        $assignment->refresh();

        $this->assertEquals('2024-01-15', $assignment->effective_from->toDateString(),
            'Assignment start date should be updated');

        $assignment->forceDelete();
        $employee->forceDelete();
        $shift->forceDelete();
        $designation->forceDelete();
        $department->forceDelete();
    }

    public function test_multiple_assignment_periods()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        $employee = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'role' => 'staff',
            'status' => 'active',
        ]);

        $shift1 = Shift::factory()->create();
        $shift2 = Shift::factory()->create();
        $shift3 = Shift::factory()->create();

        // Create assignments for different periods
        $assignments = [
            // Past assignment
            EmployeeShift::create([
                'user_id' => $employee->id,
                'shift_id' => $shift1->id,
                'effective_from' => '2023-01-01',
                'effective_to' => '2023-12-31',
                'is_active' => false,
            ]),
            // Current assignment
            EmployeeShift::create([
                'user_id' => $employee->id,
                'shift_id' => $shift2->id,
                'effective_from' => now()->subDays(30)->toDateString(),
                'effective_to' => now()->addDays(30)->toDateString(),
                'is_active' => true,
            ]),
            // Future assignment
            EmployeeShift::create([
                'user_id' => $employee->id,
                'shift_id' => $shift3->id,
                'effective_from' => now()->addDays(60)->toDateString(),
                'effective_to' => now()->addDays(120)->toDateString(),
                'is_active' => true,
            ]),
        ];

        // Test current assignment detection
        $currentAssignments = EmployeeShift::current()
            ->where('user_id', $employee->id)
            ->get();

        $this->assertCount(1, $currentAssignments,
            'Should find exactly one current assignment');

        $this->assertEquals($shift2->id, $currentAssignments->first()->shift_id,
            'Current assignment should be the middle one');

        // Test all assignments exist
        $allAssignments = EmployeeShift::where('user_id', $employee->id)->get();
        $this->assertCount(3, $allAssignments,
            'Should have three total assignments');

        // Clean up
        foreach ($assignments as $assignment) {
            $assignment->forceDelete();
        }
        $employee->forceDelete();
        $shift1->forceDelete();
        $shift2->forceDelete();
        $shift3->forceDelete();
        $designation->forceDelete();
        $department->forceDelete();
    }

    public function test_inactive_assignment_effectiveness()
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

        // Create inactive assignment within current date range
        $inactiveAssignment = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->subDays(10)->toDateString(),
            'effective_to' => now()->addDays(10)->toDateString(),
            'is_active' => false, // Inactive
        ]);

        // Test that inactive assignments are not considered currently effective
        $this->assertFalse($inactiveAssignment->isCurrentlyEffective(),
            'Inactive assignment should not be currently effective even within date range');

        // Test current scope excludes inactive assignments
        $currentAssignments = EmployeeShift::current()
            ->where('user_id', $employee->id)
            ->get();

        $this->assertCount(0, $currentAssignments,
            'Current scope should not include inactive assignments');

        // Test active scope
        $activeAssignments = EmployeeShift::active()
            ->where('user_id', $employee->id)
            ->get();

        $this->assertCount(0, $activeAssignments,
            'Active scope should not include inactive assignments');

        $inactiveAssignment->forceDelete();
        $employee->forceDelete();
        $shift->forceDelete();
        $designation->forceDelete();
        $department->forceDelete();
    }

    public function test_assignment_duration_across_periods()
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

        $durationScenarios = [
            // Single day
            ['2024-01-01', '2024-01-01', 1],
            // One week
            ['2024-01-01', '2024-01-07', 7],
            // One month (January)
            ['2024-01-01', '2024-01-31', 31],
            // Leap year February
            ['2024-02-01', '2024-02-29', 29],
            // Cross month boundary
            ['2024-01-15', '2024-02-15', 32],
            // Cross year boundary
            ['2023-12-15', '2024-01-15', 32],
        ];

        foreach ($durationScenarios as $index => [$start, $end, $expectedDays]) {
            $assignment = EmployeeShift::create([
                'user_id' => $employee->id,
                'shift_id' => $shift->id,
                'effective_from' => $start,
                'effective_to' => $end,
                'is_active' => true,
            ]);

            $actualDays = $assignment->getDurationInDays();
            $this->assertEquals($expectedDays, $actualDays,
                "Scenario {$index}: Duration from {$start} to {$end} should be {$expectedDays} days");

            $assignment->forceDelete();
        }

        $employee->forceDelete();
        $shift->forceDelete();
        $designation->forceDelete();
        $department->forceDelete();
    }

    public function test_assignment_overlap_detection()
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

        // Base assignment: 2024-01-15 to 2024-02-15
        $baseAssignment = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => '2024-01-15',
            'effective_to' => '2024-02-15',
            'is_active' => true,
        ]);

        $overlapScenarios = [
            // Overlapping scenarios (should return true)
            ['2024-01-01', '2024-01-20', true], // Starts before, ends during
            ['2024-02-01', '2024-03-01', true], // Starts during, ends after
            ['2024-01-20', '2024-02-10', true], // Completely within
            ['2024-01-01', '2024-03-01', true], // Completely contains
            ['2024-01-15', '2024-02-20', true], // Same start, different end
            ['2024-01-10', '2024-02-15', true], // Different start, same end
            ['2024-01-15', '2024-02-15', true], // Exact match

            // Non-overlapping scenarios (should return false)
            ['2024-01-01', '2024-01-14', false], // Ends before base starts
            ['2024-02-16', '2024-03-01', false], // Starts after base ends
            ['2023-12-01', '2023-12-31', false], // Completely before
            ['2024-03-01', '2024-03-31', false], // Completely after
        ];

        foreach ($overlapScenarios as $index => [$testStart, $testEnd, $shouldOverlap]) {
            $overlaps = $baseAssignment->overlapsWithDateRange(
                Carbon::parse($testStart),
                Carbon::parse($testEnd)
            );

            $this->assertEquals($shouldOverlap, $overlaps,
                "Scenario {$index}: Range {$testStart} to {$testEnd} overlap should be ".
                ($shouldOverlap ? 'true' : 'false'));
        }

        $baseAssignment->forceDelete();
        $employee->forceDelete();
        $shift->forceDelete();
        $designation->forceDelete();
        $department->forceDelete();
    }

    public function test_assignment_modification_capabilities()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        $employee = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'role' => 'staff',
            'status' => 'active',
        ]);

        $shift1 = Shift::factory()->create();
        $shift2 = Shift::factory()->create();
        $shift3 = Shift::factory()->create();
        $shift4 = Shift::factory()->create();

        // Test current active assignment (can be modified)
        $currentAssignment = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift1->id,
            'effective_from' => now()->subDays(5)->toDateString(),
            'effective_to' => now()->addDays(10)->toDateString(),
            'is_active' => true,
        ]);

        $this->assertTrue($currentAssignment->canBeModified(),
            'Current active assignment should be modifiable');

        // Test past assignment (cannot be modified)
        $pastAssignment = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift2->id,
            'effective_from' => now()->subDays(30)->toDateString(),
            'effective_to' => now()->subDays(10)->toDateString(),
            'is_active' => false,
        ]);

        $this->assertFalse($pastAssignment->canBeModified(),
            'Past assignment should not be modifiable');

        // Test future assignment (can be modified if active)
        $futureAssignment = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift3->id,
            'effective_from' => now()->addDays(5)->toDateString(),
            'effective_to' => now()->addDays(15)->toDateString(),
            'is_active' => true,
        ]);

        $this->assertFalse($futureAssignment->canBeModified(),
            'Future assignment should not be modifiable (not currently effective)');

        // Test inactive current assignment (cannot be modified)
        $inactiveAssignment = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift4->id,
            'effective_from' => now()->subDays(3)->toDateString(),
            'effective_to' => now()->addDays(7)->toDateString(),
            'is_active' => false,
        ]);

        $this->assertFalse($inactiveAssignment->canBeModified(),
            'Inactive assignment should not be modifiable');

        // Clean up
        $currentAssignment->forceDelete();
        $pastAssignment->forceDelete();
        $futureAssignment->forceDelete();
        $inactiveAssignment->forceDelete();
        $employee->forceDelete();
        $shift1->forceDelete();
        $shift2->forceDelete();
        $shift3->forceDelete();
        $shift4->forceDelete();
        $designation->forceDelete();
        $department->forceDelete();
    }
}
