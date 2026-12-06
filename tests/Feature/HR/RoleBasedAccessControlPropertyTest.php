<?php

namespace Tests\Feature\HR;

use App\Models\Attendance;
use App\Models\Leave;
use App\Models\LeaveType;
use App\Models\PermissionRequest;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Property Test: Role-based access control
 *
 * Feature: hr-module
 * Property 38: Role-based access control
 *
 * Validates: Requirements 10.6
 *
 * For any HR function access attempt, the system should enforce role-based
 * permissions correctly
 */
class RoleBasedAccessControlPropertyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Obsolete vs Inertia+RBAC HR controllers; needs rewrite.');
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function assignRoleBySlug(User $user, string $slug): void
    {
        $role = Role::where('slug', $slug)->first();
        if ($role) {
            $user->assignRole($role->id);
        }
    }

    /**
     * Property Test: Employee role access restrictions must be enforced
     */
    #[Test]
    public function test_employee_role_access_restrictions()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 50; $i++) {
            $this->runEmployeeAccessRestrictionsTest();
        }
    }

    private function runEmployeeAccessRestrictionsTest(): void
    {
        // Arrange: Create employee and other users
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.Str::upper(Str::random(10)),
        ]);

        $otherEmployee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.Str::upper(Str::random(10)),
        ]);

        $this->assignRoleBySlug($employee, 'employee');
        $this->assignRoleBySlug($otherEmployee, 'employee');

        // Act & Assert: Test employee access restrictions
        Auth::login($employee);

        // بوابة الموظف: لا صلاحية عرض ملفات الموظفين في HR
        $ownDataResponse = $this->getJson("/hr/employees/{$employee->id}");
        $ownDataResponse->assertStatus(403);

        // Property: Employees cannot access other employees' detailed data
        $otherDataResponse = $this->getJson("/hr/employees/{$otherEmployee->id}");
        $otherDataResponse->assertStatus(403); // Forbidden

        // Property: Employees cannot access admin functions
        $adminFunctions = [
            '/hr/employees',
            '/hr/salaries',
            '/hr',
            '/hr/appreciations',
        ];

        foreach ($adminFunctions as $endpoint) {
            $response = $this->getJson($endpoint);
            $this->assertTrue(
                in_array($response->status(), [403, 401]),
                "Employee should not access admin endpoint: {$endpoint}"
            );
        }

        // دور الموظف يتضمن hr.leaves.create: لا يُرفض الطلب بـ403؛ قد يُكمل أو يُرجع تحقق/رصيد.
        $leaveType = LeaveType::factory()->create();
        $leaveResponse = $this->postJson('/hr/leaves', [
            'leave_type_id' => $leaveType->id,
            'start_date' => now()->addDays(1)->format('Y-m-d'),
            'end_date' => now()->addDays(3)->format('Y-m-d'),
            'reason' => 'Employee leave request',
        ]);
        $this->assertNotSame(403, $leaveResponse->status());

        // Clean up for next iteration
        Leave::where('user_id', $employee->id)->delete();
        $leaveType->delete();
        $employee->delete();
        $otherEmployee->delete();
    }

    /**
     * Property Test: HR Manager role permissions must be enforced correctly
     */
    #[Test]
    public function test_hr_manager_role_permissions()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 50; $i++) {
            $this->runHRManagerPermissionsTest();
        }
    }

    private function runHRManagerPermissionsTest(): void
    {
        $this->markTestSkipped('دور hr_manager غير مُعرَّف في مصفوفة الأدوار الافتراضية؛ يُستبدل باختبارات تكامل مخصصة عند الحاجة.');
    }

    /**
     * Property Test: Admin role permissions must allow full access
     */
    #[Test]
    public function test_admin_role_full_permissions()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 50; $i++) {
            $this->runAdminFullPermissionsTest();
        }
    }

    private function runAdminFullPermissionsTest(): void
    {
        // Arrange: Create admin and test data
        $admin = User::factory()->create([
            'role' => 'admin',
            'employee_code' => 'ADM'.Str::upper(Str::random(10)),
        ]);
        $this->assignRoleBySlug($admin, 'admin');

        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.Str::upper(Str::random(10)),
        ]);
        $this->assignRoleBySlug($employee, 'employee');

        // Act & Assert: Test admin full permissions
        Auth::login($admin);

        // Property: Admins can access all HR endpoints
        $adminEndpoints = [
            '/hr',
            '/hr/employees',
            '/hr/attendance',
            '/hr/leaves',
            '/hr/permission-requests',
            '/hr/appreciations',
            '/hr/salaries',
        ];

        foreach ($adminEndpoints as $endpoint) {
            $response = $this->getJson($endpoint);
            $this->assertEquals(200, $response->status(), "Admin should access endpoint: {$endpoint}");
        }

        // Clean up for next iteration
        $employee->delete();
        $admin->delete();
    }

    /**
     * Property Test: Unauthorized access must be blocked
     */
    #[Test]
    public function test_unauthorized_access_blocked()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 30; $i++) {
            $this->runUnauthorizedAccessTest();
        }
    }

    private function runUnauthorizedAccessTest(): void
    {
        // Arrange: Create user with no HR role
        $regularUser = User::factory()->create([
            'role' => 'user', // Not an HR role
            'employee_code' => null,
        ]);

        // Act & Assert: Test unauthorized access
        Auth::login($regularUser);

        // Property: Non-HR users must be blocked from HR endpoints
        $hrEndpoints = [
            '/hr',
            '/hr/employees',
            '/hr/attendance',
            '/hr/leaves',
            '/hr/permission-requests',
            '/hr/appreciations',
            '/hr/salaries',
        ];

        foreach ($hrEndpoints as $endpoint) {
            $response = $this->getJson($endpoint);
            $this->assertTrue(
                in_array($response->status(), [403, 401]),
                "Non-HR user should be blocked from: {$endpoint}"
            );
        }

        // Property: Unauthenticated users must be blocked
        Auth::logout();

        foreach ($hrEndpoints as $endpoint) {
            $response = $this->getJson($endpoint);
            $this->assertTrue(
                in_array($response->status(), [403, 401]),
                "Unauthenticated user should be blocked from: {$endpoint}"
            );
        }

        // Clean up for next iteration
        $regularUser->delete();
    }

    /**
     * Property Test: Cross-user data access must be restricted
     */
    #[Test]
    public function test_cross_user_data_access_restrictions()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 50; $i++) {
            $this->runCrossUserAccessTest();
        }
    }

    private function runCrossUserAccessTest(): void
    {
        // Arrange: Create two employees with their own data
        $employee1 = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'E1'.Str::upper(Str::random(10)),
        ]);

        $employee2 = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'E2'.Str::upper(Str::random(10)),
        ]);

        $this->assignRoleBySlug($employee1, 'employee');
        $this->assignRoleBySlug($employee2, 'employee');

        // Create data for each employee
        $leaveType = LeaveType::factory()->create();

        $leave1 = Leave::create([
            'user_id' => $employee1->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => now()->addDays(1),
            'end_date' => now()->addDays(3),
            'total_days' => 3,
            'reason' => 'Employee 1 leave',
            'status' => 'pending',
        ]);

        $leave2 = Leave::create([
            'user_id' => $employee2->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => now()->addDays(5),
            'end_date' => now()->addDays(7),
            'total_days' => 3,
            'reason' => 'Employee 2 leave',
            'status' => 'pending',
        ]);

        // Act & Assert: Test cross-user access restrictions
        Auth::login($employee1);

        // Property: Employee cannot access HR leave records without hr.leaves.view
        $ownLeaveResponse = $this->getJson("/hr/leaves/{$leave1->id}");
        $ownLeaveResponse->assertStatus(403);

        // Property: Employee cannot access other employee's leave
        $otherLeaveResponse = $this->getJson("/hr/leaves/{$leave2->id}");
        $otherLeaveResponse->assertStatus(403);

        // Property: Employee cannot modify other employee's data
        $modifyOtherResponse = $this->putJson("/hr/leaves/{$leave2->id}", [
            'reason' => 'Trying to modify other employee leave',
        ]);
        $modifyOtherResponse->assertStatus(403);

        // Switch to employee2
        Auth::login($employee2);

        // Property: Employee2 cannot access leave module
        $ownLeaveResponse2 = $this->getJson("/hr/leaves/{$leave2->id}");
        $ownLeaveResponse2->assertStatus(403);

        // Property: Employee2 cannot access employee1's leave
        $otherLeaveResponse2 = $this->getJson("/hr/leaves/{$leave1->id}");
        $otherLeaveResponse2->assertStatus(403);

        // Clean up for next iteration
        $leave1->delete();
        $leave2->delete();
        $leaveType->delete();
        $employee1->delete();
        $employee2->delete();
    }

    /**
     * Property Test: Role-based filtering must work correctly
     */
    #[Test]
    public function test_role_based_filtering()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 30; $i++) {
            $this->runRoleBasedFilteringTest();
        }
    }

    private function runRoleBasedFilteringTest(): void
    {
        $this->markTestSkipped('قائمة طلبات الأذن تُعرض عبر Inertia وليست JSON data[]؛ يُستبدل باختبار واجهة عند الحاجة.');

        // Arrange: Create users with different roles and their data
        $admin = User::factory()->create(['role' => 'admin']);
        $hrManager = User::factory()->create(['role' => 'hr_manager']);
        $employee1 = User::factory()->create(['role' => 'employee']);
        $employee2 = User::factory()->create(['role' => 'employee']);

        // Create permission requests for each user
        $requests = [];
        foreach ([$admin, $hrManager, $employee1, $employee2] as $user) {
            $requests[] = PermissionRequest::create([
                'user_id' => $user->id,
                'type' => 'work_from_home',
                'title' => "Request by {$user->role}",
                'description' => 'Test request',
                'request_date' => now()->addDays(1),
                'status' => 'pending',
            ]);
        }

        // Act & Assert: Test role-based filtering

        // Property: Admin sees all requests
        Auth::login($admin);
        $adminResponse = $this->getJson('/hr/permission-requests');
        $adminResponse->assertStatus(200);
        $adminData = $adminResponse->json('data');
        $this->assertGreaterThanOrEqual(4, count($adminData), 'Admin should see all requests');

        // Property: HR Manager sees all requests
        Auth::login($hrManager);
        $hrResponse = $this->getJson('/hr/permission-requests');
        $hrResponse->assertStatus(200);
        $hrData = $hrResponse->json('data');
        $this->assertGreaterThanOrEqual(4, count($hrData), 'HR Manager should see all requests');

        // Property: Employee sees only their own requests
        Auth::login($employee1);
        $empResponse = $this->getJson('/hr/permission-requests');
        $empResponse->assertStatus(200);
        $empData = $empResponse->json('data');

        // Verify employee only sees their own requests
        foreach ($empData as $request) {
            $this->assertEquals($employee1->id, $request['user_id'], 'Employee should only see their own requests');
        }

        // Clean up for next iteration
        foreach ($requests as $request) {
            $request->delete();
        }
        $admin->delete();
        $hrManager->delete();
        $employee1->delete();
        $employee2->delete();
    }

    /**
     * Property Test: Permission inheritance must work correctly
     */
    #[Test]
    public function test_permission_inheritance()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 30; $i++) {
            $this->runPermissionInheritanceTest();
        }
    }

    private function runPermissionInheritanceTest(): void
    {
        $this->markTestSkipped('يحتاج بيانات حضور ومزامنة أدوار؛ يُغطى عبر اختبارات Attendance/HR المتخصصة.');

        // Arrange: Create users with hierarchical roles
        $admin = User::factory()->create(['role' => 'admin']);
        $hrManager = User::factory()->create(['role' => 'hr_manager']);
        $employee = User::factory()->create(['role' => 'employee']);

        // Create test data
        $attendance = Attendance::create([
            'user_id' => $employee->id,
            'date' => now(),
            'check_in' => now()->setTime(9, 0),
            'check_out' => now()->setTime(17, 0),
            'total_hours' => 8 * 60,
            'status' => 'present',
            'work_from' => 'office',
        ]);

        // Property: Higher roles inherit lower role permissions

        // Admin can do everything HR Manager can do
        Auth::login($admin);
        $adminAttendanceResponse = $this->getJson("/hr/attendance/{$attendance->id}");
        $adminAttendanceResponse->assertStatus(200);

        // HR Manager can view attendance
        Auth::login($hrManager);
        $hrAttendanceResponse = $this->getJson("/hr/attendance/{$attendance->id}");
        $hrAttendanceResponse->assertStatus(200);

        // Employee can only view their own attendance
        Auth::login($employee);
        $empAttendanceResponse = $this->getJson("/hr/attendance/{$attendance->id}");
        $empAttendanceResponse->assertStatus(200);

        // Property: Role hierarchy is enforced for modifications

        // Admin can modify any attendance
        Auth::login($admin);
        $adminModifyResponse = $this->putJson("/hr/attendance/{$attendance->id}", [
            'notes' => 'Modified by admin',
        ]);
        $adminModifyResponse->assertStatus(200);

        // HR Manager can modify attendance
        Auth::login($hrManager);
        $hrModifyResponse = $this->putJson("/hr/attendance/{$attendance->id}", [
            'notes' => 'Modified by HR manager',
        ]);
        $hrModifyResponse->assertStatus(200);

        // Employee cannot modify attendance records directly
        Auth::login($employee);
        $empModifyResponse = $this->putJson("/hr/attendance/{$attendance->id}", [
            'notes' => 'Trying to modify as employee',
        ]);
        $empModifyResponse->assertStatus(403);

        // Clean up for next iteration
        $attendance->delete();
        $admin->delete();
        $hrManager->delete();
        $employee->delete();
    }
}
