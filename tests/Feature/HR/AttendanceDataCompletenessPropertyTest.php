<?php

namespace Tests\Feature\HR;

use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\EmployeeShift;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Property Test: Attendance data completeness
 *
 * Feature: hr-module
 * Property 9: Attendance data completeness
 *
 * Validates: Requirements 3.1
 *
 * For any employee check-in operation, the system should record time, IP address, and location data
 */
class AttendanceDataCompletenessPropertyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function actingEmployee(): User
    {
        $employee = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
            'employee_code' => 'EMP'.uniqid('', true),
        ]);

        $role = Role::where('slug', 'admin')->first()
            ?? Role::where('slug', 'superadmin')->first();
        if ($role) {
            $employee->syncRoles([$role->id]);
            $employee->clearPermissionSlugsCache();
        }

        $shift = Shift::factory()->create([
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'duration_minutes' => 480,
        ]);

        EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->subDays(30),
            'effective_to' => now()->addDays(30),
            'is_active' => true,
        ]);

        return $employee;
    }

    /**
     * Property Test: Check-in operations must record complete data
     */
    #[Test]
    public function test_check_in_records_complete_attendance_data()
    {
        for ($i = 0; $i < 20; $i++) {
            $this->runCheckInCompletenessTest();
        }
    }

    private function runCheckInCompletenessTest(): void
    {
        $employee = $this->actingEmployee();

        $workFrom = collect(['office', 'home', 'field'])->random();
        $notes = 'Test check-in notes '.rand(1000, 9999);
        $lat = 30.0 + (rand(0, 999) / 10000);
        $lng = 31.0 + (rand(0, 999) / 10000);
        $location = "{$lat}, {$lng}";

        $this->actingAs($employee);

        $response = $this->postJson('/hr/attendance/check-in', [
            'work_from' => $workFrom,
            'notes' => $notes,
            'location' => $location,
            'lat' => $lat,
            'lng' => $lng,
        ]);

        $response->assertStatus(200);

        $attendance = Attendance::where('user_id', $employee->id)
            ->whereDate('date', now())
            ->first();

        $this->assertNotNull($attendance, 'Attendance record must be created');
        $this->assertNotNull($attendance->check_in, 'Check-in time must be recorded');

        $log = AttendanceLog::where('user_id', $employee->id)->whereDate('date', now())->first();
        $this->assertNotNull($log, 'Attendance log must be created');
        $this->assertNotNull($log->check_in_at, 'Check-in time must be recorded on log');
        $this->assertNotNull($log->check_in_lat, 'Check-in lat must be recorded');
        $this->assertNotNull($log->check_in_lng, 'Check-in lng must be recorded');
        $this->assertEquals($workFrom, $log->work_from ?? $attendance->work_from, 'Work location must be recorded');

        $attendance->delete();
        AttendanceLog::where('user_id', $employee->id)->delete();
        EmployeeShift::where('user_id', $employee->id)->delete();
        $employee->delete();
    }

    /**
     * Property Test: Check-out operations must update attendance data
     */
    #[Test]
    public function test_check_out_updates_attendance_data_completely()
    {
        for ($i = 0; $i < 20; $i++) {
            $this->runCheckOutCompletenessTest();
        }
    }

    private function runCheckOutCompletenessTest(): void
    {
        $employee = $this->actingEmployee();
        $lat = 30.0444;
        $lng = 31.2357;

        $this->actingAs($employee);

        Carbon::setTestNow(Carbon::today()->setTime(9, 0, 0));

        $this->postJson('/hr/attendance/check-in', [
            'work_from' => 'office',
            'notes' => 'Initial check-in',
            'location' => "{$lat}, {$lng}",
            'lat' => $lat,
            'lng' => $lng,
        ])->assertStatus(200);

        Carbon::setTestNow(Carbon::today()->setTime(17, 0, 0));

        $checkOutNotes = 'Check-out notes '.rand(1000, 9999);

        $response = $this->postJson('/hr/attendance/check-out', [
            'notes' => $checkOutNotes,
            'location' => "{$lat}, {$lng}",
            'lat' => $lat,
            'lng' => $lng,
        ]);

        $response->assertStatus(200);

        $attendance = Attendance::where('user_id', $employee->id)
            ->whereDate('date', now())
            ->first();

        $this->assertNotNull($attendance);
        $this->assertNotNull($attendance->check_out, 'Check-out time must be recorded');
        $this->assertGreaterThan(0, $attendance->total_hours, 'Total hours must be calculated');

        Carbon::setTestNow();

        $log = AttendanceLog::where('user_id', $employee->id)->whereDate('date', now())->first();
        $this->assertNotNull($log);
        $this->assertNotNull($log->check_out_at, 'Check-out time must be recorded on log');

        $attendance->delete();
        AttendanceLog::where('user_id', $employee->id)->delete();
        EmployeeShift::where('user_id', $employee->id)->delete();
        $employee->delete();
    }

    /**
     * Property Test: Manual attendance entries must include all required data
     */
    #[Test]
    public function test_manual_attendance_entry_data_completeness()
    {
        for ($i = 0; $i < 20; $i++) {
            $this->runManualEntryCompletenessTest();
        }
    }

    private function runManualEntryCompletenessTest(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
            'employee_code' => 'ADMIN'.uniqid('', true),
        ]);
        $adminRole = Role::where('slug', 'admin')->first()
            ?? Role::where('slug', 'superadmin')->first();
        if ($adminRole) {
            $admin->syncRoles([$adminRole->id]);
            $admin->clearPermissionSlugsCache();
        }

        $employee = User::factory()->create([
            'role' => 'employee',
            'status' => 'active',
            'employee_code' => 'EMP'.uniqid('', true),
        ]);

        $checkIn = sprintf('%02d:%02d:00', rand(7, 10), rand(0, 59));
        $checkOut = sprintf('%02d:%02d:00', rand(16, 19), rand(0, 59));

        $attendanceData = [
            'user_id' => $employee->id,
            'date' => now()->subDays(rand(1, 30))->format('Y-m-d'),
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'work_from' => collect(['office', 'home', 'field'])->random(),
            'notes' => 'Manual entry '.rand(1000, 9999),
            'status' => 'present',
        ];

        $this->actingAs($admin);

        $response = $this->postJson('/hr/attendance', $attendanceData);

        // JSON API returns 200; Inertia would redirect.
        $response->assertSuccessful();

        $attendance = Attendance::where('user_id', $employee->id)
            ->whereDate('date', $attendanceData['date'])
            ->first();

        $this->assertNotNull($attendance, 'Manual attendance record must be created');
        $this->assertEquals($attendanceData['user_id'], $attendance->user_id);
        $this->assertEquals($attendanceData['date'], $attendance->date->format('Y-m-d'));

        $storedCheckIn = $attendance->check_in instanceof \DateTimeInterface
            ? $attendance->check_in->format('H:i:s')
            : (string) $attendance->check_in;
        $storedCheckOut = $attendance->check_out instanceof \DateTimeInterface
            ? $attendance->check_out->format('H:i:s')
            : (string) $attendance->check_out;

        $this->assertEquals($checkIn, $storedCheckIn);
        $this->assertEquals($checkOut, $storedCheckOut);
        $this->assertEquals($attendanceData['work_from'], $attendance->work_from);
        $this->assertGreaterThan(0, $attendance->total_hours, 'Total hours must be calculated for manual entries');

        $attendance->delete();
        $employee->delete();
        $admin->delete();
    }
}
