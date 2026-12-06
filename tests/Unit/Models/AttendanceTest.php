<?php

namespace Tests\Unit\Models;

use App\Models\Attendance;
use App\Models\EmployeeShift;
use App\Models\Shift;
use App\Models\User;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit Test: Attendance Model
 *
 * Tests Attendance model functionality, relationships, and business logic
 */
class AttendanceTest extends TestCase
{
    #[Test]
    public function test_attendance_relationships()
    {
        // Arrange
        $user = User::factory()->create(['role' => 'employee']);
        $attendance = Attendance::factory()->create(['user_id' => $user->id]);

        // Act & Assert
        $this->assertInstanceOf(User::class, $attendance->user);
        $this->assertEquals($user->id, $attendance->user->id);

        // Test reverse relationship
        $this->assertTrue($user->attendances()->where('id', $attendance->id)->exists());
    }

    #[Test]
    public function test_attendance_time_calculations()
    {
        // Arrange
        $user = User::factory()->create(['role' => 'employee']);

        $attendance = Attendance::create([
            'user_id' => $user->id,
            'date' => Carbon::today(),
            'check_in' => '09:00:00',
            'check_out' => '17:30:00',
            'work_from' => 'office',
        ]);

        // Act
        $totalMinutes = $attendance->calculateTotalHours();

        // Assert - 8 hours 30 minutes = 510 minutes
        $this->assertEquals(510, $totalMinutes);
        $this->assertGreaterThan(0, $totalMinutes);
    }

    #[Test]
    public function test_late_detection_logic()
    {
        // Arrange: one shift, two users (same day to avoid shift date-range edge cases)
        $userOnTime = User::factory()->create(['role' => 'employee']);
        $userLate = User::factory()->create(['role' => 'employee']);
        $today = Carbon::today();

        $shift = Shift::factory()->create([
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'duration_minutes' => 480,
        ]);

        foreach ([$userOnTime, $userLate] as $u) {
            EmployeeShift::create([
                'user_id' => $u->id,
                'shift_id' => $shift->id,
                'effective_from' => $today->copy()->subDays(30),
                'effective_to' => $today->copy()->addDays(30),
                'is_active' => true,
            ]);
        }

        // Test on-time check-in
        $onTimeAttendance = Attendance::create([
            'user_id' => $userOnTime->id,
            'date' => $today,
            'check_in' => '09:00:00',
            'work_from' => 'office',
        ]);
        $onTimeAttendance->checkIfLate();
        $onTimeAttendance->save();
        $this->assertFalse($onTimeAttendance->is_late);
        $this->assertEquals(0, $onTimeAttendance->late_minutes);

        // Test late check-in (same day, different user)
        $lateAttendance = Attendance::create([
            'user_id' => $userLate->id,
            'date' => $today,
            'check_in' => '09:30:00',
            'work_from' => 'office',
        ]);
        $lateAttendance->checkIfLate();
        $lateAttendance->save();
        $this->assertTrue($lateAttendance->is_late);
        $this->assertEquals(30, $lateAttendance->late_minutes);
    }

    #[Test]
    public function test_overtime_calculations()
    {
        // Arrange
        $user = User::factory()->create(['role' => 'employee']);

        // Test regular hours calculation (8 hours)
        $regularAttendance = Attendance::create([
            'user_id' => $user->id,
            'date' => Carbon::today(),
            'check_in' => '09:00:00',
            'check_out' => '17:00:00',
            'work_from' => 'office',
        ]);

        $totalMinutes = $regularAttendance->calculateTotalHours();
        $regularAttendance->save();

        // Assert total hours is 8 hours = 480 minutes
        $this->assertEquals(480, $totalMinutes);
        $this->assertEquals(480, $regularAttendance->total_hours);

        // Test overtime calculation (10 hours)
        $overtimeAttendance = Attendance::create([
            'user_id' => $user->id,
            'date' => Carbon::today()->addDay(),
            'check_in' => '09:00:00',
            'check_out' => '19:00:00', // 10 hours total
            'work_from' => 'office',
        ]);

        $totalMinutesOvertime = $overtimeAttendance->calculateTotalHours();
        $overtimeAttendance->save();

        // Assert total hours is 10 hours = 600 minutes
        $this->assertEquals(600, $totalMinutesOvertime);
        $this->assertEquals(600, $overtimeAttendance->total_hours);
        // Overtime would be calculated based on shift, but we verify total hours works
    }

    #[Test]
    public function test_attendance_status_management()
    {
        // Arrange
        $user = User::factory()->create(['role' => 'employee']);

        // Test present status
        $presentAttendance = Attendance::create([
            'user_id' => $user->id,
            'date' => Carbon::today(),
            'check_in' => '09:00:00',
            'check_out' => '17:00:00',
            'status' => 'present',
            'work_from' => 'office',
        ]);

        $this->assertEquals('present', $presentAttendance->status);
        $this->assertTrue($presentAttendance->isPresent());

        // Test absent status
        $absentAttendance = Attendance::create([
            'user_id' => $user->id,
            'date' => Carbon::today()->addDay(),
            'status' => 'absent',
        ]);

        $this->assertEquals('absent', $absentAttendance->status);
        $this->assertFalse($absentAttendance->isPresent());

        // Test incomplete status
        $incompleteAttendance = Attendance::create([
            'user_id' => $user->id,
            'date' => Carbon::today()->addDays(2),
            'check_in' => '09:00:00',
            'status' => 'incomplete',
            'work_from' => 'office',
        ]);

        $this->assertEquals('incomplete', $incompleteAttendance->status);
    }

    #[Test]
    public function test_attendance_validation_rules()
    {
        // Arrange
        $user = User::factory()->create(['role' => 'employee']);

        // Test valid attendance creation
        $validAttendance = Attendance::create([
            'user_id' => $user->id,
            'date' => Carbon::today(),
            'check_in' => '09:00:00',
            'check_out' => '17:00:00',
            'work_from' => 'office',
            'status' => 'present',
        ]);

        $this->assertInstanceOf(Attendance::class, $validAttendance);
        $this->assertEquals($user->id, $validAttendance->user_id);

        // Test date uniqueness constraint
        $this->expectException(\Illuminate\Database\QueryException::class);

        Attendance::create([
            'user_id' => $user->id,
            'date' => Carbon::today(), // Same date as above
            'check_in' => '10:00:00',
            'work_from' => 'office',
            'status' => 'present',
        ]);
    }

    #[Test]
    public function test_attendance_query_scopes()
    {
        // Arrange
        $user = User::factory()->create(['role' => 'employee']);

        // Create attendances for different dates and statuses
        $todayPresent = Attendance::factory()->create([
            'user_id' => $user->id,
            'date' => Carbon::today(),
            'status' => 'present',
        ]);

        $yesterdayAbsent = Attendance::factory()->create([
            'user_id' => $user->id,
            'date' => Carbon::yesterday(),
            'status' => 'absent',
        ]);

        $lastWeekPresent = Attendance::factory()->create([
            'user_id' => $user->id,
            'date' => Carbon::today()->subWeek(),
            'status' => 'present',
        ]);

        // Act & Assert - Test date-based queries
        $todayAttendances = Attendance::whereDate('date', Carbon::today())->get();
        $this->assertCount(1, $todayAttendances);
        $this->assertEquals($todayPresent->id, $todayAttendances->first()->id);

        // Test status-based queries
        $presentAttendances = Attendance::where('status', 'present')->get();
        $this->assertCount(2, $presentAttendances);

        $absentAttendances = Attendance::where('status', 'absent')->get();
        $this->assertCount(1, $absentAttendances);

        // Test user-specific queries
        $userAttendances = Attendance::where('user_id', $user->id)->get();
        $this->assertCount(3, $userAttendances);
    }

    #[Test]
    public function test_attendance_business_logic_methods()
    {
        // Arrange
        $user = User::factory()->create(['role' => 'employee']);
        $attendance = Attendance::create([
            'user_id' => $user->id,
            'date' => Carbon::today(),
            'check_in' => '09:15:00', // 15 minutes late
            'check_out' => '16:45:00', // 15 minutes early
            'work_from' => 'office',
        ]);

        // Test helper methods
        $this->assertTrue($attendance->hasCheckedIn());
        $this->assertTrue($attendance->hasCheckedOut());
        $this->assertFalse($attendance->isOngoing());

        // Test time formatting methods
        $this->assertEquals('09:15:00', $attendance->getFormattedCheckInTime());
        $this->assertEquals('16:45:00', $attendance->getFormattedCheckOutTime());

        // Test duration calculations - 7 hours 30 minutes = 450 minutes
        $attendance->calculateTotalHours();
        $attendance->save();
        $this->assertEquals(450, $attendance->total_hours);
    }
}
