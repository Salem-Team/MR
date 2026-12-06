<?php

namespace Tests\Feature\HR;

use App\Models\Department;
use App\Models\Designation;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\Carbon;
use Tests\TestCase;

class LeaveTypeRuleEnforcementPropertyTest extends TestCase
{
    protected $user;

    protected $department;

    protected $designation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->department = Department::factory()->create();
        $this->designation = Designation::factory()->create();

        $this->user = User::factory()->create([
            'department_id' => $this->department->id,
            'designation_id' => $this->designation->id,
            'status' => 'active',
        ]);
    }

    public function test_leave_type_max_days_rule_enforcement_property()
    {
        $iterations = 100;
        $failures = [];

        for ($i = 0; $i < $iterations; $i++) {
            try {
                // Clean up previous test data
                Leave::truncate();
                LeaveType::truncate();

                // Create leave type with random max days
                $maxDaysPerYear = rand(5, 30);
                $leaveType = LeaveType::create([
                    'name' => 'Test Leave Type',
                    'max_days_per_year' => $maxDaysPerYear,
                    'is_paid' => rand(0, 1) == 1,
                    'requires_approval' => rand(0, 1) == 1,
                    'is_carry_forward' => rand(0, 1) == 1,
                    'is_active' => true,
                ]);

                // Test scenarios: within limit, at limit, over limit
                $testScenarios = [
                    [
                        'days' => rand(1, max(1, $maxDaysPerYear - 1)),
                        'should_pass' => true,
                        'description' => 'within limit',
                    ],
                    [
                        'days' => $maxDaysPerYear,
                        'should_pass' => true,
                        'description' => 'at limit',
                    ],
                    [
                        'days' => $maxDaysPerYear + rand(1, 10),
                        'should_pass' => false,
                        'description' => 'over limit',
                    ],
                ];

                foreach ($testScenarios as $scenario) {
                    $startDate = Carbon::now()->addDays(rand(1, 30));
                    $endDate = $startDate->copy()->addDays($scenario['days'] - 1);

                    $errors = $leaveType->validateLeaveRequest($startDate, $endDate, $scenario['days']);
                    $hasErrors = ! empty($errors);

                    if ($scenario['should_pass'] && $hasErrors) {
                        $failures[] = [
                            'iteration' => $i + 1,
                            'error' => 'Validation failed when it should have passed',
                            'scenario' => $scenario['description'],
                            'max_days' => $maxDaysPerYear,
                            'requested_days' => $scenario['days'],
                            'validation_errors' => $errors,
                        ];
                    } elseif (! $scenario['should_pass'] && ! $hasErrors) {
                        $failures[] = [
                            'iteration' => $i + 1,
                            'error' => 'Validation passed when it should have failed',
                            'scenario' => $scenario['description'],
                            'max_days' => $maxDaysPerYear,
                            'requested_days' => $scenario['days'],
                        ];
                    }

                    // Check specific error message for over-limit scenarios
                    if (! $scenario['should_pass'] && $hasErrors) {
                        $hasMaxDaysError = false;
                        foreach ($errors as $error) {
                            if (strpos($error, "Maximum {$maxDaysPerYear} days allowed") !== false) {
                                $hasMaxDaysError = true;
                                break;
                            }
                        }

                        if (! $hasMaxDaysError) {
                            $failures[] = [
                                'iteration' => $i + 1,
                                'error' => 'Missing specific max days error message',
                                'max_days' => $maxDaysPerYear,
                                'requested_days' => $scenario['days'],
                                'errors' => $errors,
                            ];
                        }
                    }
                }

            } catch (\Exception $e) {
                $failures[] = [
                    'iteration' => $i + 1,
                    'error' => 'Exception during max days rule test',
                    'exception' => $e->getMessage(),
                ];
            }
        }

        if (! empty($failures)) {
            $this->fail(
                'Leave type max days rule enforcement property failed in '.count($failures)." cases:\n".
                json_encode($failures, JSON_PRETTY_PRINT)
            );
        }

        $this->assertTrue(true, "Leave type max days rule enforcement property passed for $iterations iterations");
    }

    public function test_leave_type_active_status_rule_enforcement_property()
    {
        $iterations = 50;
        $failures = [];

        for ($i = 0; $i < $iterations; $i++) {
            try {
                // Clean up previous test data
                LeaveType::truncate();

                $isActive = rand(0, 1) == 1;
                $leaveType = LeaveType::create([
                    'name' => 'Test Leave Type',
                    'max_days_per_year' => rand(10, 30),
                    'is_paid' => true,
                    'requires_approval' => true,
                    'is_carry_forward' => true,
                    'is_active' => $isActive,
                ]);

                $startDate = Carbon::now()->addDays(rand(1, 30));
                $endDate = $startDate->copy()->addDays(rand(1, 5));
                $totalDays = $startDate->diffInDays($endDate) + 1;

                $errors = $leaveType->validateLeaveRequest($startDate, $endDate, $totalDays);
                $hasErrors = ! empty($errors);

                if (! $isActive && ! $hasErrors) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Inactive leave type validation passed when it should have failed',
                        'is_active' => $isActive,
                    ];
                } elseif (! $isActive && $hasErrors) {
                    // Check for specific inactive error message
                    $hasInactiveError = false;
                    foreach ($errors as $error) {
                        if (strpos($error, 'not currently active') !== false) {
                            $hasInactiveError = true;
                            break;
                        }
                    }

                    if (! $hasInactiveError) {
                        $failures[] = [
                            'iteration' => $i + 1,
                            'error' => 'Missing specific inactive leave type error message',
                            'errors' => $errors,
                        ];
                    }
                }

            } catch (\Exception $e) {
                $failures[] = [
                    'iteration' => $i + 1,
                    'error' => 'Exception during active status rule test',
                    'exception' => $e->getMessage(),
                ];
            }
        }

        if (! empty($failures)) {
            $this->fail(
                'Leave type active status rule enforcement property failed in '.count($failures)."/$iterations iterations:\n".
                json_encode($failures, JSON_PRETTY_PRINT)
            );
        }

        $this->assertTrue(true, "Leave type active status rule enforcement property passed for $iterations iterations");
    }

    public function test_leave_type_carry_forward_rule_enforcement_property()
    {
        $iterations = 50;
        $failures = [];

        for ($i = 0; $i < $iterations; $i++) {
            try {
                // Clean up previous test data
                LeaveType::truncate();
                LeaveBalance::truncate();

                $isCarryForward = rand(0, 1) == 1;
                $leaveType = LeaveType::create([
                    'name' => 'Test Leave Type',
                    'max_days_per_year' => rand(15, 30),
                    'is_paid' => true,
                    'requires_approval' => true,
                    'is_carry_forward' => $isCarryForward,
                    'is_active' => true,
                ]);

                // Create balance with remaining days
                $remainingDays = rand(5, 15);
                $balance = LeaveBalance::create([
                    'user_id' => $this->user->id,
                    'leave_type_id' => $leaveType->id,
                    'year' => 2024,
                    'total_allocated' => 30,
                    'used' => 30 - $remainingDays,
                    'remaining' => $remainingDays,
                    'carried_forward' => 0,
                ]);

                // Test carry forward
                $nextYearBalance = $balance->carryForwardToNextYear();

                if ($isCarryForward && $remainingDays > 0) {
                    // Should create next year balance
                    if (! $nextYearBalance) {
                        $failures[] = [
                            'iteration' => $i + 1,
                            'error' => 'Carry forward failed when leave type allows it',
                            'is_carry_forward' => $isCarryForward,
                            'remaining_days' => $remainingDays,
                        ];

                        continue;
                    }

                    if ($nextYearBalance->carried_forward !== $remainingDays) {
                        $failures[] = [
                            'iteration' => $i + 1,
                            'error' => 'Carried forward amount incorrect',
                            'expected' => $remainingDays,
                            'actual' => $nextYearBalance->carried_forward,
                        ];

                        continue;
                    }
                } elseif (! $isCarryForward && $nextYearBalance) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Carry forward succeeded when leave type does not allow it',
                        'is_carry_forward' => $isCarryForward,
                        'remaining_days' => $remainingDays,
                    ];

                    continue;
                }

            } catch (\Exception $e) {
                $failures[] = [
                    'iteration' => $i + 1,
                    'error' => 'Exception during carry forward rule test',
                    'exception' => $e->getMessage(),
                ];
            }
        }

        if (! empty($failures)) {
            $this->fail(
                'Leave type carry forward rule enforcement property failed in '.count($failures)."/$iterations iterations:\n".
                json_encode($failures, JSON_PRETTY_PRINT)
            );
        }

        $this->assertTrue(true, "Leave type carry forward rule enforcement property passed for $iterations iterations");
    }

    public function test_leave_type_usage_statistics_consistency_property()
    {
        $iterations = 30;
        $failures = [];

        for ($i = 0; $i < $iterations; $i++) {
            try {
                // Clean up previous test data
                Leave::truncate();
                LeaveType::truncate();
                LeaveBalance::truncate();

                $year = 2024;
                $maxDays = rand(20, 40);

                $leaveType = LeaveType::create([
                    'name' => 'Test Leave Type',
                    'max_days_per_year' => $maxDays,
                    'is_paid' => true,
                    'requires_approval' => true,
                    'is_carry_forward' => true,
                    'is_active' => true,
                ]);

                // Create multiple users and balances
                $numUsers = rand(2, 5);
                $users = [];
                $totalAllocated = 0;
                $totalUsed = 0;
                $totalRequests = 0;

                for ($j = 0; $j < $numUsers; $j++) {
                    $user = User::factory()->create([
                        'department_id' => $this->department->id,
                        'designation_id' => $this->designation->id,
                        'status' => 'active',
                    ]);
                    $users[] = $user;

                    $used = rand(0, $maxDays - 5);
                    $balance = LeaveBalance::create([
                        'user_id' => $user->id,
                        'leave_type_id' => $leaveType->id,
                        'year' => $year,
                        'total_allocated' => $maxDays,
                        'used' => $used,
                        'remaining' => $maxDays - $used,
                        'carried_forward' => 0,
                    ]);

                    $totalAllocated += $maxDays;
                    $totalUsed += $used;

                    // Create some approved leaves for this user
                    $numLeaves = rand(1, 3);
                    for ($k = 0; $k < $numLeaves; $k++) {
                        Leave::create([
                            'user_id' => $user->id,
                            'leave_type_id' => $leaveType->id,
                            'start_date' => Carbon::create($year, rand(1, 12), rand(1, 28)),
                            'end_date' => Carbon::create($year, rand(1, 12), rand(1, 28)),
                            'total_days' => rand(1, 5),
                            'reason' => 'Test leave',
                            'status' => 'approved',
                        ]);
                        $totalRequests++;
                    }
                }

                // Get usage statistics
                $stats = $leaveType->getUsageStatistics($year);

                // Validate statistics
                if ($stats['year'] !== $year) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Statistics year incorrect',
                        'expected' => $year,
                        'actual' => $stats['year'],
                    ];

                    continue;
                }

                if ($stats['total_employees'] !== $numUsers) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Total employees count incorrect',
                        'expected' => $numUsers,
                        'actual' => $stats['total_employees'],
                    ];

                    continue;
                }

                if ($stats['total_allocated'] !== $totalAllocated) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Total allocated incorrect',
                        'expected' => $totalAllocated,
                        'actual' => $stats['total_allocated'],
                    ];

                    continue;
                }

                if ($stats['total_used'] !== $totalUsed) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Total used incorrect',
                        'expected' => $totalUsed,
                        'actual' => $stats['total_used'],
                    ];

                    continue;
                }

                if ($stats['total_requests'] !== $totalRequests) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Total requests count incorrect',
                        'expected' => $totalRequests,
                        'actual' => $stats['total_requests'],
                    ];

                    continue;
                }

                // Check utilization rate calculation
                $expectedUtilizationRate = $totalAllocated > 0 ?
                    round(($totalUsed / $totalAllocated) * 100, 1) : 0;

                if (abs($stats['utilization_rate'] - $expectedUtilizationRate) > 0.1) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Utilization rate calculation incorrect',
                        'expected' => $expectedUtilizationRate,
                        'actual' => $stats['utilization_rate'],
                        'total_used' => $totalUsed,
                        'total_allocated' => $totalAllocated,
                    ];

                    continue;
                }

            } catch (\Exception $e) {
                $failures[] = [
                    'iteration' => $i + 1,
                    'error' => 'Exception during usage statistics test',
                    'exception' => $e->getMessage(),
                ];
            }
        }

        if (! empty($failures)) {
            $this->fail(
                'Leave type usage statistics consistency property failed in '.count($failures)."/$iterations iterations:\n".
                json_encode($failures, JSON_PRETTY_PRINT)
            );
        }

        $this->assertTrue(true, "Leave type usage statistics consistency property passed for $iterations iterations");
    }

    public function test_leave_type_rules_summary_consistency_property()
    {
        $iterations = 50;
        $failures = [];

        for ($i = 0; $i < $iterations; $i++) {
            try {
                // Clean up previous test data
                LeaveType::truncate();

                // Create leave type with random properties
                $maxDays = rand(10, 50);
                $isPaid = rand(0, 1) == 1;
                $requiresApproval = rand(0, 1) == 1;
                $isCarryForward = rand(0, 1) == 1;
                $isActive = rand(0, 1) == 1;

                $leaveType = LeaveType::create([
                    'name' => 'Test Leave Type',
                    'max_days_per_year' => $maxDays,
                    'is_paid' => $isPaid,
                    'requires_approval' => $requiresApproval,
                    'is_carry_forward' => $isCarryForward,
                    'is_active' => $isActive,
                ]);

                // Get rules summary
                $summary = $leaveType->getRulesSummary();

                // Validate summary matches leave type properties
                if ($summary['max_days_per_year'] !== $maxDays) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Max days per year mismatch in rules summary',
                        'expected' => $maxDays,
                        'actual' => $summary['max_days_per_year'],
                    ];

                    continue;
                }

                if ($summary['is_paid'] !== $isPaid) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Is paid mismatch in rules summary',
                        'expected' => $isPaid,
                        'actual' => $summary['is_paid'],
                    ];

                    continue;
                }

                if ($summary['requires_approval'] !== $requiresApproval) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Requires approval mismatch in rules summary',
                        'expected' => $requiresApproval,
                        'actual' => $summary['requires_approval'],
                    ];

                    continue;
                }

                if ($summary['is_carry_forward'] !== $isCarryForward) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Is carry forward mismatch in rules summary',
                        'expected' => $isCarryForward,
                        'actual' => $summary['is_carry_forward'],
                    ];

                    continue;
                }

                if ($summary['is_active'] !== $isActive) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Is active mismatch in rules summary',
                        'expected' => $isActive,
                        'actual' => $summary['is_active'],
                    ];

                    continue;
                }

                // Test helper methods consistency
                if ($leaveType->allowsCarryForward() !== $isCarryForward) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'allowsCarryForward() method inconsistent',
                        'expected' => $isCarryForward,
                        'actual' => $leaveType->allowsCarryForward(),
                    ];

                    continue;
                }

                if ($leaveType->requiresApproval() !== $requiresApproval) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'requiresApproval() method inconsistent',
                        'expected' => $requiresApproval,
                        'actual' => $leaveType->requiresApproval(),
                    ];

                    continue;
                }

            } catch (\Exception $e) {
                $failures[] = [
                    'iteration' => $i + 1,
                    'error' => 'Exception during rules summary test',
                    'exception' => $e->getMessage(),
                ];
            }
        }

        if (! empty($failures)) {
            $this->fail(
                'Leave type rules summary consistency property failed in '.count($failures)."/$iterations iterations:\n".
                json_encode($failures, JSON_PRETTY_PRINT)
            );
        }

        $this->assertTrue(true, "Leave type rules summary consistency property passed for $iterations iterations");
    }
}
