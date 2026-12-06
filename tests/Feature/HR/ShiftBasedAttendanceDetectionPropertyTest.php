<?php

namespace Tests\Feature\HR;

use App\Models\Attendance;
use App\Models\EmployeeShift;
use App\Models\Shift;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class ShiftBasedAttendanceDetectionPropertyTest extends TestCase
{
    use WithFaker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Obsolete vs Inertia+RBAC HR controllers; needs rewrite.');
        $this->faker = \Faker\Factory::create();
    }

    public function test_shift_based_attendance_detection_property(): void
    {
        // Run property test with 100 iterations
        for ($i = 0; $i < 100; $i++) {
            $this->runShiftBasedAttendanceDetectionProperty();
        }
    }

    private function runShiftBasedAttendanceDetectionProperty(): void
    {
        // Create employee with shift
        $employee = User::factory()->create([
            'department_id' => $this->department->id,
            'designation_id' => $this->designation->id,
            'status' => 'active',
        ]);

        // Create shift with fixed times for predictable testing
        $shiftStart = '09:00:00';
        $shiftEnd = '17:00:00';

        $shift = Shift::factory()->create([
            'start_time' => $shiftStart,
            'end_time' => $shiftEnd,
            'duration_minutes' => 480, // 8 hours
            'is_active' => true,
        ]);

        // Assign employee to shift
        EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->subDays(10)->toDateString(),
            'effective_to' => null,
            'is_active' => true,
        ]);

        $testDate = now()->toDateString();

        // Test late arrival detection - ensure check-in is definitely after shift start
        $lateMinutes = $this->faker->numberBetween(1, 60);
        $lateCheckInTime = Carbon::parse($shiftStart)->addMinutes($lateMinutes)->format('H:i:s');
        $attendance = Attendance::create([
            'user_id' => $employee->id,
            'date' => $testDate,
            'check_in' => $lateCheckInTime,
        ]);

        $lateData = $attendance->detectLateArrival();

        // Should detect as late
        $this->assertTrue($lateData['is_late'], 'Should detect late arrival when check-in is after shift start');
        $this->assertEquals($lateMinutes, $lateData['late_minutes'], 'Late minutes should match expected value');

        // Test early departure detection - ensure check-out is definitely before shift end
        $earlyMinutes = $this->faker->numberBetween(1, 60);
        $earlyCheckOutTime = Carbon::parse($shiftEnd)->subMinutes($earlyMinutes)->format('H:i:s');
        $attendance->update(['check_out' => $earlyCheckOutTime]);

        $earlyData = $attendance->detectEarlyLeave();

        // Should detect as early leave
        $this->assertTrue($earlyData['is_early_leave'], 'Should detect early departure when check-out is before shift end');
        $this->assertEquals($earlyMinutes, $earlyData['early_leave_minutes'], 'Early leave minutes should match expected value');

        // Test on-time arrival - ensure check-in is before or at shift start
        $onTimeMinutes = $this->faker->numberBetween(0, 30);
        $onTimeCheckIn = Carbon::parse($shiftStart)->subMinutes($onTimeMinutes)->format('H:i:s');
        $onTimeAttendance = Attendance::create([
            'user_id' => $employee->id,
            'date' => now()->addDay()->toDateString(),
            'check_in' => $onTimeCheckIn,
        ]);

        $onTimeLateData = $onTimeAttendance->detectLateArrival();

        // Should not detect as late
        $this->assertFalse($onTimeLateData['is_late'], 'Should not detect as late when check-in is before or at shift start');
        $this->assertEquals(0, $onTimeLateData['late_minutes'], 'Late minutes should be 0 for on-time arrival');
    }

    public function test_attendance_calculation_accuracy(): void
    {
        $employee = User::factory()->create([
            'department_id' => $this->department->id,
            'designation_id' => $this->designation->id,
            'status' => 'active',
        ]);

        $shift = Shift::factory()->create([
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'duration_minutes' => 480, // 8 hours
            'is_active' => true,
        ]);

        EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->subDays(10)->toDateString(),
            'effective_to' => null,
            'is_active' => true,
        ]);

        $attendance = Attendance::create([
            'user_id' => $employee->id,
            'date' => now()->toDateString(),
            'check_in' => '09:00:00',
            'check_out' => '18:00:00', // 9 hours = 1 hour overtime
        ]);

        // Test total hours calculation
        $totalHours = $attendance->calculateTotalHours();
        $this->assertEquals(540, $totalHours, 'Total hours should be 540 minutes (9 hours)');

        // Test overtime calculation
        $overtime = $attendance->calculateOvertimeMinutes();
        $this->assertEquals(60, $overtime, 'Overtime should be 60 minutes (1 hour)');
    }

    public function test_auto_calculation_functionality(): void
    {
        $employee = User::factory()->create([
            'department_id' => $this->department->id,
            'designation_id' => $this->designation->id,
            'status' => 'active',
        ]);

        $shift = Shift::factory()->create([
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'duration_minutes' => 480, // 8 hours
            'is_active' => true,
        ]);

        EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->subDays(10)->toDateString(),
            'effective_to' => null,
            'is_active' => true,
        ]);

        $attendance = Attendance::create([
            'user_id' => $employee->id,
            'date' => now()->toDateString(),
            'check_in' => '09:30:00', // 30 minutes late
            'check_out' => '18:30:00', // 1.5 hours overtime (540 minutes total - 480 shift = 60 minutes overtime)
        ]);

        $attendance->autoCalculate();

        // Verify all calculations are correct
        $this->assertEquals(540, $attendance->total_hours, 'Total hours should be calculated correctly');
        $this->assertEquals(60, $attendance->overtime_minutes, 'Overtime should be calculated correctly (540 - 480 = 60)');
        $this->assertTrue($attendance->is_late, 'Should detect late arrival');
        $this->assertEquals(30, $attendance->late_minutes, 'Late minutes should be calculated correctly');
        $this->assertFalse($attendance->is_early_leave, 'Should not detect early leave');
        $this->assertEquals('present', $attendance->status, 'Status should be present');
    }

    public function test_check_in_and_check_out_methods(): void
    {
        $employee = User::factory()->create([
            'department_id' => $this->department->id,
            'designation_id' => $this->designation->id,
            'status' => 'active',
        ]);

        // Test check-in
        $attendance = Attendance::performCheckIn($employee->id, null, '192.168.1.1', 'Office');

        $this->assertNotNull($attendance->check_in, 'Check-in time should be recorded');
        $this->assertEquals('192.168.1.1', $attendance->check_in_ip, 'Check-in IP should be recorded');
        $this->assertEquals('Office', $attendance->check_in_location, 'Check-in location should be recorded');

        // Test check-out - use the same date as check-in
        $updatedAttendance = Attendance::performCheckOut($employee->id, $attendance->date, '192.168.1.2', 'Office');

        $this->assertNotNull($updatedAttendance, 'Check-out should return attendance record');
        $this->assertNotNull($updatedAttendance->check_out, 'Check-out time should be recorded');
        $this->assertEquals('192.168.1.2', $updatedAttendance->check_out_ip, 'Check-out IP should be recorded');
        $this->assertEquals('Office', $updatedAttendance->check_out_location, 'Check-out location should be recorded');
    }

    public function test_attendance_status_helpers(): void
    {
        $employee = User::factory()->create([
            'department_id' => $this->department->id,
            'designation_id' => $this->designation->id,
            'status' => 'active',
        ]);

        // Test can check in (should use today's date)
        $this->assertTrue(Attendance::canCheckIn($employee->id), 'Should be able to check in initially');

        // Check in (use today's date)
        $attendance = Attendance::performCheckIn($employee->id);

        // Verify the attendance was created
        $this->assertNotNull($attendance, 'Attendance should be created');
        $this->assertNotNull($attendance->check_in, 'Check-in should be recorded');

        // Force refresh from database
        $attendance = $attendance->fresh();
        $this->assertNotNull($attendance, 'Attendance should exist in database after fresh()');

        // Check directly from database
        $dbAttendance = Attendance::where('user_id', $employee->id)
            ->whereDate('date', now()->toDateString())
            ->first();

        $this->assertNotNull($dbAttendance, 'Attendance should exist in database');
        $this->assertNotNull($dbAttendance->check_in, 'Check-in should be in database');

        // Check status helpers
        $this->assertFalse(Attendance::canCheckIn($employee->id), 'Should not be able to check in again');
        $this->assertTrue(Attendance::canCheckOut($employee->id), 'Should be able to check out after check in');

        // Check out
        $checkoutResult = Attendance::performCheckOut($employee->id);
        $this->assertNotNull($checkoutResult, 'Check-out should return attendance record');

        $this->assertFalse(Attendance::canCheckOut($employee->id), 'Should not be able to check out again');
    }
}
