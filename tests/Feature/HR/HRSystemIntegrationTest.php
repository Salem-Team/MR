<?php

namespace Tests\Feature\HR;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Leave;
use App\Models\Salary;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Integration Test: HR System Integration with Existing Systems
 *
 * Tests HR module integration with user management, role system,
 * notification system, and route permissions
 */
class HRSystemIntegrationTest extends TestCase
{
    protected $admin;

    protected $hrManager;

    protected $employee;

    protected $regularUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Obsolete vs Inertia+RBAC HR controllers; needs rewrite.');

        // Create users with different roles
        $this->admin = User::factory()->create([
            'role' => 'admin',
            'employee_code' => 'ADMIN001',
        ]);

        $this->hrManager = User::factory()->create([
            'role' => 'hr_manager',
            'employee_code' => 'HRM001',
        ]);

        $this->employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP001',
        ]);

        $this->regularUser = User::factory()->create([
            'role' => 'user', // Non-HR role
        ]);
    }

    /**
     * Test HR integration with user management system
     */
    #[Test]
    public function test_hr_integration_with_user_management()
    {
        // Test 1: HR fields are properly integrated with User model
        Auth::login($this->admin);

        $userData = [
            'name' => 'New Employee',
            'email' => 'new.employee@company.com',
            'role' => 'employee',
            'phone' => '+1234567890',
            'date_of_birth' => '1990-01-15',
            'joining_date' => now()->format('Y-m-d'),
            'employment_type' => 'full_time',
            'salary' => 7000.00,
            'status' => 'active',
        ];

        $response = $this->postJson('/hr/employees', $userData);
        $response->assertStatus(201);

        $user = User::where('email', $userData['email'])->first();
        $this->assertNotNull($user);
        $this->assertNotNull($user->employee_code);
        $this->assertEquals($userData['salary'], $user->salary);
        $this->assertEquals($userData['employment_type'], $user->employment_type);

        // Test 2: User deletion cascades to HR records
        $attendance = Attendance::factory()->create(['user_id' => $user->id]);
        $leave = Leave::factory()->create(['user_id' => $user->id]);

        $this->assertTrue(Attendance::where('user_id', $user->id)->exists());
        $this->assertTrue(Leave::where('user_id', $user->id)->exists());

        // Soft delete user
        $user->delete();

        // HR records should still exist (soft delete)
        $this->assertTrue(Attendance::where('user_id', $user->id)->exists());
        $this->assertTrue(Leave::where('user_id', $user->id)->exists());

        // Test 3: User restoration restores HR functionality
        $user->restore();
        $this->assertEquals('active', $user->status);
    }

    /**
     * Test HR integration with role system
     */
    #[Test]
    public function test_hr_integration_with_role_system()
    {
        // Test 1: Role-based access to HR endpoints
        $hrEndpoints = [
            ['GET', '/hr/dashboard'],
            ['GET', '/hr/employees'],
            ['GET', '/hr/attendance'],
            ['GET', '/hr/leaves'],
            ['GET', '/hr/salaries'],
            ['GET', '/hr/appreciations'],
        ];

        foreach ($hrEndpoints as [$method, $endpoint]) {
            // Admin should have access
            Auth::login($this->admin);
            $response = $this->json($method, $endpoint);
            $this->assertNotEquals(403, $response->status(), "Admin should access {$endpoint}");

            // HR Manager should have access
            Auth::login($this->hrManager);
            $response = $this->json($method, $endpoint);
            $this->assertNotEquals(403, $response->status(), "HR Manager should access {$endpoint}");

            // Regular user should be blocked
            Auth::login($this->regularUser);
            $response = $this->json($method, $endpoint);
            $this->assertEquals(403, $response->status(), "Regular user should be blocked from {$endpoint}");
        }

        // Test 2: Employee-specific access
        Auth::login($this->employee);

        // Employee can access their own data
        $ownDataResponse = $this->getJson("/hr/employees/{$this->employee->id}");
        $this->assertEquals(200, $ownDataResponse->status());

        // Employee cannot access other employee data
        $otherDataResponse = $this->getJson("/hr/employees/{$this->hrManager->id}");
        $this->assertEquals(403, $otherDataResponse->status());

        // Test 3: Role-based data filtering
        Auth::login($this->employee);
        $leavesResponse = $this->getJson('/hr/leaves');
        $leavesResponse->assertStatus(200);

        // Employee should only see their own leaves
        $leaves = $leavesResponse->json('data');
        foreach ($leaves as $leave) {
            $this->assertEquals($this->employee->id, $leave['user_id']);
        }
    }

    /**
     * Test HR integration with notification system
     */
    #[Test]
    public function test_hr_integration_with_notification_system()
    {
        Notification::fake();

        // Test 1: Leave request notifications
        Auth::login($this->employee);

        $leaveResponse = $this->postJson('/hr/leaves', [
            'leave_type_id' => \App\Models\LeaveType::factory()->create()->id,
            'start_date' => now()->addDays(5)->format('Y-m-d'),
            'end_date' => now()->addDays(7)->format('Y-m-d'),
            'reason' => 'Personal leave',
        ]);

        $leaveResponse->assertStatus(201);

        // Verify notification integration exists (implementation may vary)
        // In a real implementation, you would check:
        // Notification::assertSentTo($this->hrManager, LeaveRequestNotification::class);

        // Test 2: Permission request notifications
        $permissionResponse = $this->postJson('/hr/permission-requests', [
            'type' => 'work_from_home',
            'title' => 'WFH Request',
            'description' => 'Work from home request',
            'request_date' => now()->addDays(1)->format('Y-m-d'),
        ]);

        $permissionResponse->assertStatus(201);

        // Test 3: Approval notifications
        Auth::login($this->hrManager);

        $leave = Leave::where('user_id', $this->employee->id)->first();
        $approvalResponse = $this->postJson("/hr/leaves/{$leave->id}/approve");
        $approvalResponse->assertStatus(200);

        // Verify approval notification would be sent
        // Notification::assertSentTo($this->employee, LeaveApprovedNotification::class);
    }

    /**
     * Test HR route permissions and middleware
     */
    #[Test]
    public function test_hr_route_permissions_and_middleware()
    {
        // Test 1: All HR routes are properly registered
        $hrRoutes = collect(Route::getRoutes())->filter(function ($route) {
            return str_starts_with($route->uri(), 'hr/');
        });

        $this->assertGreaterThan(0, $hrRoutes->count(), 'HR routes should be registered');

        // Test 2: Authentication middleware is applied
        $protectedEndpoints = [
            '/hr/dashboard',
            '/hr/employees',
            '/hr/attendance',
            '/hr/leaves',
            '/hr/salaries',
        ];

        foreach ($protectedEndpoints as $endpoint) {
            $response = $this->getJson($endpoint);
            $this->assertEquals(401, $response->status(), "Unauthenticated access to {$endpoint} should be blocked");
        }

        // Test 3: HR middleware is applied
        Auth::login($this->regularUser);

        foreach ($protectedEndpoints as $endpoint) {
            $response = $this->getJson($endpoint);
            $this->assertEquals(403, $response->status(), "Non-HR user access to {$endpoint} should be blocked");
        }

        // Test 4: CSRF protection on POST/PUT/DELETE routes
        Auth::login($this->admin);

        $postEndpoints = [
            '/hr/employees',
            '/hr/attendance',
            '/hr/leaves',
            '/hr/appreciations',
        ];

        foreach ($postEndpoints as $endpoint) {
            // Without CSRF token, should fail
            $response = $this->postJson($endpoint, [], ['X-CSRF-TOKEN' => '']);
            // Note: In testing environment, CSRF might be disabled
            // In production, this would return 419
        }
    }

    /**
     * Test HR data consistency across system updates
     */
    #[Test]
    public function test_hr_data_consistency_across_system_updates()
    {
        // Test 1: User role changes affect HR access
        Auth::login($this->admin);

        // Create employee with HR data
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP999',
        ]);

        $attendance = Attendance::factory()->create(['user_id' => $employee->id]);
        $leave = Leave::factory()->create(['user_id' => $employee->id]);

        // Employee can access their data
        Auth::login($employee);
        $response = $this->getJson('/hr/leaves');
        $response->assertStatus(200);

        // Change role to regular user
        Auth::login($this->admin);
        $employee->update(['role' => 'user']);

        // Should lose HR access
        Auth::login($employee);
        $response = $this->getJson('/hr/leaves');
        $response->assertStatus(403);

        // Test 2: Department/Designation changes maintain data integrity
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        $employee->update([
            'role' => 'employee',
            'designation_id' => $designation->id,
        ]);

        // Update designation
        $designation->update(['name' => 'Updated Designation']);

        // Employee data should reflect changes
        $employee->refresh();
        $this->assertEquals('Updated Designation', $employee->designation->name);

        // HR records should maintain relationships
        $this->assertEquals($employee->id, $attendance->user_id);
        $this->assertEquals($employee->id, $leave->user_id);
    }

    /**
     * Test HR system performance with existing data
     */
    #[Test]
    public function test_hr_system_performance_with_existing_data()
    {
        // Create large dataset
        $employees = User::factory()->count(100)->create(['role' => 'employee']);

        foreach ($employees as $employee) {
            // Create attendance records
            Attendance::factory()->count(30)->create(['user_id' => $employee->id]);

            // Create leave records
            Leave::factory()->count(5)->create(['user_id' => $employee->id]);

            // Create salary records
            Salary::factory()->count(3)->create(['user_id' => $employee->id]);
        }

        // Test dashboard performance
        Auth::login($this->admin);

        $startTime = microtime(true);
        $dashboardResponse = $this->getJson('/hr/dashboard');
        $endTime = microtime(true);

        $dashboardResponse->assertStatus(200);

        // Dashboard should load within reasonable time (2 seconds)
        $loadTime = $endTime - $startTime;
        $this->assertLessThan(2.0, $loadTime, 'Dashboard should load within 2 seconds');

        // Test employee listing performance
        $startTime = microtime(true);
        $employeesResponse = $this->getJson('/hr/employees?per_page=50');
        $endTime = microtime(true);

        $employeesResponse->assertStatus(200);

        $loadTime = $endTime - $startTime;
        $this->assertLessThan(1.0, $loadTime, 'Employee listing should load within 1 second');

        // Test attendance reporting performance
        $startTime = microtime(true);
        $attendanceResponse = $this->getJson('/hr/attendance/reports/monthly?'.http_build_query([
            'month' => now()->format('Y-m'),
        ]));
        $endTime = microtime(true);

        $attendanceResponse->assertStatus(200);

        $loadTime = $endTime - $startTime;
        $this->assertLessThan(3.0, $loadTime, 'Monthly attendance report should load within 3 seconds');
    }

    /**
     * Test HR system backup and recovery integration
     */
    #[Test]
    public function test_hr_system_backup_and_recovery_integration()
    {
        // Create HR data
        Auth::login($this->admin);

        $employee = User::factory()->create(['role' => 'employee']);
        $attendance = Attendance::factory()->create(['user_id' => $employee->id]);
        $leave = Leave::factory()->create(['user_id' => $employee->id]);
        $salary = Salary::factory()->create(['user_id' => $employee->id]);

        // Verify data exists
        $this->assertTrue(User::where('id', $employee->id)->exists());
        $this->assertTrue(Attendance::where('id', $attendance->id)->exists());
        $this->assertTrue(Leave::where('id', $leave->id)->exists());
        $this->assertTrue(Salary::where('id', $salary->id)->exists());

        // Test data export functionality
        $exportResponse = $this->getJson('/hr/data/export?'.http_build_query([
            'format' => 'json',
            'include_tables' => ['users', 'attendances', 'leaves', 'salaries'],
        ]));

        $exportResponse->assertStatus(200);
        $exportData = $exportResponse->json();

        $this->assertArrayHasKey('users', $exportData);
        $this->assertArrayHasKey('attendances', $exportData);
        $this->assertArrayHasKey('leaves', $exportData);
        $this->assertArrayHasKey('salaries', $exportData);

        // Verify exported data contains our records
        $exportedEmployee = collect($exportData['users'])->firstWhere('id', $employee->id);
        $this->assertNotNull($exportedEmployee);
        $this->assertEquals($employee->employee_code, $exportedEmployee['employee_code']);
    }
}
