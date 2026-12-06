<?php

namespace Tests\Feature\HR;

use App\Models\Appreciation;
use App\Models\Attendance;
use App\Models\AwardType;
use App\Models\Leave;
use App\Models\LeaveType;
use App\Models\PermissionRequest;
use App\Models\Salary;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Property Test: Dashboard statistics accuracy
 *
 * Feature: hr-module
 * Property 35: Dashboard statistics accuracy
 *
 * Validates: Requirements 9.1, 9.2, 9.6
 *
 * For any HR dashboard access, all displayed statistics and metrics should be
 * calculated accurately from current data
 */
class DashboardStatisticsPropertyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Obsolete vs Inertia+RBAC HR controllers; needs rewrite.');

        // Create admin user for authentication
        $admin = User::factory()->create([
            'role' => 'admin',
            'employee_code' => 'ADMIN001',
        ]);
        Auth::login($admin);
    }

    /**
     * Property Test: Employee statistics must be accurate
     */
    #[Test]
    public function test_employee_statistics_accuracy()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 50; $i++) {
            $this->runEmployeeStatisticsTest();
        }
    }

    private function runEmployeeStatisticsTest(): void
    {
        // Arrange: Create employees with different statuses
        $activeCount = rand(10, 50);
        $inactiveCount = rand(2, 15);
        $terminatedCount = rand(1, 10);

        $employees = [];

        // Create active employees
        for ($j = 0; $j < $activeCount; $j++) {
            $employees[] = User::factory()->create([
                'role' => 'employee',
                'status' => 'active',
                'employee_code' => 'EMP'.str_pad($j + 1, 4, '0', STR_PAD_LEFT),
            ]);
        }

        // Create inactive employees
        for ($j = 0; $j < $inactiveCount; $j++) {
            $employees[] = User::factory()->create([
                'role' => 'employee',
                'status' => 'inactive',
                'employee_code' => 'INA'.str_pad($j + 1, 4, '0', STR_PAD_LEFT),
            ]);
        }

        // Create terminated employees
        for ($j = 0; $j < $terminatedCount; $j++) {
            $employees[] = User::factory()->create([
                'role' => 'employee',
                'status' => 'terminated',
                'employee_code' => 'TER'.str_pad($j + 1, 4, '0', STR_PAD_LEFT),
            ]);
        }

        // Act: Get dashboard statistics
        $response = $this->getJson('/hr/dashboard');

        // Assert: Verify response success
        $response->assertStatus(200);

        // Property: Employee statistics must match actual counts
        $dashboardData = $response->json('data');

        $this->assertEquals(
            $activeCount + $inactiveCount + $terminatedCount,
            $dashboardData['total_employees'],
            'Total employees count must be accurate'
        );

        $this->assertEquals(
            $activeCount,
            $dashboardData['active_employees'],
            'Active employees count must be accurate'
        );

        $this->assertEquals(
            $inactiveCount + $terminatedCount,
            $dashboardData['inactive_employees'],
            'Inactive employees count must be accurate'
        );

        // Clean up for next iteration
        foreach ($employees as $employee) {
            $employee->delete();
        }
    }

    /**
     * Property Test: Attendance statistics must be accurate
     */
    #[Test]
    public function test_attendance_statistics_accuracy()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 50; $i++) {
            $this->runAttendanceStatisticsTest();
        }
    }

    private function runAttendanceStatisticsTest(): void
    {
        // Arrange: Create employees and attendance records for today
        $employeeCount = rand(15, 40);
        $presentCount = rand(10, $employeeCount);
        $lateCount = rand(1, min(8, $presentCount));
        $absentCount = $employeeCount - $presentCount;

        $employees = User::factory()->count($employeeCount)->create([
            'role' => 'employee',
            'status' => 'active',
        ]);

        $attendanceRecords = [];

        // Create present employees (some late)
        for ($j = 0; $j < $presentCount; $j++) {
            $isLate = $j < $lateCount;

            $attendance = Attendance::create([
                'user_id' => $employees[$j]->id,
                'date' => now(),
                'check_in' => now()->setTime(9, $isLate ? rand(15, 60) : 0),
                'check_out' => now()->setTime(17, 0),
                'total_hours' => 8 * 60,
                'is_late' => $isLate,
                'late_minutes' => $isLate ? rand(15, 60) : 0,
                'status' => 'present',
                'work_from' => 'office',
            ]);

            $attendanceRecords[] = $attendance;
        }

        // Act: Get dashboard statistics
        $response = $this->getJson('/hr/dashboard');

        // Assert: Verify response success
        $response->assertStatus(200);

        // Property: Attendance statistics must match actual data
        $dashboardData = $response->json('data');

        $this->assertEquals(
            $presentCount,
            $dashboardData['today_present'],
            'Today present count must be accurate'
        );

        $this->assertEquals(
            $absentCount,
            $dashboardData['today_absent'],
            'Today absent count must be accurate'
        );

        $this->assertEquals(
            $lateCount,
            $dashboardData['today_late'],
            'Today late count must be accurate'
        );

        // Verify attendance percentage
        $expectedPercentage = round(($presentCount / $employeeCount) * 100, 2);
        $this->assertEquals(
            $expectedPercentage,
            $dashboardData['attendance_percentage'],
            'Attendance percentage must be calculated correctly'
        );

        // Clean up for next iteration
        foreach ($attendanceRecords as $attendance) {
            $attendance->delete();
        }
        foreach ($employees as $employee) {
            $employee->delete();
        }
    }

    /**
     * Property Test: Leave request statistics must be accurate
     */
    #[Test]
    public function test_leave_request_statistics_accuracy()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 50; $i++) {
            $this->runLeaveStatisticsTest();
        }
    }

    private function runLeaveStatisticsTest(): void
    {
        // Arrange: Create employees and leave requests
        $employees = User::factory()->count(rand(10, 30))->create([
            'role' => 'employee',
            'status' => 'active',
        ]);

        $leaveType = LeaveType::factory()->create();

        $pendingCount = rand(3, 12);
        $approvedCount = rand(2, 10);
        $rejectedCount = rand(1, 8);

        $leaveRequests = [];

        // Create pending leave requests
        for ($j = 0; $j < $pendingCount; $j++) {
            $leave = Leave::create([
                'user_id' => $employees[array_rand($employees->toArray())]->id,
                'leave_type_id' => $leaveType->id,
                'start_date' => now()->addDays(rand(1, 30)),
                'end_date' => now()->addDays(rand(31, 60)),
                'total_days' => rand(1, 10),
                'reason' => 'Test leave reason',
                'status' => 'pending',
            ]);
            $leaveRequests[] = $leave;
        }

        // Create approved leave requests
        for ($j = 0; $j < $approvedCount; $j++) {
            $leave = Leave::create([
                'user_id' => $employees[array_rand($employees->toArray())]->id,
                'leave_type_id' => $leaveType->id,
                'start_date' => now()->addDays(rand(1, 30)),
                'end_date' => now()->addDays(rand(31, 60)),
                'total_days' => rand(1, 10),
                'reason' => 'Test leave reason',
                'status' => 'approved',
                'approved_by' => Auth::id(),
                'approved_at' => now(),
            ]);
            $leaveRequests[] = $leave;
        }

        // Create rejected leave requests
        for ($j = 0; $j < $rejectedCount; $j++) {
            $leave = Leave::create([
                'user_id' => $employees[array_rand($employees->toArray())]->id,
                'leave_type_id' => $leaveType->id,
                'start_date' => now()->addDays(rand(1, 30)),
                'end_date' => now()->addDays(rand(31, 60)),
                'total_days' => rand(1, 10),
                'reason' => 'Test leave reason',
                'status' => 'rejected',
                'approved_by' => Auth::id(),
                'approved_at' => now(),
                'rejection_reason' => 'Test rejection reason',
            ]);
            $leaveRequests[] = $leave;
        }

        // Act: Get dashboard statistics
        $response = $this->getJson('/hr/dashboard');

        // Assert: Verify response success
        $response->assertStatus(200);

        // Property: Leave statistics must match actual counts
        $dashboardData = $response->json('data');

        $this->assertEquals(
            $pendingCount,
            $dashboardData['pending_leave_requests'],
            'Pending leave requests count must be accurate'
        );

        $this->assertEquals(
            $approvedCount,
            $dashboardData['approved_leave_requests'],
            'Approved leave requests count must be accurate'
        );

        $this->assertEquals(
            $rejectedCount,
            $dashboardData['rejected_leave_requests'],
            'Rejected leave requests count must be accurate'
        );

        // Clean up for next iteration
        foreach ($leaveRequests as $leave) {
            $leave->delete();
        }
        $leaveType->delete();
        foreach ($employees as $employee) {
            $employee->delete();
        }
    }

    /**
     * Property Test: Permission request statistics must be accurate
     */
    #[Test]
    public function test_permission_request_statistics_accuracy()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 50; $i++) {
            $this->runPermissionStatisticsTest();
        }
    }

    private function runPermissionStatisticsTest(): void
    {
        // Arrange: Create employees and permission requests
        $employees = User::factory()->count(rand(10, 25))->create([
            'role' => 'employee',
            'status' => 'active',
        ]);

        $pendingCount = rand(2, 10);
        $approvedCount = rand(1, 8);
        $rejectedCount = rand(0, 5);

        $permissionRequests = [];

        // Create pending permission requests
        for ($j = 0; $j < $pendingCount; $j++) {
            $request = PermissionRequest::create([
                'user_id' => $employees[array_rand($employees->toArray())]->id,
                'type' => 'work_from_home',
                'title' => 'Test Permission Request '.($j + 1),
                'description' => 'Test description',
                'request_date' => now()->addDays(rand(1, 10)),
                'status' => 'pending',
            ]);
            $permissionRequests[] = $request;
        }

        // Create approved permission requests
        for ($j = 0; $j < $approvedCount; $j++) {
            $request = PermissionRequest::create([
                'user_id' => $employees[array_rand($employees->toArray())]->id,
                'type' => 'early_leave',
                'title' => 'Test Permission Request '.($j + 1),
                'description' => 'Test description',
                'request_date' => now()->addDays(rand(1, 10)),
                'status' => 'approved',
                'approved_by' => Auth::id(),
                'approved_at' => now(),
            ]);
            $permissionRequests[] = $request;
        }

        // Create rejected permission requests
        for ($j = 0; $j < $rejectedCount; $j++) {
            $request = PermissionRequest::create([
                'user_id' => $employees[array_rand($employees->toArray())]->id,
                'type' => 'personal',
                'title' => 'Test Permission Request '.($j + 1),
                'description' => 'Test description',
                'request_date' => now()->addDays(rand(1, 10)),
                'status' => 'rejected',
                'approved_by' => Auth::id(),
                'approved_at' => now(),
                'rejection_reason' => 'Test rejection reason',
            ]);
            $permissionRequests[] = $request;
        }

        // Act: Get dashboard statistics
        $response = $this->getJson('/hr/dashboard');

        // Assert: Verify response success
        $response->assertStatus(200);

        // Property: Permission request statistics must match actual counts
        $dashboardData = $response->json('data');

        $this->assertEquals(
            $pendingCount,
            $dashboardData['pending_permission_requests'],
            'Pending permission requests count must be accurate'
        );

        $this->assertEquals(
            $approvedCount,
            $dashboardData['approved_permission_requests'],
            'Approved permission requests count must be accurate'
        );

        $this->assertEquals(
            $rejectedCount,
            $dashboardData['rejected_permission_requests'],
            'Rejected permission requests count must be accurate'
        );

        // Clean up for next iteration
        foreach ($permissionRequests as $request) {
            $request->delete();
        }
        foreach ($employees as $employee) {
            $employee->delete();
        }
    }

    /**
     * Property Test: Performance and appreciation statistics must be accurate
     */
    #[Test]
    public function test_performance_statistics_accuracy()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 50; $i++) {
            $this->runPerformanceStatisticsTest();
        }
    }

    private function runPerformanceStatisticsTest(): void
    {
        // Arrange: Create employees and appreciations
        $employees = User::factory()->count(rand(8, 20))->create([
            'role' => 'employee',
            'status' => 'active',
        ]);

        $awardType = AwardType::factory()->create();
        $appreciationCount = rand(5, 25);
        $totalValue = 0;

        $appreciations = [];

        for ($j = 0; $j < $appreciationCount; $j++) {
            $value = rand(100, 1000);
            $totalValue += $value;

            $appreciation = Appreciation::create([
                'user_id' => $employees[array_rand($employees->toArray())]->id,
                'award_type_id' => $awardType->id,
                'title' => 'Test Appreciation '.($j + 1),
                'description' => 'Test appreciation description',
                'value' => $value,
                'award_date' => now()->subDays(rand(0, 30)),
                'awarded_by' => Auth::id(),
                'is_public' => rand(0, 1) === 1,
            ]);
            $appreciations[] = $appreciation;
        }

        // Act: Get dashboard statistics
        $response = $this->getJson('/hr/dashboard');

        // Assert: Verify response success
        $response->assertStatus(200);

        // Property: Performance statistics must match actual data
        $dashboardData = $response->json('data');

        $this->assertEquals(
            $appreciationCount,
            $dashboardData['total_appreciations'],
            'Total appreciations count must be accurate'
        );

        $this->assertEquals(
            $totalValue,
            $dashboardData['total_appreciation_value'],
            'Total appreciation value must be accurate'
        );

        // Clean up for next iteration
        foreach ($appreciations as $appreciation) {
            $appreciation->delete();
        }
        $awardType->delete();
        foreach ($employees as $employee) {
            $employee->delete();
        }
    }

    /**
     * Property Test: Salary statistics must be accurate
     */
    #[Test]
    public function test_salary_statistics_accuracy()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 30; $i++) {
            $this->runSalaryStatisticsTest();
        }
    }

    private function runSalaryStatisticsTest(): void
    {
        $year = (int) now()->year;
        $month = (int) now()->month;

        $pendingSalaries = rand(3, 10);
        $approvedSalaries = rand(2, 8);
        $paidSalaries = rand(1, 6);
        $employeeCount = $pendingSalaries + $approvedSalaries + $paidSalaries + rand(0, 3);

        // Arrange: Create employees and salary records
        $employees = User::factory()->count($employeeCount)->create([
            'role' => 'employee',
            'status' => 'active',
        ]);

        $salaries = [];
        $totalPaidAmount = 0;
        $availableEmployeeIds = collect($employees)->pluck('id')->shuffle()->values();

        $nextEmployeeId = static function () use (&$availableEmployeeIds): int {
            return (int) $availableEmployeeIds->shift();
        };

        // Create pending salaries
        for ($j = 0; $j < $pendingSalaries; $j++) {
            $salary = Salary::create([
                'user_id' => $nextEmployeeId(),
                'year' => $year,
                'month' => $month,
                'base_salary' => rand(5000, 15000),
                'allowances' => rand(100, 1000),
                'deductions' => rand(50, 500),
                'overtime_amount' => rand(0, 800),
                'bonus' => rand(0, 1000),
                'total_salary' => rand(6000, 18000),
                'status' => 'pending',
            ]);
            $salaries[] = $salary;
        }

        // Create approved salaries
        for ($j = 0; $j < $approvedSalaries; $j++) {
            $salary = Salary::create([
                'user_id' => $nextEmployeeId(),
                'year' => $year,
                'month' => $month,
                'base_salary' => rand(5000, 15000),
                'allowances' => rand(100, 1000),
                'deductions' => rand(50, 500),
                'overtime_amount' => rand(0, 800),
                'bonus' => rand(0, 1000),
                'total_salary' => rand(6000, 18000),
                'status' => 'approved',
                'approved_by' => Auth::id(),
                'approved_at' => now(),
            ]);
            $salaries[] = $salary;
        }

        // Create paid salaries
        for ($j = 0; $j < $paidSalaries; $j++) {
            $totalSalary = rand(6000, 18000);
            $totalPaidAmount += $totalSalary;

            $salary = Salary::create([
                'user_id' => $nextEmployeeId(),
                'year' => $year,
                'month' => $month,
                'base_salary' => rand(5000, 15000),
                'allowances' => rand(100, 1000),
                'deductions' => rand(50, 500),
                'overtime_amount' => rand(0, 800),
                'bonus' => rand(0, 1000),
                'total_salary' => $totalSalary,
                'status' => 'paid',
                'approved_by' => Auth::id(),
                'approved_at' => now(),
                'paid_at' => now(),
            ]);
            $salaries[] = $salary;
        }

        // Act: Get dashboard statistics
        $response = $this->getJson('/hr/dashboard');

        // Assert: Verify response success
        $response->assertStatus(200);

        // Property: Salary statistics must match actual data
        $dashboardData = $response->json('data');

        $this->assertEquals(
            $pendingSalaries,
            $dashboardData['pending_salaries'],
            'Pending salaries count must be accurate'
        );

        $this->assertEquals(
            $approvedSalaries,
            $dashboardData['approved_salaries'],
            'Approved salaries count must be accurate'
        );

        $this->assertEquals(
            $paidSalaries,
            $dashboardData['paid_salaries'],
            'Paid salaries count must be accurate'
        );

        $this->assertEquals(
            $totalPaidAmount,
            $dashboardData['total_paid_amount'],
            'Total paid amount must be accurate'
        );

        // Clean up for next iteration
        foreach ($salaries as $salary) {
            $salary->delete();
        }
        foreach ($employees as $employee) {
            $employee->delete();
        }
    }
}
