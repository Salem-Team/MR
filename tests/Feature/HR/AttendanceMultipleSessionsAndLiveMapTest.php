<?php

namespace Tests\Feature\HR;

use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * اختبار احترافي: تشيك إن متعدد في اليوم، إجمالي الوقت من كل الجلسات، وخريطة الحضور المباشر.
 */
class AttendanceMultipleSessionsAndLiveMapTest extends TestCase
{
    protected User $employee;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->employee = User::where('email', 'superadmin@admin.com')->first()
            ?? User::where('status', 'active')->whereHas('roles')->first()
            ?? User::factory()->create(['status' => 'active']);
        $this->admin = User::where('email', 'superadmin@admin.com')->first()
            ?? User::factory()->create(['email' => 'superadmin@admin.com', 'status' => 'active']);
    }

    #[Test]
    public function multiple_check_ins_per_day_create_multiple_logs_and_attendance_aggregates_total_time(): void
    {
        $this->actingAs($this->employee);
        $today = Carbon::today()->toDateString();
        $lat = 30.0444;
        $lng = 31.2357;

        $r1 = $this->postJson('/hr/attendance/check-in', [
            'location' => "{$lat}, {$lng}",
            'lat' => $lat,
            'lng' => $lng,
            'work_from' => 'office',
        ]);
        $r1->assertStatus(200);

        $r2 = $this->postJson('/hr/attendance/check-out', [
            'location' => "{$lat}, {$lng}",
            'lat' => $lat,
            'lng' => $lng,
        ]);
        $r2->assertStatus(200);

        $r3 = $this->postJson('/hr/attendance/check-in', [
            'location' => "{$lat}, {$lng}",
            'lat' => $lat,
            'lng' => $lng,
            'work_from' => 'office',
        ]);
        $r3->assertStatus(200);

        $r4 = $this->postJson('/hr/attendance/check-out', [
            'location' => "{$lat}, {$lng}",
            'lat' => $lat,
            'lng' => $lng,
        ]);
        $r4->assertStatus(200);

        $logs = AttendanceLog::where('user_id', $this->employee->id)->whereDate('date', $today)->orderBy('check_in_at')->get();
        $this->assertCount(2, $logs, 'Expected 2 attendance logs (two check-in/check-out cycles) for today');
        $this->assertNotNull($logs[0]->check_out_at);
        $this->assertNotNull($logs[1]->check_out_at);

        $attendance = Attendance::where('user_id', $this->employee->id)->whereDate('date', $today)->first();
        $this->assertNotNull($attendance);
        $totalMinutes = $logs->sum(fn ($l) => (int) $l->check_in_at->diffInMinutes($l->check_out_at));
        $this->assertSame($totalMinutes, (int) $attendance->total_hours);
    }

    #[Test]
    public function check_in_without_lat_lng_returns_422(): void
    {
        $this->actingAs($this->employee);
        $r = $this->postJson('/hr/attendance/check-in', [
            'location' => 'عنوان نصي فقط',
            'work_from' => 'office',
        ]);
        $r->assertStatus(422);
    }

    #[Test]
    public function check_in_with_lat_lng_succeeds_and_log_has_coordinates(): void
    {
        $this->actingAs($this->employee);
        $lat = 30.05;
        $lng = 31.25;
        $r = $this->postJson('/hr/attendance/check-in', [
            'location' => "{$lat}, {$lng}",
            'lat' => $lat,
            'lng' => $lng,
        ]);
        $r->assertStatus(200);

        $log = AttendanceLog::where('user_id', $this->employee->id)
            ->whereDate('date', Carbon::today())
            ->whereNull('check_out_at')
            ->orderByDesc('check_in_at')
            ->first();
        $this->assertNotNull($log, 'AttendanceLog should exist after check-in');
        $this->assertNotNull($log->check_in_lat);
        $this->assertNotNull($log->check_in_lng);
    }

    #[Test]
    public function live_map_data_returns_only_users_with_open_session_and_valid_coordinates(): void
    {
        $today = Carbon::today()->toDateString();
        $user1 = User::factory()->create(['status' => 'active', 'name' => 'Map User 1']);
        $user2 = User::factory()->create(['status' => 'active', 'name' => 'Map User 2']);

        AttendanceLog::create([
            'user_id' => $user1->id,
            'date' => $today,
            'check_in_at' => now(),
            'check_out_at' => null,
            'check_in_lat' => 30.0,
            'check_in_lng' => 31.2,
            'work_from' => 'office',
        ]);
        AttendanceLog::create([
            'user_id' => $user2->id,
            'date' => $today,
            'check_in_at' => now()->subMinutes(10),
            'check_out_at' => now(),
            'check_in_lat' => 30.1,
            'check_in_lng' => 31.3,
            'work_from' => 'office',
        ]);

        $admin = User::where('email', 'superadmin@admin.com')->first();
        $this->actingAs($admin ?? $this->admin);
        $response = $this->getJson('/hr/attendance/live-map-data');
        $response->assertStatus(200);
        $data = $response->json();
        $this->assertArrayHasKey('users', $data);
        $this->assertIsArray($data['users']);
        $userIds = array_column($data['users'], 'id');
        $this->assertContains($user1->id, $userIds, 'User with open session should appear on map');
        $this->assertNotContains($user2->id, $userIds, 'User with closed session should not appear on map');
        $this->assertSame('all', $data['scope'] ?? null);
        foreach ($data['users'] as $u) {
            $this->assertArrayHasKey('lat', $u);
            $this->assertArrayHasKey('lng', $u);
            $this->assertArrayHasKey('check_in_at', $u);
        }
    }

    #[Test]
    public function live_map_data_without_view_all_returns_only_own_marker_when_checked_in(): void
    {
        $employeeRole = Role::where('slug', 'employee')->first();
        $this->assertNotNull($employeeRole);

        $emp = User::factory()->create(['status' => 'active', 'role' => 'employee']);
        $emp->assignRole($employeeRole->id);
        $other = User::factory()->create(['status' => 'active']);

        $today = Carbon::today()->toDateString();
        AttendanceLog::create([
            'user_id' => $other->id,
            'date' => $today,
            'check_in_at' => now(),
            'check_out_at' => null,
            'check_in_lat' => 30.0,
            'check_in_lng' => 31.2,
            'work_from' => 'office',
        ]);

        $this->actingAs($emp);
        $empty = $this->getJson('/hr/attendance/live-map-data');
        $empty->assertStatus(200);
        $emptyData = $empty->json();
        $this->assertSame('self', $emptyData['scope'] ?? null);
        $this->assertFalse($emptyData['no_permission'] ?? true);
        $this->assertCount(0, $emptyData['users'] ?? []);

        $lat = 29.95;
        $lng = 31.15;
        $this->postJson('/hr/attendance/check-in', [
            'location' => "{$lat}, {$lng}",
            'lat' => $lat,
            'lng' => $lng,
            'work_from' => 'office',
        ])->assertStatus(200);

        $withSelf = $this->getJson('/hr/attendance/live-map-data');
        $withSelf->assertStatus(200);
        $data = $withSelf->json();
        $this->assertSame('self', $data['scope'] ?? null);
        $this->assertCount(1, $data['users'] ?? []);
        $this->assertSame($emp->id, $data['users'][0]['id']);
    }

    #[Test]
    public function total_hours_is_sum_of_all_session_durations(): void
    {
        $today = Carbon::today()->toDateString();
        $attendance = Attendance::create([
            'user_id' => $this->employee->id,
            'date' => $today,
            'status' => 'absent',
        ]);
        $base = Carbon::today()->setTime(8, 0);
        AttendanceLog::create([
            'user_id' => $this->employee->id,
            'date' => $today,
            'check_in_at' => $base->copy(),
            'check_out_at' => $base->copy()->addMinutes(120),
            'check_in_lat' => 30.0,
            'check_in_lng' => 31.0,
            'work_from' => 'office',
        ]);
        AttendanceLog::create([
            'user_id' => $this->employee->id,
            'date' => $today,
            'check_in_at' => $base->copy()->addHours(3),
            'check_out_at' => $base->copy()->addHours(5),
            'check_in_lat' => 30.0,
            'check_in_lng' => 31.0,
            'work_from' => 'office',
        ]);
        $attendance->load('user');
        $attendance->recalculateFromLogs();
        $attendance->save();
        $expectedMinutes = 120 + 120;
        $this->assertSame($expectedMinutes, (int) $attendance->total_hours);
    }

    /** تشيك إن عندما يوجد سجل حضور لنفس اليوم مسبقاً — لا يحدث UNIQUE violation */
    #[Test]
    public function check_in_when_attendance_row_already_exists_succeeds(): void
    {
        $this->actingAs($this->employee);
        $today = Carbon::today()->toDateString();
        Attendance::create([
            'user_id' => $this->employee->id,
            'date' => $today,
            'status' => 'absent',
        ]);
        $response = $this->postJson('/hr/attendance/check-in', [
            'location' => '30.04, 31.23',
            'lat' => 30.04,
            'lng' => 31.23,
            'work_from' => 'office',
        ]);
        $response->assertStatus(200);
        $this->assertTrue(
            AttendanceLog::where('user_id', $this->employee->id)->whereDate('date', $today)->exists(),
            'AttendanceLog for today should exist after check-in'
        );
        $count = Attendance::where('user_id', $this->employee->id)->whereDate('date', $today)->count();
        $this->assertSame(1, $count, 'Should still have exactly one attendance row for today');
    }

    /** تشيك إن عندما السجل محذوف حذفاً ناعماً — يُستعاد ويُستخدم بدون UNIQUE */
    #[Test]
    public function check_in_when_attendance_soft_deleted_restores_and_succeeds(): void
    {
        $this->actingAs($this->employee);
        $today = Carbon::today()->toDateString();
        $attendance = Attendance::create([
            'user_id' => $this->employee->id,
            'date' => $today,
            'status' => 'absent',
        ]);
        $attendance->delete();
        $this->assertNotNull(Attendance::withTrashed()->where('user_id', $this->employee->id)->whereDate('date', $today)->first());
        $response = $this->postJson('/hr/attendance/check-in', [
            'location' => '30.04, 31.23',
            'lat' => 30.04,
            'lng' => 31.23,
        ]);
        $response->assertStatus(200);
        $restored = Attendance::where('user_id', $this->employee->id)->whereDate('date', $today)->first();
        $this->assertNotNull($restored);
        $this->assertNull($restored->deleted_at);
    }
}
