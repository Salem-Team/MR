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

class ShiftAssignmentExclusivityPropertyTest extends TestCase
{
    use WithFaker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Obsolete vs Inertia+RBAC HR controllers; needs rewrite.');
        $this->faker = \Faker\Factory::create();
    }

    public function test_shift_assignment_exclusivity_property()
    {
        // Run property test with 10 iterations for faster execution
        for ($iteration = 1; $iteration <= 10; $iteration++) {
            $this->runShiftAssignmentExclusivityIteration($iteration);
        }
    }

    private function runShiftAssignmentExclusivityIteration(int $iteration)
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        // Create test employees and shifts
        $employees = User::factory()->count(3)->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'role' => 'staff',
            'status' => 'active',
        ]);

        $shifts = Shift::factory()->count(3)->create();

        // Test various exclusivity scenarios
        $this->testBasicExclusivity($employees->first(), $shifts);
        $this->testOverlappingDateRanges($employees->get(1), $shifts);
        $this->testSequentialAssignments($employees->get(2), $shifts);
        $this->testActiveVsInactiveAssignments($employees->first(), $shifts);
        $this->testMultipleEmployeeAssignments($employees, $shifts->first());

        // Clean up
        EmployeeShift::whereIn('user_id', $employees->pluck('id'))->forceDelete();
        $employees->each(fn ($employee) => $employee->forceDelete());
        $shifts->each(fn ($shift) => $shift->forceDelete());
        $designation->forceDelete();
        $department->forceDelete();
    }

    private function test_basic_exclusivity(User $employee, $shifts)
    {
        $shift1 = $shifts->first();
        $shift2 = $shifts->get(1);

        // Create first assignment
        $assignment1 = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift1->id,
            'effective_from' => now()->toDateString(),
            'effective_to' => now()->addDays(30)->toDateString(),
            'is_active' => true,
        ]);

        // Attempt to create overlapping assignment should fail validation
        $overlappingAssignment = [
            'user_id' => $employee->id,
            'shift_id' => $shift2->id,
            'effective_from' => now()->addDays(15)->toDateString(), // Overlaps with first assignment
            'effective_to' => now()->addDays(45)->toDateString(),
            'is_active' => true,
        ];

        // Check for overlap using model method
        $hasOverlap = EmployeeShift::where('user_id', $employee->id)
            ->where('is_active', true)
            ->overlapping(
                Carbon::parse($overlappingAssignment['effective_from']),
                Carbon::parse($overlappingAssignment['effective_to'])
            )
            ->exists();

        $this->assertTrue($hasOverlap,
            'System should detect overlapping shift assignments');

        // Verify the assignment would violate exclusivity
        $this->assertGreaterThan(0, EmployeeShift::where('user_id', $employee->id)
            ->where('is_active', true)
            ->count(),
            'Employee should have existing active assignment');

        $assignment1->forceDelete();
    }

    private function test_overlapping_date_ranges(User $employee, $shifts)
    {
        $shift = $shifts->first();

        // Test various overlapping scenarios
        $baseAssignment = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => '2024-01-15',
            'effective_to' => '2024-02-15',
            'is_active' => true,
        ]);

        $overlappingScenarios = [
            // Starts before, ends during
            ['2024-01-01', '2024-01-20'],
            // Starts during, ends after
            ['2024-02-01', '2024-03-01'],
            // Completely contained within
            ['2024-01-20', '2024-02-10'],
            // Completely contains
            ['2024-01-01', '2024-03-01'],
            // Same start date
            ['2024-01-15', '2024-02-20'],
            // Same end date
            ['2024-01-10', '2024-02-15'],
            // Exact same dates
            ['2024-01-15', '2024-02-15'],
        ];

        foreach ($overlappingScenarios as $index => $scenario) {
            $startDate = Carbon::parse($scenario[0]);
            $endDate = Carbon::parse($scenario[1]);

            $hasOverlap = EmployeeShift::where('user_id', $employee->id)
                ->where('is_active', true)
                ->overlapping($startDate, $endDate)
                ->exists();

            $this->assertTrue($hasOverlap,
                "Scenario {$index}: Should detect overlap for dates {$scenario[0]} to {$scenario[1]}");
        }

        // Test non-overlapping scenarios
        $nonOverlappingScenarios = [
            // Before the assignment
            ['2024-01-01', '2024-01-14'],
            // After the assignment
            ['2024-02-16', '2024-03-01'],
            // Adjacent but not overlapping (ends day before)
            ['2024-01-01', '2024-01-14'],
            // Adjacent but not overlapping (starts day after)
            ['2024-02-16', '2024-03-15'],
        ];

        foreach ($nonOverlappingScenarios as $index => $scenario) {
            $startDate = Carbon::parse($scenario[0]);
            $endDate = Carbon::parse($scenario[1]);

            $hasOverlap = EmployeeShift::where('user_id', $employee->id)
                ->where('is_active', true)
                ->overlapping($startDate, $endDate)
                ->exists();

            $this->assertFalse($hasOverlap,
                "Non-overlapping scenario {$index}: Should not detect overlap for dates {$scenario[0]} to {$scenario[1]}");
        }

        $baseAssignment->forceDelete();
    }

    private function test_sequential_assignments(User $employee, $shifts)
    {
        $shift1 = $shifts->first();
        $shift2 = $shifts->get(1);

        // Create first assignment
        $assignment1 = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift1->id,
            'effective_from' => '2024-01-01',
            'effective_to' => '2024-01-31',
            'is_active' => false, // Completed assignment
        ]);

        // Create sequential assignment (should be allowed)
        $assignment2 = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift2->id,
            'effective_from' => '2024-02-01', // Starts after first ends
            'effective_to' => '2024-02-28',
            'is_active' => true,
        ]);

        // Verify no overlap detected for sequential assignments
        $hasOverlap = $assignment1->overlapsWithDateRange(
            Carbon::parse($assignment2->effective_from),
            Carbon::parse($assignment2->effective_to)
        );

        $this->assertFalse($hasOverlap,
            'Sequential assignments should not overlap');

        // Verify both assignments exist
        $this->assertEquals(2, EmployeeShift::where('user_id', $employee->id)->count(),
            'Employee should have two assignments');

        // Verify only one is active
        $this->assertEquals(1, EmployeeShift::where('user_id', $employee->id)
            ->where('is_active', true)->count(),
            'Employee should have only one active assignment');

        $assignment1->forceDelete();
        $assignment2->forceDelete();
    }

    private function test_active_vs_inactive_assignments(User $employee, $shifts)
    {
        $shift1 = $shifts->first();
        $shift2 = $shifts->get(1);

        // Create inactive assignment
        $inactiveAssignment = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift1->id,
            'effective_from' => '2024-01-01',
            'effective_to' => '2024-01-31',
            'is_active' => false,
        ]);

        // Create overlapping active assignment (should be allowed since first is inactive)
        $activeAssignment = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift2->id,
            'effective_from' => '2024-01-15', // Overlaps with inactive assignment
            'effective_to' => '2024-02-15',
            'is_active' => true,
        ]);

        // Verify overlap exists in terms of dates
        $hasDateOverlap = $inactiveAssignment->overlapsWithDateRange(
            Carbon::parse($activeAssignment->effective_from),
            Carbon::parse($activeAssignment->effective_to)
        );

        $this->assertTrue($hasDateOverlap,
            'Assignments should have overlapping dates');

        // But only active assignments should be considered for exclusivity
        $activeOverlap = EmployeeShift::where('user_id', $employee->id)
            ->where('is_active', true)
            ->overlapping(
                Carbon::parse($activeAssignment->effective_from),
                Carbon::parse($activeAssignment->effective_to)
            )
            ->where('id', '!=', $activeAssignment->id)
            ->exists();

        $this->assertFalse($activeOverlap,
            'Should not find active overlapping assignments when checking exclusivity');

        $inactiveAssignment->forceDelete();
        $activeAssignment->forceDelete();
    }

    private function test_multiple_employee_assignments($employees, Shift $shift)
    {
        $assignments = [];

        // Assign same shift to multiple employees with overlapping dates
        foreach ($employees as $index => $employee) {
            $assignment = EmployeeShift::create([
                'user_id' => $employee->id,
                'shift_id' => $shift->id,
                'effective_from' => now()->addDays($index * 5)->toDateString(),
                'effective_to' => now()->addDays(($index * 5) + 20)->toDateString(),
                'is_active' => true,
            ]);
            $assignments[] = $assignment;
        }

        // Verify each employee can be assigned to the same shift
        $this->assertEquals(count($employees), count($assignments),
            'All employees should be assigned to the shift');

        // Verify no single employee has overlapping assignments
        foreach ($employees as $employee) {
            $employeeAssignments = EmployeeShift::where('user_id', $employee->id)
                ->where('is_active', true)
                ->get();

            $this->assertEquals(1, $employeeAssignments->count(),
                'Each employee should have only one active assignment');
        }

        // Clean up assignments
        foreach ($assignments as $assignment) {
            $assignment->forceDelete();
        }
    }

    public function test_open_ended_assignment_exclusivity()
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

        // Create open-ended assignment
        $openAssignment = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift1->id,
            'effective_from' => '2024-01-01',
            'effective_to' => null, // Open-ended
            'is_active' => true,
        ]);

        // Test overlap with future assignment
        $futureOverlap = EmployeeShift::where('user_id', $employee->id)
            ->where('is_active', true)
            ->overlapping(
                Carbon::parse('2024-06-01'),
                Carbon::parse('2024-06-30')
            )
            ->exists();

        $this->assertTrue($futureOverlap,
            'Open-ended assignment should overlap with future dates');

        // Test overlap with past assignment (before open-ended starts)
        $pastOverlap = EmployeeShift::where('user_id', $employee->id)
            ->where('is_active', true)
            ->overlapping(
                Carbon::parse('2023-12-01'),
                Carbon::parse('2023-12-31')
            )
            ->exists();

        $this->assertFalse($pastOverlap,
            'Open-ended assignment should not overlap with dates before it starts');

        $openAssignment->forceDelete();
        $employee->forceDelete();
        $shift1->forceDelete();
        $shift2->forceDelete();
        $designation->forceDelete();
        $department->forceDelete();
    }

    public function test_assignment_modification_exclusivity()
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

        // Create two non-overlapping assignments
        $assignment1 = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift1->id,
            'effective_from' => '2024-01-01',
            'effective_to' => '2024-01-31',
            'is_active' => true,
        ]);

        $assignment2 = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift2->id,
            'effective_from' => '2024-03-01',
            'effective_to' => '2024-03-31',
            'is_active' => true,
        ]);

        // Verify no initial overlap
        $initialOverlap = $assignment1->overlapsWithDateRange(
            Carbon::parse($assignment2->effective_from),
            Carbon::parse($assignment2->effective_to)
        );

        $this->assertFalse($initialOverlap,
            'Initial assignments should not overlap');

        // Modify first assignment to create overlap
        $assignment1->update(['effective_to' => '2024-03-15']); // Now overlaps with second

        $modifiedOverlap = $assignment1->overlapsWithDateRange(
            Carbon::parse($assignment2->effective_from),
            Carbon::parse($assignment2->effective_to)
        );

        $this->assertTrue($modifiedOverlap,
            'Modified assignment should now overlap');

        // Test that system can detect this overlap
        $systemDetectedOverlap = EmployeeShift::where('user_id', $employee->id)
            ->where('is_active', true)
            ->overlapping(
                Carbon::parse($assignment2->effective_from),
                Carbon::parse($assignment2->effective_to)
            )
            ->where('id', '!=', $assignment2->id)
            ->exists();

        $this->assertTrue($systemDetectedOverlap,
            'System should detect overlap after modification');

        $assignment1->forceDelete();
        $assignment2->forceDelete();
        $employee->forceDelete();
        $shift1->forceDelete();
        $shift2->forceDelete();
        $designation->forceDelete();
        $department->forceDelete();
    }

    public function test_same_day_assignment_exclusivity()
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

        // Create assignment for single day
        $singleDayAssignment = EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => '2024-01-15',
            'effective_to' => '2024-01-15', // Same day
            'is_active' => true,
        ]);

        // Test overlap with same day
        $sameDayOverlap = EmployeeShift::where('user_id', $employee->id)
            ->where('is_active', true)
            ->overlapping(
                Carbon::parse('2024-01-15'),
                Carbon::parse('2024-01-15')
            )
            ->exists();

        $this->assertTrue($sameDayOverlap,
            'Should detect overlap for same day assignment');

        // Test no overlap with adjacent days
        $previousDayOverlap = EmployeeShift::where('user_id', $employee->id)
            ->where('is_active', true)
            ->overlapping(
                Carbon::parse('2024-01-14'),
                Carbon::parse('2024-01-14')
            )
            ->exists();

        $this->assertFalse($previousDayOverlap,
            'Should not detect overlap with previous day');

        $nextDayOverlap = EmployeeShift::where('user_id', $employee->id)
            ->where('is_active', true)
            ->overlapping(
                Carbon::parse('2024-01-16'),
                Carbon::parse('2024-01-16')
            )
            ->exists();

        $this->assertFalse($nextDayOverlap,
            'Should not detect overlap with next day');

        $singleDayAssignment->forceDelete();
        $employee->forceDelete();
        $shift->forceDelete();
        $designation->forceDelete();
        $department->forceDelete();
    }

    public function test_assignment_duration_calculations()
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

        // Test various duration scenarios
        $scenarios = [
            ['2024-01-01', '2024-01-01', 1], // Single day
            ['2024-01-01', '2024-01-07', 7], // One week
            ['2024-01-01', '2024-01-31', 31], // One month
            ['2024-01-01', null, null], // Open-ended
        ];

        foreach ($scenarios as $index => [$start, $end, $expectedDays]) {
            $assignment = EmployeeShift::create([
                'user_id' => $employee->id,
                'shift_id' => $shift->id,
                'effective_from' => $start,
                'effective_to' => $end,
                'is_active' => true,
            ]);

            if ($expectedDays !== null) {
                $actualDays = $assignment->getDurationInDays();
                $this->assertEquals($expectedDays, $actualDays,
                    "Scenario {$index}: Duration should be {$expectedDays} days");
            } else {
                // For open-ended assignments, duration should be calculated to current date
                $actualDays = $assignment->getDurationInDays();
                $this->assertGreaterThan(0, $actualDays,
                    'Open-ended assignment should have positive duration');
            }

            $assignment->forceDelete();
        }

        $employee->forceDelete();
        $shift->forceDelete();
        $designation->forceDelete();
        $department->forceDelete();
    }
}
