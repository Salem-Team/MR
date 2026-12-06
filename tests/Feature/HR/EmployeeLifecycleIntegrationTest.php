<?php

namespace Tests\Feature\HR;

use App\Models\Appreciation;
use App\Models\Attendance;
use App\Models\AwardType;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Leave;
use App\Models\LeaveType;
use App\Models\Salary;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Integration Test: Complete Employee Lifecycle
 *
 * Tests the complete employee lifecycle from hiring to termination
 */
class EmployeeLifecycleIntegrationTest extends TestCase
{
    protected $admin;

    protected $hrManager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Obsolete vs Inertia+RBAC HR controllers; needs rewrite.');

        // Create admin and HR manager for authentication
        $this->admin = User::factory()->create([
            'role' => 'admin',
            'employee_code' => 'ADMIN001',
        ]);

        $this->hrManager = User::factory()->create([
            'role' => 'hr_manager',
            'employee_code' => 'HRM001',
        ]);
    }

    /**
     * Test complete employee lifecycle workflow
     */
    #[Test]
    public function test_complete_employee_lifecycle_workflow()
    {
        // Step 1: Employee Hiring Process
        Auth::login($this->admin);

        $department = Department::factory()->create([
            'name' => 'Engineering',
            'code' => 'ENG',
        ]);

        $designation = Designation::factory()->create([
            'name' => 'Software Developer',
            'level' => 'mid',
        ]);

        // Create new employee
        $employeeData = [
            'name' => 'John Doe',
            'email' => 'john.doe@company.com',
            'role' => 'employee',
            'designation_id' => $designation->id,
            'phone' => '+1234567890',
            'date_of_birth' => '1990-01-15',
            'joining_date' => Carbon::now()->format('Y-m-d'),
            'employment_type' => 'full_time',
            'salary' => 8000.00,
            'status' => 'active',
            'address' => '123 Main St, City, State',
        ];

        $response = $this->postJson('/hr/employees', $employeeData);
        $response->assertStatus(201);

        $employee = User::where('email', $employeeData['email'])->first();
        $this->assertNotNull($employee);
        $this->assertNotNull($employee->employee_code);

        // Step 2: Employee Onboarding - Set up leave balances
        $leaveTypes = LeaveType::factory()->count(3)->create();

        foreach ($leaveTypes as $leaveType) {
            $employee->leaveBalances()->create([
                'leave_type_id' => $leaveType->id,
                'year' => Carbon::now()->year,
                'allocated_days' => $leaveType->max_days,
                'used_days' => 0,
                'remaining_days' => $leaveType->max_days,
            ]);
        }

        // Step 3: Daily Work - Attendance Tracking
        Auth::login($employee);

        // Simulate 30 days of work
        for ($day = 1; $day <= 30; $day++) {
            $workDate = Carbon::now()->startOfMonth()->addDays($day - 1);

            // Skip weekends
            if ($workDate->isWeekend()) {
                continue;
            }

            // Check in
            $checkInResponse = $this->postJson('/hr/attendance/check-in', [
                'work_from' => 'office',
                'notes' => "Day {$day} check-in",
            ]);

            if ($checkInResponse->status() === 200) {
                // Simulate work day and check out
                $attendance = Attendance::where('user_id', $employee->id)
                    ->whereDate('date', $workDate)
                    ->first();

                if ($attendance) {
                    $attendance->update([
                        'check_out' => $workDate->copy()->setTime(17, rand(0, 30)),
                        'status' => 'present',
                    ]);
                    $attendance->calculateTotalHours();
                }
            }
        }

        // Verify attendance records
        $attendanceCount = Attendance::where('user_id', $employee->id)->count();
        $this->assertGreaterThan(0, $attendanceCount);

        // Step 4: Leave Request and Approval
        $leaveType = $leaveTypes->first();

        $leaveResponse = $this->postJson('/hr/leaves', [
            'leave_type_id' => $leaveType->id,
            'start_date' => Carbon::now()->addDays(10)->format('Y-m-d'),
            'end_date' => Carbon::now()->addDays(12)->format('Y-m-d'),
            'reason' => 'Personal vacation',
        ]);
        $leaveResponse->assertStatus(201);

        $leave = Leave::where('user_id', $employee->id)->first();
        $this->assertNotNull($leave);
        $this->assertEquals('pending', $leave->status);

        // HR Manager approves leave
        Auth::login($this->hrManager);
        $approveResponse = $this->postJson("/hr/leaves/{$leave->id}/approve");
        $approveResponse->assertStatus(200);

        $leave->refresh();
        $this->assertEquals('approved', $leave->status);

        // Step 5: Performance Recognition
        $awardType = AwardType::factory()->create([
            'name' => 'Employee of the Month',
            'value' => 500,
        ]);

        $appreciationResponse = $this->postJson('/hr/appreciations', [
            'user_id' => $employee->id,
            'award_type_id' => $awardType->id,
            'title' => 'Outstanding Performance',
            'description' => 'Excellent work on the project',
            'value' => 500,
            'award_date' => Carbon::now()->format('Y-m-d'),
            'is_public' => true,
        ]);
        $appreciationResponse->assertStatus(201);

        $appreciation = Appreciation::where('user_id', $employee->id)->first();
        $this->assertNotNull($appreciation);

        // Step 6: Salary Processing
        Auth::login($this->admin);

        $salaryResponse = $this->postJson('/hr/salaries/calculate', [
            'user_id' => $employee->id,
            'month' => Carbon::now()->format('Y-m'),
        ]);
        $salaryResponse->assertStatus(200);

        $salary = Salary::where('user_id', $employee->id)
            ->where('month', Carbon::now()->format('Y-m'))
            ->first();

        $this->assertNotNull($salary);
        $this->assertEquals($employee->salary, $salary->base_salary);
        $this->assertGreaterThan(0, $salary->bonus); // Should include appreciation value

        // Approve salary
        $approveSalaryResponse = $this->postJson("/hr/salaries/{$salary->id}/approve");
        $approveSalaryResponse->assertStatus(200);

        $salary->refresh();
        $this->assertEquals('approved', $salary->status);

        // Step 7: Employee Status Change (Promotion)
        $seniorDesignation = Designation::factory()->create([
            'name' => 'Senior Software Developer',
            'level' => 'senior',
        ]);

        $promotionResponse = $this->putJson("/hr/employees/{$employee->id}", [
            'designation_id' => $seniorDesignation->id,
            'salary' => 10000.00,
        ]);
        $promotionResponse->assertStatus(200);

        $employee->refresh();
        $this->assertEquals($seniorDesignation->id, $employee->designation_id);
        $this->assertEquals(10000.00, $employee->salary);

        // Step 8: Employee Termination
        $terminationResponse = $this->postJson("/hr/employees/{$employee->id}/terminate", [
            'termination_reason' => 'Resignation',
            'last_working_day' => Carbon::now()->addDays(30)->format('Y-m-d'),
        ]);
        $terminationResponse->assertStatus(200);

        $employee->refresh();
        $this->assertEquals('terminated', $employee->status);

        // Verify complete lifecycle data integrity
        $this->assertGreaterThan(0, $employee->attendances()->count());
        $this->assertGreaterThan(0, $employee->leaves()->count());
        $this->assertGreaterThan(0, $employee->appreciations()->count());
        $this->assertGreaterThan(0, $employee->salaries()->count());

        // Verify historical data is preserved
        $this->assertNotNull($employee->joining_date);
        $this->assertNotNull($employee->employee_code);
        $this->assertEquals('terminated', $employee->status);
    }

    /**
     * Test employee reactivation workflow
     */
    #[Test]
    public function test_employee_reactivation_workflow()
    {
        // Arrange
        Auth::login($this->admin);

        $employee = User::factory()->create([
            'role' => 'employee',
            'status' => 'terminated',
            'employee_code' => 'EMP001',
        ]);

        // Act - Reactivate employee
        $reactivationResponse = $this->postJson("/hr/employees/{$employee->id}/reactivate", [
            'reactivation_reason' => 'Rehired after resignation',
            'new_joining_date' => Carbon::now()->format('Y-m-d'),
            'new_salary' => 9000.00,
        ]);

        // Assert
        $reactivationResponse->assertStatus(200);

        $employee->refresh();
        $this->assertEquals('active', $employee->status);
        $this->assertEquals(9000.00, $employee->salary);
    }

    /**
     * Test bulk employee operations
     */
    #[Test]
    public function test_bulk_employee_operations()
    {
        // Arrange
        Auth::login($this->admin);

        $employees = User::factory()->count(5)->create([
            'role' => 'employee',
            'status' => 'active',
        ]);

        $awardType = AwardType::factory()->create();

        // Act - Bulk appreciation
        $bulkAppreciationResponse = $this->postJson('/hr/appreciations/bulk', [
            'user_ids' => $employees->pluck('id')->toArray(),
            'award_type_id' => $awardType->id,
            'title' => 'Team Achievement Award',
            'description' => 'Excellent team performance',
            'value' => 300,
            'award_date' => Carbon::now()->format('Y-m-d'),
            'is_public' => true,
        ]);

        // Assert
        $bulkAppreciationResponse->assertStatus(200);

        foreach ($employees as $employee) {
            $this->assertTrue(
                Appreciation::where('user_id', $employee->id)
                    ->where('title', 'Team Achievement Award')
                    ->exists()
            );
        }

        // Act - Bulk salary calculation
        $bulkSalaryResponse = $this->postJson('/hr/salaries/bulk-calculate', [
            'user_ids' => $employees->pluck('id')->toArray(),
            'month' => Carbon::now()->format('Y-m'),
        ]);

        // Assert
        $bulkSalaryResponse->assertStatus(200);

        foreach ($employees as $employee) {
            $this->assertTrue(
                Salary::where('user_id', $employee->id)
                    ->where('month', Carbon::now()->format('Y-m'))
                    ->exists()
            );
        }
    }

    /**
     * Test employee data consistency across modules
     */
    #[Test]
    public function test_employee_data_consistency_across_modules()
    {
        // Arrange
        Auth::login($this->admin);

        $employee = User::factory()->create([
            'role' => 'employee',
            'status' => 'active',
            'salary' => 7000.00,
        ]);

        // Create data across all HR modules
        $attendance = Attendance::factory()->create(['user_id' => $employee->id]);
        $leave = Leave::factory()->create(['user_id' => $employee->id]);
        $appreciation = Appreciation::factory()->create(['user_id' => $employee->id]);
        $salary = Salary::factory()->create(['user_id' => $employee->id]);

        // Act - Update employee information
        $updateResponse = $this->putJson("/hr/employees/{$employee->id}", [
            'name' => 'Updated Name',
            'salary' => 8000.00,
        ]);

        // Assert
        $updateResponse->assertStatus(200);

        $employee->refresh();
        $this->assertEquals('Updated Name', $employee->name);
        $this->assertEquals(8000.00, $employee->salary);

        // Verify relationships are maintained
        $this->assertEquals($employee->id, $attendance->user_id);
        $this->assertEquals($employee->id, $leave->user_id);
        $this->assertEquals($employee->id, $appreciation->user_id);
        $this->assertEquals($employee->id, $salary->user_id);

        // Verify data integrity across modules
        $this->assertInstanceOf(User::class, $attendance->user);
        $this->assertInstanceOf(User::class, $leave->user);
        $this->assertInstanceOf(User::class, $appreciation->user);
        $this->assertInstanceOf(User::class, $salary->user);
    }
}
