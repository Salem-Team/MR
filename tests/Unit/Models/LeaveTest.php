<?php

namespace Tests\Unit\Models;

use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit Test: Leave Model
 *
 * Tests Leave model functionality, relationships, and business logic
 */
class LeaveTest extends TestCase
{
    #[Test]
    public function test_leave_relationships()
    {
        // Arrange
        $user = User::factory()->create(['role' => 'employee']);
        $leaveType = LeaveType::factory()->create();
        $approver = User::factory()->create(['role' => 'hr_manager']);

        $leave = Leave::factory()->create([
            'user_id' => $user->id,
            'leave_type_id' => $leaveType->id,
            'approved_by' => $approver->id,
            'status' => 'approved',
        ]);

        // Act & Assert
        $this->assertInstanceOf(User::class, $leave->user);
        $this->assertInstanceOf(LeaveType::class, $leave->leaveType);
        $this->assertInstanceOf(User::class, $leave->approver);

        $this->assertEquals($user->id, $leave->user->id);
        $this->assertEquals($leaveType->id, $leave->leaveType->id);
        $this->assertEquals($approver->id, $leave->approver->id);
    }

    #[Test]
    public function test_leave_date_calculations()
    {
        // Arrange
        $user = User::factory()->create(['role' => 'employee']);
        $leaveType = LeaveType::factory()->create();

        $startDate = Carbon::today()->addDays(5);
        $endDate = Carbon::today()->addDays(9); // 5 days total

        $leave = Leave::create([
            'user_id' => $user->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'total_days' => 5,
            'reason' => 'Test leave',
            'status' => 'pending',
        ]);

        // Act
        $calculatedDays = $leave->calculateTotalDays();

        // Assert
        $expectedDays = $startDate->diffInDays($endDate) + 1; // Include both start and end dates
        $this->assertEquals($expectedDays, $calculatedDays);
    }

    #[Test]
    public function test_leave_approval_workflow()
    {
        // Arrange
        $user = User::factory()->create(['role' => 'employee']);
        $leaveType = LeaveType::factory()->create(['max_days_per_year' => 30]);
        $approver = User::factory()->create(['role' => 'hr_manager']);

        // Create leave balance first
        LeaveBalance::create([
            'user_id' => $user->id,
            'leave_type_id' => $leaveType->id,
            'year' => Carbon::today()->addDays(5)->year,
            'total_allocated' => 30,
            'used' => 0,
            'remaining' => 30,
        ]);

        $leave = Leave::create([
            'user_id' => $user->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => Carbon::today()->addDays(5),
            'end_date' => Carbon::today()->addDays(7),
            'total_days' => 3,
            'reason' => 'Test leave',
            'status' => 'pending',
        ]);

        // Act - Approve leave
        $leave->approve($approver->id);

        // Assert
        $this->assertEquals('approved', $leave->status);
        $this->assertEquals($approver->id, $leave->approved_by);
        $this->assertNotNull($leave->approved_at);
        $this->assertNull($leave->rejection_reason);
    }

    #[Test]
    public function test_leave_rejection_workflow()
    {
        // Arrange
        $user = User::factory()->create(['role' => 'employee']);
        $leaveType = LeaveType::factory()->create();
        $approver = User::factory()->create(['role' => 'hr_manager']);

        $leave = Leave::create([
            'user_id' => $user->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => Carbon::today()->addDays(5),
            'end_date' => Carbon::today()->addDays(7),
            'total_days' => 3,
            'reason' => 'Test leave',
            'status' => 'pending',
        ]);

        $rejectionReason = 'Insufficient notice provided';

        // Act - Reject leave
        $leave->reject($approver->id, $rejectionReason);

        // Assert
        $this->assertEquals('rejected', $leave->status);
        $this->assertEquals($approver->id, $leave->approved_by);
        $this->assertNotNull($leave->approved_at);
        $this->assertEquals($rejectionReason, $leave->rejection_reason);
    }

    #[Test]
    public function test_leave_balance_management()
    {
        // Arrange
        $user = User::factory()->create(['role' => 'employee']);
        $leaveType = LeaveType::factory()->create(['max_days_per_year' => 20]);

        // Create initial leave balance
        $leaveBalance = LeaveBalance::create([
            'user_id' => $user->id,
            'leave_type_id' => $leaveType->id,
            'year' => Carbon::today()->addDays(5)->year,
            'total_allocated' => 20,
            'used' => 0,
            'remaining' => 20,
        ]);

        $leave = Leave::create([
            'user_id' => $user->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => Carbon::today()->addDays(5),
            'end_date' => Carbon::today()->addDays(7),
            'total_days' => 3,
            'reason' => 'Test leave',
            'status' => 'pending',
        ]);

        // Act - Approve leave and update balance
        $leave->approve(User::factory()->create(['role' => 'hr_manager'])->id);

        // Assert
        $leaveBalance->refresh();
        $this->assertEquals(3, $leaveBalance->used);
        $this->assertEquals(17, $leaveBalance->remaining);
    }

    #[Test]
    public function test_leave_overlap_detection()
    {
        // Arrange
        $user = User::factory()->create(['role' => 'employee']);
        $leaveType = LeaveType::factory()->create();

        // Create existing approved leave
        $existingLeave = Leave::create([
            'user_id' => $user->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => Carbon::today()->addDays(10),
            'end_date' => Carbon::today()->addDays(15),
            'total_days' => 6,
            'reason' => 'Existing leave',
            'status' => 'approved',
        ]);

        // Test overlapping leave
        $overlappingLeave = new Leave([
            'user_id' => $user->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => Carbon::today()->addDays(12),
            'end_date' => Carbon::today()->addDays(18),
            'total_days' => 7,
            'reason' => 'Overlapping leave',
            'status' => 'pending',
        ]);

        // Act & Assert
        $this->assertTrue($overlappingLeave->hasOverlap());

        // Test non-overlapping leave
        $nonOverlappingLeave = new Leave([
            'user_id' => $user->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => Carbon::today()->addDays(20),
            'end_date' => Carbon::today()->addDays(25),
            'total_days' => 6,
            'reason' => 'Non-overlapping leave',
            'status' => 'pending',
        ]);

        $this->assertFalse($nonOverlappingLeave->hasOverlap());
    }

    #[Test]
    public function test_leave_status_queries()
    {
        // Arrange
        $user = User::factory()->create(['role' => 'employee']);
        $leaveType = LeaveType::factory()->create();

        $pendingLeave = Leave::factory()->create([
            'user_id' => $user->id,
            'leave_type_id' => $leaveType->id,
            'status' => 'pending',
        ]);

        $approvedLeave = Leave::factory()->create([
            'user_id' => $user->id,
            'leave_type_id' => $leaveType->id,
            'status' => 'approved',
        ]);

        $rejectedLeave = Leave::factory()->create([
            'user_id' => $user->id,
            'leave_type_id' => $leaveType->id,
            'status' => 'rejected',
        ]);

        // Act & Assert
        $this->assertTrue($pendingLeave->isPending());
        $this->assertFalse($pendingLeave->isApproved());
        $this->assertFalse($pendingLeave->isRejected());

        $this->assertFalse($approvedLeave->isPending());
        $this->assertTrue($approvedLeave->isApproved());
        $this->assertFalse($approvedLeave->isRejected());

        $this->assertFalse($rejectedLeave->isPending());
        $this->assertFalse($rejectedLeave->isApproved());
        $this->assertTrue($rejectedLeave->isRejected());
    }

    #[Test]
    public function test_leave_validation_rules()
    {
        // Arrange
        $user = User::factory()->create(['role' => 'employee']);
        $leaveType = LeaveType::factory()->create();

        // Test valid leave creation
        $validLeave = Leave::create([
            'user_id' => $user->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => Carbon::today()->addDays(5),
            'end_date' => Carbon::today()->addDays(7),
            'total_days' => 3,
            'reason' => 'Valid leave request',
            'status' => 'pending',
        ]);

        $this->assertInstanceOf(Leave::class, $validLeave);
        $this->assertEquals($user->id, $validLeave->user_id);
        $this->assertEquals($leaveType->id, $validLeave->leave_type_id);

        // Test date validation (end date should be after start date)
        $this->assertTrue($validLeave->end_date->greaterThan($validLeave->start_date));
    }

    #[Test]
    public function test_leave_business_logic_methods()
    {
        // Arrange
        $user = User::factory()->create(['role' => 'employee']);
        $leaveType = LeaveType::factory()->create();

        $leave = Leave::create([
            'user_id' => $user->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => Carbon::today()->addDays(5),
            'end_date' => Carbon::today()->addDays(9),
            'total_days' => 5,
            'reason' => 'Test leave',
            'status' => 'approved',
        ]);

        // Test helper methods
        $this->assertTrue($leave->isUpcoming());
        $this->assertFalse($leave->isOngoing());
        $this->assertFalse($leave->isPast());

        // Test date formatting methods
        $this->assertEquals($leave->start_date->format('Y-m-d'), $leave->getFormattedStartDate());
        $this->assertEquals($leave->end_date->format('Y-m-d'), $leave->getFormattedEndDate());

        // Test duration methods
        $this->assertEquals(5, $leave->getDurationInDays());
        $this->assertEquals('5 days', $leave->getFormattedDuration());
    }

    #[Test]
    public function test_leave_cancellation()
    {
        // Arrange
        $user = User::factory()->create(['role' => 'employee']);
        $leaveType = LeaveType::factory()->create(['max_days_per_year' => 30]);

        // Create leave balance first
        LeaveBalance::create([
            'user_id' => $user->id,
            'leave_type_id' => $leaveType->id,
            'year' => Carbon::today()->addDays(5)->year,
            'total_allocated' => 30,
            'used' => 0,
            'remaining' => 30,
        ]);

        $leave = Leave::create([
            'user_id' => $user->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => Carbon::today()->addDays(5),
            'end_date' => Carbon::today()->addDays(7),
            'total_days' => 3,
            'reason' => 'Test leave',
            'status' => 'pending',
        ]);

        // Act - Cancel leave
        $leave->cancel();

        // Assert
        $this->assertEquals('cancelled', $leave->status);
    }
}
