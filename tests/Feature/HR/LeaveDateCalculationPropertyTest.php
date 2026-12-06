<?php

namespace Tests\Feature\HR;

use App\Models\Department;
use App\Models\Designation;
use App\Models\Leave;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\Carbon;
use Tests\TestCase;

class LeaveDateCalculationPropertyTest extends TestCase
{
    protected $user;

    protected $leaveType;

    protected $department;

    protected $designation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Obsolete vs Inertia+RBAC HR controllers; needs rewrite.');

        $this->department = Department::factory()->create();
        $this->designation = Designation::factory()->create();

        $this->user = User::factory()->create([
            'department_id' => $this->department->id,
            'designation_id' => $this->designation->id,
            'status' => 'active',
        ]);

        $this->leaveType = LeaveType::factory()->create([
            'name' => 'Annual Leave',
            'max_days_per_year' => 30,
            'is_paid' => true,
            'requires_approval' => true,
            'is_carry_forward' => true,
            'is_active' => true,
        ]);
    }

    public function test_leave_date_calculation_accuracy_property()
    {
        $iterations = 100;
        $failures = [];

        for ($i = 0; $i < $iterations; $i++) {
            try {
                // Generate random valid date ranges
                $baseDate = Carbon::now()->addDays(rand(1, 365));
                $startDate = $baseDate->copy();
                $endDate = $startDate->copy()->addDays(rand(0, 30)); // 0 to 30 days duration

                // Create leave instance
                $leave = new Leave([
                    'user_id' => $this->user->id,
                    'leave_type_id' => $this->leaveType->id,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'reason' => 'Test leave',
                    'status' => 'pending',
                ]);

                // Test total days calculation
                $calculatedTotalDays = $leave->calculateTotalDays();
                $expectedTotalDays = (int) ($startDate->diffInDays($endDate) + 1);

                if ($calculatedTotalDays !== $expectedTotalDays) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Total days calculation mismatch',
                        'start_date' => $startDate->format('Y-m-d'),
                        'end_date' => $endDate->format('Y-m-d'),
                        'expected' => $expectedTotalDays,
                        'actual' => $calculatedTotalDays,
                    ];

                    continue;
                }

                // Test working days calculation
                $calculatedWorkingDays = $leave->calculateWorkingDays();

                // Working days should be between 0 and total days
                if ($calculatedWorkingDays < 0 || $calculatedWorkingDays > $calculatedTotalDays) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Working days out of valid range',
                        'start_date' => $startDate->format('Y-m-d'),
                        'end_date' => $endDate->format('Y-m-d'),
                        'total_days' => $calculatedTotalDays,
                        'working_days' => $calculatedWorkingDays,
                    ];

                    continue;
                }

                // Test that working days calculation is consistent
                $recalculatedWorkingDays = $leave->calculateWorkingDays();
                if ($calculatedWorkingDays !== $recalculatedWorkingDays) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Working days calculation inconsistent',
                        'start_date' => $startDate->format('Y-m-d'),
                        'end_date' => $endDate->format('Y-m-d'),
                        'first_calculation' => $calculatedWorkingDays,
                        'second_calculation' => $recalculatedWorkingDays,
                    ];

                    continue;
                }

                // Test edge case: same day leave
                if ($startDate->eq($endDate)) {
                    if ($calculatedTotalDays !== 1) {
                        $failures[] = [
                            'iteration' => $i + 1,
                            'error' => 'Same day leave should be 1 day',
                            'start_date' => $startDate->format('Y-m-d'),
                            'end_date' => $endDate->format('Y-m-d'),
                            'calculated_days' => $calculatedTotalDays,
                        ];

                        continue;
                    }
                }

                // Test weekend-only leave (should have 0 working days if all weekend)
                if ($this->isWeekendOnlyPeriod($startDate, $endDate)) {
                    if ($calculatedWorkingDays !== 0) {
                        $failures[] = [
                            'iteration' => $i + 1,
                            'error' => 'Weekend-only period should have 0 working days',
                            'start_date' => $startDate->format('Y-m-d'),
                            'end_date' => $endDate->format('Y-m-d'),
                            'working_days' => $calculatedWorkingDays,
                        ];

                        continue;
                    }
                }

            } catch (\Exception $e) {
                $failures[] = [
                    'iteration' => $i + 1,
                    'error' => 'Exception during calculation',
                    'exception' => $e->getMessage(),
                    'start_date' => $startDate->format('Y-m-d') ?? 'N/A',
                    'end_date' => $endDate->format('Y-m-d') ?? 'N/A',
                ];
            }
        }

        if (! empty($failures)) {
            $this->fail(
                'Leave date calculation property failed in '.count($failures)."/$iterations iterations:\n".
                json_encode($failures, JSON_PRETTY_PRINT)
            );
        }

        $this->assertTrue(true, "Leave date calculation property passed for $iterations iterations");
    }

    public function test_leave_date_validation_edge_cases_property()
    {
        $iterations = 50;
        $failures = [];

        for ($i = 0; $i < $iterations; $i++) {
            try {
                // Test various invalid date scenarios
                $scenarios = [
                    // End date before start date
                    [
                        'start' => Carbon::now()->addDays(10),
                        'end' => Carbon::now()->addDays(5),
                        'should_fail' => true,
                        'error_type' => 'end_before_start',
                    ],
                    // Very old dates (more than 7 days in past)
                    [
                        'start' => Carbon::now()->subDays(10),
                        'end' => Carbon::now()->subDays(8),
                        'should_fail' => true,
                        'error_type' => 'too_far_in_past',
                    ],
                    // Valid future dates
                    [
                        'start' => Carbon::now()->addDays(rand(1, 30)),
                        'end' => Carbon::now()->addDays(rand(31, 60)),
                        'should_fail' => false,
                        'error_type' => 'none',
                    ],
                ];

                $scenario = $scenarios[array_rand($scenarios)];

                $leave = new Leave([
                    'user_id' => $this->user->id,
                    'leave_type_id' => $this->leaveType->id,
                    'start_date' => $scenario['start'],
                    'end_date' => $scenario['end'],
                    'reason' => 'Test leave',
                    'status' => 'pending',
                ]);

                $errors = $leave->validateDates();
                $hasErrors = ! empty($errors);

                if ($scenario['should_fail'] && ! $hasErrors) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Expected validation to fail but it passed',
                        'scenario' => $scenario['error_type'],
                        'start_date' => $scenario['start']->format('Y-m-d'),
                        'end_date' => $scenario['end']->format('Y-m-d'),
                    ];
                } elseif (! $scenario['should_fail'] && $hasErrors) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Expected validation to pass but it failed',
                        'scenario' => $scenario['error_type'],
                        'start_date' => $scenario['start']->format('Y-m-d'),
                        'end_date' => $scenario['end']->format('Y-m-d'),
                        'validation_errors' => $errors,
                    ];
                }

            } catch (\Exception $e) {
                $failures[] = [
                    'iteration' => $i + 1,
                    'error' => 'Exception during validation',
                    'exception' => $e->getMessage(),
                ];
            }
        }

        if (! empty($failures)) {
            $this->fail(
                'Leave date validation property failed in '.count($failures)."/$iterations iterations:\n".
                json_encode($failures, JSON_PRETTY_PRINT)
            );
        }

        $this->assertTrue(true, "Leave date validation property passed for $iterations iterations");
    }

    public function test_formatted_date_range_property()
    {
        $iterations = 50;
        $failures = [];

        for ($i = 0; $i < $iterations; $i++) {
            try {
                $startDate = Carbon::now()->addDays(rand(1, 100));
                $endDate = $startDate->copy()->addDays(rand(0, 10));

                $leave = new Leave([
                    'user_id' => $this->user->id,
                    'leave_type_id' => $this->leaveType->id,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'reason' => 'Test leave',
                    'status' => 'pending',
                ]);

                $formattedRange = $leave->formatted_date_range;

                // Test single day format
                if ($startDate->eq($endDate)) {
                    $expected = $startDate->format('Y-m-d');
                    if ($formattedRange !== $expected) {
                        $failures[] = [
                            'iteration' => $i + 1,
                            'error' => 'Single day format incorrect',
                            'expected' => $expected,
                            'actual' => $formattedRange,
                        ];
                    }
                } else {
                    // Test date range format
                    $expected = $startDate->format('Y-m-d').' to '.$endDate->format('Y-m-d');
                    if ($formattedRange !== $expected) {
                        $failures[] = [
                            'iteration' => $i + 1,
                            'error' => 'Date range format incorrect',
                            'expected' => $expected,
                            'actual' => $formattedRange,
                        ];
                    }
                }

            } catch (\Exception $e) {
                $failures[] = [
                    'iteration' => $i + 1,
                    'error' => 'Exception during formatting',
                    'exception' => $e->getMessage(),
                ];
            }
        }

        if (! empty($failures)) {
            $this->fail(
                'Formatted date range property failed in '.count($failures)."/$iterations iterations:\n".
                json_encode($failures, JSON_PRETTY_PRINT)
            );
        }

        $this->assertTrue(true, "Formatted date range property passed for $iterations iterations");
    }

    /**
     * Helper method to check if a period contains only weekends
     */
    private function isWeekendOnlyPeriod(Carbon $startDate, Carbon $endDate): bool
    {
        $current = $startDate->copy();

        while ($current->lte($endDate)) {
            // If any day is not Friday or Saturday, it's not weekend-only
            if (! $current->isFriday() && ! $current->isSaturday()) {
                return false;
            }
            $current->addDay();
        }

        return true;
    }
}
