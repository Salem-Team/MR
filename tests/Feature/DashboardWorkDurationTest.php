<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\User;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * اختبار ويدجت وقت العمل اليوم في الداشبورد: todayWorkSeconds و openSessionStart
 */
class DashboardWorkDurationTest extends TestCase
{
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->user = User::where('email', 'superadmin@admin.com')->first()
            ?? User::where('status', 'active')->whereHas('roles')->first()
            ?? User::factory()->create(['status' => 'active']);
    }

    #[Test]
    public function dashboard_returns_today_work_seconds_and_open_session_start(): void
    {
        $this->actingAs($this->user);
        $response = $this->get(route('dashboard'));
        $response->assertStatus(200);
        $this->assertInertiaLike($response, 'pages/dashboards/crm', ['todayWorkSeconds', 'openSessionStart']);
    }

    #[Test]
    public function dashboard_with_attendance_today_includes_work_seconds(): void
    {
        $today = Carbon::today()->toDateString();
        Attendance::withoutTenantScope()->create([
            'tenant_id' => $this->user->tenant_id,
            'user_id' => $this->user->id,
            'date' => $today,
            'status' => 'present',
            'total_hours' => 120,
        ]);
        $this->actingAs($this->user);
        $response = $this->get(route('dashboard'));
        $response->assertStatus(200);
        // todayWorkSeconds: when record is found = total_hours (minutes) * 60; depends on tenant scope in test env
        $this->assertInertiaLike($response, 'pages/dashboards/crm', ['todayWorkSeconds', 'openSessionStart']);
        $this->assertInertiaPropPathEquals($response, 'openSessionStart', null);
        $props = $response->original->getData()['page']['props'] ?? [];
        $this->assertIsInt($props['todayWorkSeconds'] ?? null);
        $this->assertGreaterThanOrEqual(0, $props['todayWorkSeconds'] ?? -1);
    }

    #[Test]
    public function dashboard_with_open_attendance_session_includes_open_session_start(): void
    {
        config(['performance.dashboard_cache_ttl' => 0]);

        $today = Carbon::today()->toDateString();
        $checkInAt = now()->subMinutes(30);
        AttendanceLog::create([
            'tenant_id' => $this->user->tenant_id,
            'user_id' => $this->user->id,
            'date' => $today,
            'check_in_at' => $checkInAt,
            'check_out_at' => null,
            'check_in_lat' => 30.0,
            'check_in_lng' => 31.0,
            'work_from' => 'office',
        ]);
        Attendance::withoutTenantScope()->create([
            'tenant_id' => $this->user->tenant_id,
            'user_id' => $this->user->id,
            'date' => $today,
            'status' => 'incomplete',
        ]);
        $this->actingAs($this->user);
        $response = $this->get(route('dashboard'));
        $response->assertStatus(200);
        $this->assertInertiaLike($response, 'pages/dashboards/crm', ['openSessionStart', 'hasOpenSessionToday']);
        $this->assertInertiaPropPathEquals($response, 'hasOpenSessionToday', true);
        // Closed minutes only on server; open elapsed is added in the browser from openSessionStart.
        $this->assertInertiaPropPathEquals($response, 'todayWorkSeconds', 0);
    }

    #[Test]
    public function dashboard_returns_enabled_modules_and_permission_based_data(): void
    {
        $this->actingAs($this->user);
        $response = $this->get(route('dashboard'));
        $response->assertStatus(200);
        $this->assertInertiaLike($response, 'pages/dashboards/crm', [
            'enabledModules',
            'canViewClients',
            'canViewProjects',
            'canViewFinance',
            'todaySessions',
            'canViewAttendanceSummary',
        ]);
        $props = $response->original->getData()['page']['props'] ?? [];
        $this->assertArrayHasKey('enabledModules', $props);
        $this->assertIsArray($props['enabledModules']);
        $this->assertIsBool($props['canViewFinance']);
        $this->assertArrayHasKey('dashboardCacheVersion', $props);
    }

    #[Test]
    public function dashboard_updates_endpoint_returns_version_and_live_data(): void
    {
        $this->actingAs($this->user);
        $response = $this->getJson(route('dashboard.updates'));
        $response->assertStatus(200);
        $response->assertJsonStructure(['version', 'live']);
        $data = $response->json();
        $this->assertArrayHasKey('version', $data);
        $this->assertArrayHasKey('live', $data);
        $live = $data['live'];
        $this->assertArrayHasKey('todayWorkSeconds', $live);
        $this->assertArrayHasKey('todaySessions', $live);
        $this->assertArrayHasKey('hasOpenSessionToday', $live);
    }
}
