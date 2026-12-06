<?php

namespace Tests\Feature\HR;

use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\AttendanceRequest;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AttendanceControllerTest extends TestCase
{
    protected $user;

    protected $admin;

    protected $department;

    protected $designation;

    protected $employeeRole;

    protected $adminRole;

    protected $hrManagerRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);

        $this->employeeRole = \App\Models\Role::where('slug', 'employee')->first();
        $this->adminRole = \App\Models\Role::where('slug', 'admin')->first();
        $this->hrManagerRole = \App\Models\Role::updateOrCreate(
            ['slug' => 'hr_manager'],
            ['name' => 'HR Manager', 'is_active' => true]
        );

        $this->department = Department::factory()->create();
        $this->designation = Designation::factory()->create();

        $this->user = User::factory()->create([
            'department_id' => $this->department->id,
            'designation_id' => $this->designation->id,
            'status' => 'active',
            'role' => 'employee',
        ]);
        $this->user->assignRole($this->employeeRole->id);

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);
        $this->admin->assignRole($this->adminRole->id);
    }

    public function test_check_in_functionality()
    {
        $response = $this->actingAs($this->user)
            ->postJson('/hr/attendance/check-in', [
                'work_from' => 'office',
                'notes' => 'Test check-in',
                'location' => '30.0444, 31.2357',
                'lat' => 30.0444,
                'lng' => 31.2357,
            ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'message',
                'attendance' => [
                    'id',
                    'user_id',
                    'date',
                    'check_in',
                    'work_from',
                    'notes',
                    'check_in_ip',
                    'check_in_location',
                ],
            ]);

        $this->assertDatabaseHas('attendances', [
            'user_id' => $this->user->id,
            'date' => Carbon::today(),
            'work_from' => 'office',
        ]);
        $this->assertDatabaseHas('attendance_logs', [
            'user_id' => $this->user->id,
            'date' => Carbon::today(),
        ]);
    }

    public function test_check_out_functionality()
    {
        $today = Carbon::today()->toDateString();
        AttendanceLog::create([
            'user_id' => $this->user->id,
            'date' => $today,
            'check_in_at' => now()->subHours(1),
            'check_out_at' => null,
            'check_in_lat' => 30.0444,
            'check_in_lng' => 31.2357,
            'work_from' => 'office',
        ]);
        Attendance::create([
            'user_id' => $this->user->id,
            'date' => $today,
            'status' => 'incomplete',
            'work_from' => 'office',
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/hr/attendance/check-out', [
                'notes' => 'Test check-out',
                'location' => '30.0444, 31.2357',
                'lat' => 30.0444,
                'lng' => 31.2357,
            ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'message',
                'attendance' => [
                    'id',
                    'check_out',
                    'check_out_ip',
                    'check_out_location',
                ],
            ]);

        $log = AttendanceLog::where('user_id', $this->user->id)->whereDate('date', $today)->first();
        $this->assertNotNull($log, 'AttendanceLog should exist after check-out');
        $this->assertNotNull($log->check_out_at);
    }

    /**
     * صف attendances بـ tenant_id = null لا يظهر تحت BelongsToTenant، لكن UNIQUE(user_id,date) يمنع إنشاء صف جديد فيفشل الانصراف بدون إصلاح.
     */
    public function test_check_out_succeeds_when_attendance_row_has_null_tenant_id(): void
    {
        if (! Schema::hasColumn('attendances', 'tenant_id') || ! Schema::hasColumn('users', 'tenant_id')) {
            $this->markTestSkipped('Multi-tenant columns not present');
        }
        $tid = Tenant::query()->orderBy('id')->value('id');
        if (! $tid) {
            $this->markTestSkipped('No tenant row');
        }

        $today = Carbon::today()->toDateString();

        AttendanceLog::create([
            'user_id' => $this->user->id,
            'date' => $today,
            'check_in_at' => now()->subHours(1),
            'check_out_at' => null,
            'check_in_lat' => 30.0444,
            'check_in_lng' => 31.2357,
            'work_from' => 'office',
        ]);

        DB::table('attendances')->insert([
            'tenant_id' => null,
            'user_id' => $this->user->id,
            'date' => $today,
            'status' => 'incomplete',
            'work_from' => 'office',
            'total_hours' => 0,
            'overtime_minutes' => 0,
            'is_late' => false,
            'late_minutes' => 0,
            'is_early_leave' => false,
            'early_leave_minutes' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->user->forceFill(['tenant_id' => (int) $tid])->save();

        $response = $this->actingAs($this->user)
            ->postJson('/hr/attendance/check-out', [
                'notes' => 'after tenant repair',
                'location' => '30.0444, 31.2357',
                'lat' => 30.0444,
                'lng' => 31.2357,
            ]);

        $response->assertStatus(200);

        $row = Attendance::withoutGlobalScope('tenant')
            ->where('user_id', $this->user->id)
            ->whereDate('date', $today)
            ->first();
        $this->assertNotNull($row);
        $this->assertNotNull($row->check_out);
        $this->assertSame((int) $tid, (int) $row->tenant_id);
    }

    public function test_today_status()
    {
        $response = $this->actingAs($this->user)
            ->getJson('/hr/attendance/today/status');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'attendance',
                'shift',
                'can_check_in',
                'can_check_out',
            ]);
    }

    public function test_manual_attendance_entry_by_admin()
    {
        $response = $this->actingAs($this->admin)
            ->postJson('/hr/attendance', [
                'user_id' => $this->user->id,
                'date' => Carbon::yesterday()->toDateString(),
                'check_in' => '09:00',
                'check_out' => '17:00',
                'work_from' => 'office',
                'notes' => 'Manual entry',
                'status' => 'present',
            ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'message',
                'attendance',
            ]);

        $this->assertDatabaseHas('attendances', [
            'user_id' => $this->user->id,
            'work_from' => 'office',
            'notes' => 'Manual entry',
            'status' => 'present',
        ]);

        // Check the date separately to handle format differences
        $attendance = \App\Models\Attendance::where('user_id', $this->user->id)
            ->where('notes', 'Manual entry')
            ->first();

        $this->assertNotNull($attendance);
        $this->assertEquals(Carbon::yesterday()->toDateString(), $attendance->date->toDateString());
    }

    public function test_submit_correction_request()
    {
        // Create an attendance record to correct
        $attendance = Attendance::create([
            'user_id' => $this->user->id,
            'date' => Carbon::yesterday(),
            'check_in' => '09:30:00',
            'check_out' => '17:00:00',
            'status' => 'present',
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/hr/attendance/correction-request', [
                'attendance_id' => $attendance->id,
                'date' => Carbon::yesterday()->toDateString(),
                'requested_check_in' => '09:00',
                'requested_check_out_time' => '17:00',
                'reason' => 'Traffic delay caused late arrival',
                'request_type' => 'correction',
            ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'message',
                'request',
            ]);

        $this->assertDatabaseHas('attendance_requests', [
            'user_id' => $this->user->id,
            'attendance_id' => $attendance->id,
            'requested_check_in' => '09:00',
            'reason' => 'Traffic delay caused late arrival',
            'request_type' => 'correction',
            'status' => 'pending',
        ]);

        // Check the date separately to handle format differences
        $request = \App\Models\AttendanceRequest::where('user_id', $this->user->id)
            ->where('reason', 'Traffic delay caused late arrival')
            ->first();

        $this->assertNotNull($request);
        $this->assertEquals(Carbon::yesterday()->toDateString(), $request->date->toDateString());
    }

    public function test_approve_correction_request()
    {
        $attendance = Attendance::create([
            'user_id' => $this->user->id,
            'date' => Carbon::yesterday(),
            'check_in' => '09:30:00',
            'check_out' => '17:00:00',
            'status' => 'present',
        ]);

        $request = AttendanceRequest::create([
            'user_id' => $this->user->id,
            'attendance_id' => $attendance->id,
            'date' => Carbon::yesterday(),
            'requested_check_in' => '09:00:00',
            'requested_check_out_time' => '17:00:00',
            'reason' => 'Traffic delay',
            'request_type' => 'correction',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/hr/attendance/correction-requests/{$request->id}/approve");

        $response->assertStatus(200)
            ->assertJsonStructure([
                'message',
                'request',
            ]);

        $request->refresh();
        $attendance->refresh();

        $this->assertEquals('approved', $request->status);
        $this->assertEquals($this->admin->id, $request->approved_by);
        $this->assertEquals('09:00:00', Carbon::parse($attendance->check_in)->format('H:i:s'));
    }

    public function test_attendance_calendar()
    {
        // Create some attendance records
        Attendance::create([
            'user_id' => $this->user->id,
            'date' => Carbon::now()->startOfMonth(),
            'check_in' => '09:00:00',
            'check_out' => '17:00:00',
            'status' => 'present',
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/hr/attendance/calendar?'.http_build_query([
                'user_id' => $this->user->id,
                'year' => Carbon::now()->year,
                'month' => Carbon::now()->month,
            ]));

        $response->assertStatus(200)
            ->assertJsonStructure([
                'calendar' => [
                    '*' => [
                        'date',
                        'day_name',
                        'attendance',
                        'is_weekend',
                        'is_today',
                    ],
                ],
                'summary' => [
                    'total_days',
                    'present_days',
                    'absent_days',
                    'late_days',
                    'total_hours',
                    'overtime_minutes',
                ],
            ]);
    }

    public function test_attendance_statistics()
    {
        // Create some test data
        Attendance::create([
            'user_id' => $this->user->id,
            'date' => Carbon::today(),
            'check_in' => '09:00:00',
            'check_out' => '17:00:00',
            'status' => 'present',
            'total_hours' => 480,
            'is_late' => false,
        ]);

        $response = $this->actingAs($this->admin)
            ->getJson('/hr/attendance/statistics', [
                'user_id' => $this->user->id,
            ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'total_records',
                'present_count',
                'absent_count',
                'late_count',
                'early_leave_count',
                'overtime_records',
                'total_hours',
                'total_overtime_minutes',
                'average_hours_per_day',
                'total_hours_formatted',
                'total_overtime_formatted',
            ]);
    }

    public function test_today_summary()
    {
        $response = $this->actingAs($this->admin)
            ->getJson('/hr/attendance/today/summary');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'summary' => [
                    'total_employees',
                    'present_count',
                    'absent_count',
                    'late_count',
                    'incomplete_count',
                    'on_leave_count',
                ],
                'recent_check_ins',
                'date',
            ]);
    }
}
