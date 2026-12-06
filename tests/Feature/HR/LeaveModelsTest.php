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

class LeaveModelsTest extends TestCase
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

    public function test_leave_date_calculations()
    {
        $leave = Leave::create([
            'user_id' => $this->user->id,
            'leave_type_id' => $this->leaveType->id,
            'start_date' => Carbon::parse('2024-01-15'),
            'end_date' => Carbon::parse('2024-01-19'),
            'total_days' => 5,
            'reason' => 'Test leave',
            'status' => 'pending',
        ]);

        // Test total days calculation
        $this->assertEquals(5, $leave->calculateTotalDays());

        // Test working days calculation (excluding weekends)
        $workingDays = $leave->calculateWorkingDays();
        $this->assertGreaterThan(0, $workingDays);
        $this->assertLessThanOrEqual(5, $workingDays);
    }

    public function test_leave_overlap_detection()
    {
        // Create an approved leave
        $existingLeave = Leave::create([
            'user_id' => $this->user->id,
            'leave_type_id' => $this->leaveType->id,
            'start_date' => Carbon::parse('2024-01-15'),
            'end_date' => Carbon::parse('2024-01-19'),
            'total_days' => 5,
            'reason' => 'Existing leave',
            'status' => 'approved',
        ]);

        // Create overlapping leave
        $overlappingLeave = Leave::create([
            'user_id' => $this->user->id,
            'leave_type_id' => $this->leaveType->id,
            'start_date' => Carbon::parse('2024-01-17'),
            'end_date' => Carbon::parse('2024-01-21'),
            'total_days' => 5,
            'reason' => 'Overlapping leave',
            'status' => 'pending',
        ]);

        $this->assertTrue($overlappingLeave->hasOverlapWithExistingLeaves());

        // Create non-overlapping leave
        $nonOverlappingLeave = Leave::create([
            'user_id' => $this->user->id,
            'leave_type_id' => $this->leaveType->id,
            'start_date' => Carbon::parse('2024-01-22'),
            'end_date' => Carbon::parse('2024-01-26'),
            'total_days' => 5,
            'reason' => 'Non-overlapping leave',
            'status' => 'pending',
        ]);

        $this->assertFalse($nonOverlappingLeave->hasOverlapWithExistingLeaves());
    }

    public function test_leave_balance_initialization()
    {
        $balance = LeaveBalance::initializeBalance($this->user->id, $this->leaveType->id, 2024);

        $this->assertEquals($this->user->id, $balance->user_id);
        $this->assertEquals($this->leaveType->id, $balance->leave_type_id);
        $this->assertEquals(2024, $balance->year);
        $this->assertEquals(30, $balance->total_allocated);
        $this->assertEquals(0, $balance->used);
        $this->assertEquals(30, $balance->remaining);
    }

    public function test_leave_approval_and_balance_update()
    {
        // Initialize balance
        $balance = LeaveBalance::initializeBalance($this->user->id, $this->leaveType->id, 2024);

        // Create leave request
        $leave = Leave::create([
            'user_id' => $this->user->id,
            'leave_type_id' => $this->leaveType->id,
            'start_date' => Carbon::parse('2024-01-15'),
            'end_date' => Carbon::parse('2024-01-19'),
            'total_days' => 5,
            'reason' => 'Test leave',
            'status' => 'pending',
        ]);

        // Approve leave
        $approverId = User::factory()->create(['role' => 'admin'])->id;
        $leave->approve($approverId, 'Approved for testing');

        // Check leave status
        $this->assertEquals('approved', $leave->status);
        $this->assertEquals($approverId, $leave->approved_by);
        $this->assertNotNull($leave->approved_at);

        // Check balance update
        $balance->refresh();
        $this->assertEquals(5, $balance->used);
        $this->assertEquals(25, $balance->remaining);
    }

    public function test_leave_cancellation_and_balance_restoration()
    {
        // Initialize balance and create approved leave
        $balance = LeaveBalance::initializeBalance($this->user->id, $this->leaveType->id, 2024);

        $leave = Leave::create([
            'user_id' => $this->user->id,
            'leave_type_id' => $this->leaveType->id,
            'start_date' => Carbon::parse('2024-01-15'),
            'end_date' => Carbon::parse('2024-01-19'),
            'total_days' => 5,
            'reason' => 'Test leave',
            'status' => 'approved',
        ]);

        // Manually update balance as if leave was approved
        $balance->update(['used' => 5, 'remaining' => 25]);

        // Cancel leave
        $leave->cancel();

        // Check leave status
        $this->assertEquals('cancelled', $leave->status);

        // Check balance restoration
        $balance->refresh();
        $this->assertEquals(0, $balance->used);
        $this->assertEquals(30, $balance->remaining);
    }

    public function test_leave_balance_carry_forward()
    {
        // Create balance with remaining days
        $balance = LeaveBalance::create([
            'user_id' => $this->user->id,
            'leave_type_id' => $this->leaveType->id,
            'year' => 2023,
            'total_allocated' => 30,
            'used' => 20,
            'remaining' => 10,
            'carried_forward' => 0,
        ]);

        // Carry forward to next year
        $nextYearBalance = $balance->carryForwardToNextYear();

        $this->assertNotNull($nextYearBalance);
        $this->assertEquals(2024, $nextYearBalance->year);
        $this->assertEquals(10, $nextYearBalance->carried_forward);
        $this->assertEquals(40, $nextYearBalance->total_allocated); // 30 + 10 carried forward
        $this->assertEquals(40, $nextYearBalance->remaining);
    }

    public function test_leave_type_validation()
    {
        $errors = $this->leaveType->validateLeaveRequest(
            Carbon::parse('2024-01-15'),
            Carbon::parse('2024-01-19'),
            5
        );

        $this->assertEmpty($errors);

        // Test exceeding max days
        $errors = $this->leaveType->validateLeaveRequest(
            Carbon::parse('2024-01-15'),
            Carbon::parse('2024-02-20'),
            35 // Exceeds 30 days limit
        );

        $this->assertNotEmpty($errors);
        $this->assertStringContainsString('Maximum 30 days allowed', $errors[0]);
    }

    public function test_leave_type_usage_statistics()
    {
        // Create some test data
        LeaveBalance::create([
            'user_id' => $this->user->id,
            'leave_type_id' => $this->leaveType->id,
            'year' => 2024,
            'total_allocated' => 30,
            'used' => 15,
            'remaining' => 15,
            'carried_forward' => 0,
        ]);

        Leave::create([
            'user_id' => $this->user->id,
            'leave_type_id' => $this->leaveType->id,
            'start_date' => Carbon::parse('2024-01-15'),
            'end_date' => Carbon::parse('2024-01-19'),
            'total_days' => 5,
            'reason' => 'Test leave',
            'status' => 'approved',
        ]);

        $stats = $this->leaveType->getUsageStatistics(2024);

        $this->assertEquals($this->leaveType->display_name, $stats['leave_type']);
        $this->assertEquals(2024, $stats['year']);
        $this->assertEquals(1, $stats['total_employees']);
        $this->assertEquals(30, $stats['total_allocated']);
        $this->assertEquals(15, $stats['total_used']);
        $this->assertEquals(1, $stats['total_requests']);
        $this->assertEquals(50.0, $stats['utilization_rate']);
    }

    public function test_leave_date_validation()
    {
        $leave = Leave::create([
            'user_id' => $this->user->id,
            'leave_type_id' => $this->leaveType->id,
            'start_date' => Carbon::parse('2024-01-19'), // End date before start date
            'end_date' => Carbon::parse('2024-01-15'),
            'total_days' => 5,
            'reason' => 'Invalid date range',
            'status' => 'pending',
        ]);

        $errors = $leave->validateDates();
        $this->assertNotEmpty($errors);
        $this->assertStringContainsString('Start date must be before', $errors[0]);
    }
}
