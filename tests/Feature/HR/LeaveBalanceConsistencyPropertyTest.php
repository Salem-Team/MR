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

class LeaveBalanceConsistencyPropertyTest extends TestCase
{
    protected $user;

    protected $leaveType;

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

        $this->leaveType = LeaveType::factory()->create([
            'name' => 'Annual Leave',
            'max_days_per_year' => 30,
            'is_paid' => true,
            'requires_approval' => true,
            'is_carry_forward' => true,
            'is_active' => true,
        ]);
    }

    public function test_leave_balance_round_trip_consistency_property()
    {
        $iterations = 100;
        $failures = [];

        for ($i = 0; $i < $iterations; $i++) {
            try {
                // Clean up previous test data
                Leave::truncate();
                LeaveBalance::truncate();

                // Initialize balance with random allocation
                $initialAllocation = rand(20, 40);
                $initialUsed = rand(0, $initialAllocation - 10); // Leave some room for new requests
                $year = rand(2024, 2026);

                $balance = LeaveBalance::create([
                    'user_id' => $this->user->id,
                    'leave_type_id' => $this->leaveType->id,
                    'year' => $year,
                    'total_allocated' => $initialAllocation,
                    'used' => $initialUsed,
                    'remaining' => $initialAllocation - $initialUsed,
                    'carried_forward' => 0,
                ]);

                // Record initial state
                $initialState = [
                    'total_allocated' => $balance->total_allocated,
                    'used' => $balance->used,
                    'remaining' => $balance->remaining,
                ];

                // Create leave request with random days (but within available balance)
                $leaveDays = rand(1, min(10, $balance->remaining));
                $startDate = Carbon::create($year, rand(1, 12), rand(1, 28));
                $endDate = $startDate->copy()->addDays($leaveDays - 1);

                $leave = Leave::create([
                    'user_id' => $this->user->id,
                    'leave_type_id' => $this->leaveType->id,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'total_days' => $leaveDays,
                    'reason' => 'Test leave',
                    'status' => 'pending',
                ]);

                // Test 1: Approve leave and check balance update
                $leave->approve($this->user->id, 'Approved for testing');
                $balance->refresh();

                $expectedUsedAfterApproval = $initialState['used'] + $leaveDays;
                $expectedRemainingAfterApproval = $initialState['remaining'] - $leaveDays;

                if ($balance->used !== $expectedUsedAfterApproval) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Used balance incorrect after approval',
                        'leave_days' => $leaveDays,
                        'initial_used' => $initialState['used'],
                        'expected_used' => $expectedUsedAfterApproval,
                        'actual_used' => $balance->used,
                    ];

                    continue;
                }

                if ($balance->remaining !== $expectedRemainingAfterApproval) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Remaining balance incorrect after approval',
                        'leave_days' => $leaveDays,
                        'initial_remaining' => $initialState['remaining'],
                        'expected_remaining' => $expectedRemainingAfterApproval,
                        'actual_remaining' => $balance->remaining,
                    ];

                    continue;
                }

                // Test 2: Total allocated should remain unchanged
                if ($balance->total_allocated !== $initialState['total_allocated']) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Total allocated changed after approval',
                        'initial_allocated' => $initialState['total_allocated'],
                        'actual_allocated' => $balance->total_allocated,
                    ];

                    continue;
                }

                // Test 3: Balance equation should hold
                if ($balance->used + $balance->remaining !== $balance->total_allocated) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Balance equation violated after approval',
                        'used' => $balance->used,
                        'remaining' => $balance->remaining,
                        'total_allocated' => $balance->total_allocated,
                        'sum' => $balance->used + $balance->remaining,
                    ];

                    continue;
                }

                // Test 4: Cancel leave and check balance restoration
                $leave->cancel();
                $balance->refresh();

                if ($balance->used !== $initialState['used']) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Used balance not restored after cancellation',
                        'initial_used' => $initialState['used'],
                        'actual_used' => $balance->used,
                        'leave_days' => $leaveDays,
                    ];

                    continue;
                }

                if ($balance->remaining !== $initialState['remaining']) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Remaining balance not restored after cancellation',
                        'initial_remaining' => $initialState['remaining'],
                        'actual_remaining' => $balance->remaining,
                        'leave_days' => $leaveDays,
                    ];

                    continue;
                }

                // Test 5: Total allocated should still be unchanged
                if ($balance->total_allocated !== $initialState['total_allocated']) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Total allocated changed after cancellation',
                        'initial_allocated' => $initialState['total_allocated'],
                        'actual_allocated' => $balance->total_allocated,
                    ];

                    continue;
                }

            } catch (\Exception $e) {
                $failures[] = [
                    'iteration' => $i + 1,
                    'error' => 'Exception during balance consistency test',
                    'exception' => $e->getMessage(),
                ];
            }
        }

        if (! empty($failures)) {
            $this->fail(
                'Leave balance consistency property failed in '.count($failures)."/$iterations iterations:\n".
                json_encode($failures, JSON_PRETTY_PRINT)
            );
        }

        $this->assertTrue(true, "Leave balance consistency property passed for $iterations iterations");
    }

    public function test_balance_initialization_consistency_property()
    {
        $iterations = 50;
        $failures = [];

        for ($i = 0; $i < $iterations; $i++) {
            try {
                // Clean up previous test data
                LeaveBalance::truncate();

                $year = rand(2024, 2026);
                $maxDays = rand(15, 45);

                // Update leave type with random max days
                $this->leaveType->update(['max_days_per_year' => $maxDays]);

                // Initialize balance
                $balance = LeaveBalance::initializeBalance($this->user->id, $this->leaveType->id, $year);

                // Test initialization properties
                if ($balance->total_allocated !== $maxDays) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Total allocated not equal to leave type max days',
                        'expected' => $maxDays,
                        'actual' => $balance->total_allocated,
                    ];

                    continue;
                }

                if ($balance->used !== 0) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Initial used balance not zero',
                        'actual_used' => $balance->used,
                    ];

                    continue;
                }

                if ($balance->remaining !== $maxDays) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Initial remaining not equal to total allocated',
                        'expected' => $maxDays,
                        'actual' => $balance->remaining,
                    ];

                    continue;
                }

                if ($balance->carried_forward !== 0) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Initial carried forward not zero',
                        'actual_carried_forward' => $balance->carried_forward,
                    ];

                    continue;
                }

                // Test that calling initialize again doesn't change existing balance
                $secondBalance = LeaveBalance::initializeBalance($this->user->id, $this->leaveType->id, $year);

                if ($secondBalance->id !== $balance->id) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Second initialization created new balance instead of returning existing',
                        'first_id' => $balance->id,
                        'second_id' => $secondBalance->id,
                    ];

                    continue;
                }

            } catch (\Exception $e) {
                $failures[] = [
                    'iteration' => $i + 1,
                    'error' => 'Exception during balance initialization test',
                    'exception' => $e->getMessage(),
                ];
            }
        }

        if (! empty($failures)) {
            $this->fail(
                'Balance initialization consistency property failed in '.count($failures)."/$iterations iterations:\n".
                json_encode($failures, JSON_PRETTY_PRINT)
            );
        }

        $this->assertTrue(true, "Balance initialization consistency property passed for $iterations iterations");
    }

    public function test_carry_forward_consistency_property()
    {
        $iterations = 50;
        $failures = [];

        for ($i = 0; $i < $iterations; $i++) {
            try {
                // Clean up previous test data
                LeaveBalance::truncate();

                $year = rand(2024, 2025);
                $totalAllocated = rand(20, 40);
                $used = rand(0, $totalAllocated - 5); // Leave some remaining
                $remaining = $totalAllocated - $used;

                // Create balance for current year
                $currentBalance = LeaveBalance::create([
                    'user_id' => $this->user->id,
                    'leave_type_id' => $this->leaveType->id,
                    'year' => $year,
                    'total_allocated' => $totalAllocated,
                    'used' => $used,
                    'remaining' => $remaining,
                    'carried_forward' => 0,
                ]);

                // Test carry forward
                $nextYearBalance = $currentBalance->carryForwardToNextYear();

                if (! $nextYearBalance) {
                    // If no carry forward, check if leave type allows it
                    if ($this->leaveType->is_carry_forward && $remaining > 0) {
                        $failures[] = [
                            'iteration' => $i + 1,
                            'error' => 'Carry forward failed when it should have succeeded',
                            'leave_type_carry_forward' => $this->leaveType->is_carry_forward,
                            'remaining' => $remaining,
                        ];
                    }

                    continue;
                }

                // Test next year balance properties
                if ($nextYearBalance->year !== $year + 1) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Next year balance has wrong year',
                        'expected_year' => $year + 1,
                        'actual_year' => $nextYearBalance->year,
                    ];

                    continue;
                }

                if ($nextYearBalance->carried_forward !== $remaining) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Carried forward amount incorrect',
                        'expected_carried_forward' => $remaining,
                        'actual_carried_forward' => $nextYearBalance->carried_forward,
                    ];

                    continue;
                }

                $expectedTotalAllocated = $this->leaveType->max_days_per_year + $remaining;
                if ($nextYearBalance->total_allocated !== $expectedTotalAllocated) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Next year total allocated incorrect',
                        'expected_total' => $expectedTotalAllocated,
                        'actual_total' => $nextYearBalance->total_allocated,
                        'max_days' => $this->leaveType->max_days_per_year,
                        'carried_forward' => $remaining,
                    ];

                    continue;
                }

                if ($nextYearBalance->used !== 0) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Next year used balance not zero',
                        'actual_used' => $nextYearBalance->used,
                    ];

                    continue;
                }

                if ($nextYearBalance->remaining !== $expectedTotalAllocated) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Next year remaining balance incorrect',
                        'expected_remaining' => $expectedTotalAllocated,
                        'actual_remaining' => $nextYearBalance->remaining,
                    ];

                    continue;
                }

            } catch (\Exception $e) {
                $failures[] = [
                    'iteration' => $i + 1,
                    'error' => 'Exception during carry forward test',
                    'exception' => $e->getMessage(),
                ];
            }
        }

        if (! empty($failures)) {
            $this->fail(
                'Carry forward consistency property failed in '.count($failures)."/$iterations iterations:\n".
                json_encode($failures, JSON_PRETTY_PRINT)
            );
        }

        $this->assertTrue(true, "Carry forward consistency property passed for $iterations iterations");
    }

    public function test_multiple_leave_operations_consistency_property()
    {
        $iterations = 30;
        $failures = [];

        for ($i = 0; $i < $iterations; $i++) {
            try {
                // Clean up previous test data
                Leave::truncate();
                LeaveBalance::truncate();

                $year = 2024;
                $initialAllocation = 30;

                // Initialize balance
                $balance = LeaveBalance::create([
                    'user_id' => $this->user->id,
                    'leave_type_id' => $this->leaveType->id,
                    'year' => $year,
                    'total_allocated' => $initialAllocation,
                    'used' => 0,
                    'remaining' => $initialAllocation,
                    'carried_forward' => 0,
                ]);

                $totalUsedExpected = 0;
                $leaves = [];

                // Create and approve multiple leaves
                $numLeaves = rand(3, 6);
                for ($j = 0; $j < $numLeaves; $j++) {
                    $leaveDays = rand(1, min(5, $balance->remaining));
                    if ($leaveDays <= 0) {
                        break;
                    }

                    // شهر مستقل لكل إجازة: التداخل مرفوض في الاعتماد
                    $startDate = Carbon::create($year, $j * 2 + 1, rand(1, 28));
                    $endDate = $startDate->copy()->addDays($leaveDays - 1);

                    $leave = Leave::create([
                        'user_id' => $this->user->id,
                        'leave_type_id' => $this->leaveType->id,
                        'start_date' => $startDate,
                        'end_date' => $endDate,
                        'total_days' => $leaveDays,
                        'reason' => "Test leave $j",
                        'status' => 'pending',
                    ]);

                    $leave->approve($this->user->id, 'Approved');
                    $leaves[] = $leave;
                    $totalUsedExpected += $leaveDays;

                    $balance->refresh();
                }

                // Check final balance after all approvals
                if ($balance->used !== $totalUsedExpected) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Total used incorrect after multiple approvals',
                        'expected_used' => $totalUsedExpected,
                        'actual_used' => $balance->used,
                        'num_leaves' => count($leaves),
                    ];

                    continue;
                }

                $expectedRemaining = $initialAllocation - $totalUsedExpected;
                if ($balance->remaining !== $expectedRemaining) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Remaining incorrect after multiple approvals',
                        'expected_remaining' => $expectedRemaining,
                        'actual_remaining' => $balance->remaining,
                        'num_leaves' => count($leaves),
                    ];

                    continue;
                }

                // Cancel some leaves randomly and check consistency
                $leavesToCancel = array_slice($leaves, 0, rand(1, count($leaves)));
                $cancelledDays = 0;

                foreach ($leavesToCancel as $leave) {
                    $cancelledDays += $leave->total_days;
                    $leave->cancel();
                }

                $balance->refresh();

                $expectedUsedAfterCancellation = $totalUsedExpected - $cancelledDays;
                if ($balance->used !== $expectedUsedAfterCancellation) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Used balance incorrect after cancellations',
                        'expected_used' => $expectedUsedAfterCancellation,
                        'actual_used' => $balance->used,
                        'cancelled_days' => $cancelledDays,
                    ];

                    continue;
                }

                $expectedRemainingAfterCancellation = $initialAllocation - $expectedUsedAfterCancellation;
                if ($balance->remaining !== $expectedRemainingAfterCancellation) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Remaining balance incorrect after cancellations',
                        'expected_remaining' => $expectedRemainingAfterCancellation,
                        'actual_remaining' => $balance->remaining,
                        'cancelled_days' => $cancelledDays,
                    ];

                    continue;
                }

            } catch (\Exception $e) {
                $failures[] = [
                    'iteration' => $i + 1,
                    'error' => 'Exception during multiple operations test',
                    'exception' => $e->getMessage(),
                ];
            }
        }

        if (! empty($failures)) {
            $this->fail(
                'Multiple leave operations consistency property failed in '.count($failures)."/$iterations iterations:\n".
                json_encode($failures, JSON_PRETTY_PRINT)
            );
        }

        $this->assertTrue(true, "Multiple leave operations consistency property passed for $iterations iterations");
    }
}
