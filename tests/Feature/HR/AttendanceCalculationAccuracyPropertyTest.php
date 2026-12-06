<?php

namespace Tests\Feature\HR;

use App\Models\Attendance;
use App\Models\EmployeeShift;
use App\Models\Shift;
use App\Models\User;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Property Test: Attendance calculation accuracy
 *
 * Feature: hr-module
 * Property 10: Attendance calculation accuracy
 *
 * Validates: Requirements 3.2
 *
 * For any attendance record with check-in and check-out times, total hours and overtime
 * should be calculated correctly based on assigned shift
 */
class AttendanceCalculationAccuracyPropertyTest extends TestCase
{
    /**
     * Property Test: Total hours calculation must be accurate
     */
    #[Test]
    public function test_total_hours_calculation_accuracy()
    {
        for ($i = 0; $i < 100; $i++) {
            $this->runTotalHoursCalculationTest();
        }
    }

    private function runTotalHoursCalculationTest(): void
    {
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.uniqid('', true),
        ]);

        $startHour = rand(7, 10);
        $endHour = $startHour + rand(7, 9);
        $breakMinutes = rand(30, 90);
        $durationMinutes = ($endHour - $startHour) * 60;

        $shift = Shift::factory()->create([
            'start_time' => sprintf('%02d:00:00', $startHour),
            'end_time' => sprintf('%02d:00:00', $endHour),
            'break_duration_minutes' => $breakMinutes,
            'duration_minutes' => $durationMinutes,
        ]);

        EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->subDays(30),
            'effective_to' => now()->addDays(30),
            'is_active' => true,
        ]);

        // Keep times within the same calendar day (TIME columns).
        $checkInMinute = rand(0, 30);
        $workMinutes = rand(360, 540); // 6–9 hours
        $checkInTime = Carbon::today()->setTime($startHour, $checkInMinute, 0);
        $checkOutTime = $checkInTime->copy()->addMinutes($workMinutes);

        $attendance = Attendance::create([
            'user_id' => $employee->id,
            'date' => now()->toDateString(),
            'check_in' => $checkInTime->format('H:i:s'),
            'check_out' => $checkOutTime->format('H:i:s'),
            'work_from' => 'office',
        ]);

        $attendance->calculateTotalHours();
        $attendance->save();
        $attendance->refresh();

        // Model stores raw elapsed minutes (does not subtract break).
        $expectedTotalMinutes = (int) $checkInTime->diffInMinutes($checkOutTime);

        $this->assertEquals(
            $expectedTotalMinutes,
            $attendance->total_hours,
            "Total hours calculation mismatch. Expected: {$expectedTotalMinutes}, Got: {$attendance->total_hours}"
        );

        $this->assertGreaterThanOrEqual(0, $attendance->total_hours, 'Total hours cannot be negative');
        $this->assertLessThanOrEqual(24 * 60, $attendance->total_hours, 'Total hours cannot exceed 24 hours');

        $attendance->delete();
        EmployeeShift::where('user_id', $employee->id)->delete();
        $shift->delete();
        $employee->delete();
    }

    /**
     * Property Test: Overtime calculation must be accurate based on shift
     */
    #[Test]
    public function test_overtime_calculation_accuracy()
    {
        for ($i = 0; $i < 100; $i++) {
            $this->runOvertimeCalculationTest();
        }
    }

    private function runOvertimeCalculationTest(): void
    {
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.uniqid('', true),
        ]);

        $shiftDurationHours = rand(7, 9);
        $breakMinutes = rand(30, 90);
        $shiftDurationMinutes = $shiftDurationHours * 60;

        $shift = Shift::factory()->create([
            'start_time' => '09:00:00',
            'end_time' => sprintf('%02d:00:00', 9 + $shiftDurationHours),
            'break_duration_minutes' => $breakMinutes,
            'duration_minutes' => $shiftDurationMinutes,
        ]);

        EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->subDays(30),
            'effective_to' => now()->addDays(30),
            'is_active' => true,
        ]);

        $actualWorkMinutes = rand($shiftDurationMinutes - 60, min($shiftDurationMinutes + 180, 14 * 60 - 9 * 60));

        $checkInTime = Carbon::today()->setTime(9, 0, 0);
        $checkOutTime = $checkInTime->copy()->addMinutes($actualWorkMinutes);

        $attendance = Attendance::create([
            'user_id' => $employee->id,
            'date' => now()->toDateString(),
            'check_in' => $checkInTime->format('H:i:s'),
            'check_out' => $checkOutTime->format('H:i:s'),
            'work_from' => 'office',
        ]);

        $attendance->load('user');
        $attendance->calculateTotalHours();
        $attendance->save();
        $attendance->refresh();

        $expectedOvertimeMinutes = max(0, $actualWorkMinutes - $shiftDurationMinutes);

        $this->assertEquals(
            $expectedOvertimeMinutes,
            $attendance->overtime_minutes,
            "Overtime calculation mismatch. Expected: {$expectedOvertimeMinutes}, Got: {$attendance->overtime_minutes}"
        );

        $this->assertGreaterThanOrEqual(0, $attendance->overtime_minutes, 'Overtime cannot be negative');
        $this->assertLessThanOrEqual(8 * 60, $attendance->overtime_minutes, 'Overtime should not exceed 8 hours per day');

        $attendance->delete();
        EmployeeShift::where('user_id', $employee->id)->delete();
        $shift->delete();
        $employee->delete();
    }

    /**
     * Property Test: Late detection must be accurate based on shift start time
     */
    #[Test]
    public function test_late_detection_accuracy()
    {
        for ($i = 0; $i < 100; $i++) {
            $this->runLateDetectionTest();
        }
    }

    private function runLateDetectionTest(): void
    {
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.uniqid('', true),
        ]);

        $shiftStartHour = rand(7, 10);
        $shift = Shift::factory()->create([
            'start_time' => sprintf('%02d:00:00', $shiftStartHour),
            'end_time' => sprintf('%02d:00:00', $shiftStartHour + 8),
            'break_duration_minutes' => 60,
            'duration_minutes' => 8 * 60,
        ]);

        EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->subDays(30),
            'effective_to' => now()->addDays(30),
            'is_active' => true,
        ]);

        $lateMinutes = rand(-30, 120);
        $checkInTime = Carbon::today()->setTime($shiftStartHour, 0, 0)->addMinutes($lateMinutes);

        $attendance = Attendance::create([
            'user_id' => $employee->id,
            'date' => now()->toDateString(),
            'check_in' => $checkInTime->format('H:i:s'),
            'work_from' => 'office',
        ]);

        $attendance->load('user');
        $attendance->checkIfLate();
        $attendance->save();
        $attendance->refresh();

        $expectedIsLate = $lateMinutes > 0;
        $expectedLateMinutes = max(0, $lateMinutes);

        $this->assertEquals(
            $expectedIsLate,
            (bool) $attendance->is_late,
            'Late detection mismatch. Expected: '.($expectedIsLate ? 'true' : 'false').', Got: '.($attendance->is_late ? 'true' : 'false')
        );

        $this->assertEquals(
            $expectedLateMinutes,
            (int) $attendance->late_minutes,
            "Late minutes calculation mismatch. Expected: {$expectedLateMinutes}, Got: {$attendance->late_minutes}"
        );

        $attendance->delete();
        EmployeeShift::where('user_id', $employee->id)->delete();
        $shift->delete();
        $employee->delete();
    }

    /**
     * Property Test: Early leave detection must be accurate based on shift end time
     */
    #[Test]
    public function test_early_leave_detection_accuracy()
    {
        for ($i = 0; $i < 100; $i++) {
            $this->runEarlyLeaveDetectionTest();
        }
    }

    private function runEarlyLeaveDetectionTest(): void
    {
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.uniqid('', true),
        ]);

        $shiftStartHour = rand(8, 10);
        $shiftEndHour = $shiftStartHour + 8;

        $shift = Shift::factory()->create([
            'start_time' => sprintf('%02d:00:00', $shiftStartHour),
            'end_time' => sprintf('%02d:00:00', $shiftEndHour),
            'break_duration_minutes' => 60,
            'duration_minutes' => 8 * 60,
        ]);

        EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->subDays(30),
            'effective_to' => now()->addDays(30),
            'is_active' => true,
        ]);

        $earlyMinutes = rand(-120, 60);
        $checkInTime = Carbon::today()->setTime($shiftStartHour, 0, 0);
        $checkOutTime = Carbon::today()->setTime($shiftEndHour, 0, 0)->addMinutes($earlyMinutes);

        $attendance = Attendance::create([
            'user_id' => $employee->id,
            'date' => now()->toDateString(),
            'check_in' => $checkInTime->format('H:i:s'),
            'check_out' => $checkOutTime->format('H:i:s'),
            'work_from' => 'office',
        ]);

        $attendance->load('user');
        $attendance->autoCalculate();
        $attendance->save();
        $attendance->refresh();

        $expectedIsEarlyLeave = $earlyMinutes < 0;
        $expectedEarlyLeaveMinutes = max(0, -$earlyMinutes);

        $this->assertEquals(
            $expectedIsEarlyLeave,
            (bool) $attendance->is_early_leave,
            'Early leave detection mismatch. Expected: '.($expectedIsEarlyLeave ? 'true' : 'false').', Got: '.($attendance->is_early_leave ? 'true' : 'false')
        );

        $this->assertEquals(
            $expectedEarlyLeaveMinutes,
            (int) $attendance->early_leave_minutes,
            "Early leave minutes calculation mismatch. Expected: {$expectedEarlyLeaveMinutes}, Got: {$attendance->early_leave_minutes}"
        );

        $attendance->delete();
        EmployeeShift::where('user_id', $employee->id)->delete();
        $shift->delete();
        $employee->delete();
    }
}
