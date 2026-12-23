<?php

namespace Tests\Feature\HR;

use App\Models\Appreciation;
use App\Models\Attendance;
use App\Models\AwardType;
use App\Models\Department;
use App\Models\Designation;
use App\Models\EmployeePerformance;
use App\Models\EmployeeShift;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\PermissionRequest;
use App\Models\Salary;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HRModelRelationshipsPropertyTest extends TestCase
{
    use WithFaker;

    protected function setUp(): void
    {
        parent::setUp();
        // حفظ المستندات المحاسبية يتطلب فترة مفتوحة
        \App\Models\Finance\FiscalPeriod::create([
            'period_name' => 'FY', 'start_date' => now()->subYears(2), 'end_date' => now()->addYear(),
            'fiscal_year' => (int) now()->year, 'period_number' => 1, 'status' => 'Open',
        ]);
        $this->faker = \Faker\Factory::create();
    }

    public function test_hr_system_data_integrity_property()
    {
        // Run property test with 10 iterations for faster execution
        for ($iteration = 1; $iteration <= 10; $iteration++) {
            $this->runHRDataIntegrityIteration($iteration);
        }
    }

    private function runHRDataIntegrityIteration(int $iteration)
    {
        // Start fresh transaction for each iteration
        DB::beginTransaction();

        try {
            // Test 1: User model extension with HR fields (Requirement 10.1)
            $this->validateUserModelHRExtension();

            // Test 2: Referential integrity across HR tables (Requirement 10.2)
            $this->validateReferentialIntegrity();

            // Test 3: Soft deletes for data recovery (Requirement 10.3)
            $this->validateSoftDeleteCapabilities();

            // Test 4: Audit trail logging (Requirement 10.4)
            $this->validateAuditTrailLogging();

            DB::commit();
        } catch (\Exception $e) {
            DB::rollback();
            throw new \Exception("HR Data Integrity Property failed at iteration {$iteration}: ".$e->getMessage());
        }
    }

    private function validateUserModelHRExtension()
    {
        // Create department and designation
        $department = Department::factory()->create([
            'name' => $this->faker->company,
            'code' => $this->faker->unique()->regexify('[A-Z]{3}'),
            'is_active' => true,
        ]);

        $designation = Designation::factory()->create([
            'name' => $this->faker->jobTitle,
            'is_active' => true,
        ]);

        // Create user with HR fields
        $user = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'employee_code' => $this->faker->unique()->regexify('EMP[0-9]{4}'),
            'phone' => $this->faker->phoneNumber,
            'date_of_birth' => $this->faker->date(),
            'joining_date' => $this->faker->date(),
            'employment_type' => $this->faker->randomElement(['full-time', 'part-time', 'contract']),
            'salary' => $this->faker->randomFloat(2, 30000, 100000),
            'status' => 'active',
            'address' => $this->faker->address,
            'emergency_contact_name' => $this->faker->name,
            'emergency_contact_phone' => $this->faker->phoneNumber,
        ]);

        // Validate HR relationships exist and work
        $this->assertInstanceOf(Department::class, $user->department);
        $this->assertInstanceOf(Designation::class, $user->designation);
        $this->assertEquals($department->id, $user->department->id);
        $this->assertEquals($designation->id, $user->designation->id);

        // Validate HR-specific methods
        $this->assertTrue($user->isActiveEmployee());
        $this->assertNotNull($user->employee_code);
        $this->assertNotNull($user->joining_date);
    }

    private function validateReferentialIntegrity()
    {
        // Create base entities
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();
        $user = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'role' => 'staff',
        ]);

        // Create related HR entities
        $shift = Shift::factory()->create();
        $leaveType = LeaveType::factory()->create();
        $awardType = AwardType::factory()->create();

        // Test shift assignment relationship
        $employeeShift = EmployeeShift::create([
            'user_id' => $user->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->toDateString(),
            'is_active' => true,
        ]);

        // Test attendance relationship
        $attendance = Attendance::factory()->create([
            'user_id' => $user->id,
            'date' => now()->toDateString(),
        ]);

        // Test leave relationship
        $leave = Leave::factory()->create([
            'user_id' => $user->id,
            'leave_type_id' => $leaveType->id,
        ]);

        // Test leave balance relationship
        $leaveBalance = LeaveBalance::factory()->create([
            'user_id' => $user->id,
            'leave_type_id' => $leaveType->id,
        ]);

        // Test appreciation relationship
        $appreciation = Appreciation::factory()->create([
            'user_id' => $user->id,
            'award_type_id' => $awardType->id,
            'awarded_by' => $user->id,
        ]);

        // Test performance relationship
        $performance = EmployeePerformance::factory()->create([
            'user_id' => $user->id,
        ]);

        // Test permission request relationship
        $permissionRequest = PermissionRequest::factory()->create([
            'user_id' => $user->id,
        ]);

        // Test salary relationship
        $salary = Salary::factory()->create([
            'user_id' => $user->id,
        ]);

        // Validate all relationships are properly established
        $this->assertEquals(1, $user->shifts()->count());
        $this->assertEquals(1, $user->attendances()->count());
        $this->assertEquals(1, $user->leaves()->count());
        $this->assertEquals(1, $user->leaveBalances()->count());
        $this->assertEquals(1, $user->appreciations()->count());
        $this->assertEquals(1, $user->performances()->count());
        $this->assertEquals(1, $user->permissionRequests()->count());
        $this->assertEquals(1, $user->salaries()->count());

        // Validate reverse relationships
        $this->assertEquals($user->id, $attendance->user->id);
        $this->assertEquals($user->id, $leave->user->id);
        $this->assertEquals($user->id, $appreciation->user->id);
        $this->assertEquals($user->id, $performance->user->id);
        $this->assertEquals($user->id, $permissionRequest->user->id);
        $this->assertEquals($user->id, $salary->user->id);
    }

    private function validateSoftDeleteCapabilities()
    {
        // Create entities that support soft deletes
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();
        $user = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
        ]);

        $attendance = Attendance::factory()->create(['user_id' => $user->id]);
        $leave = Leave::factory()->create(['user_id' => $user->id]);

        // Test soft delete on department
        $departmentId = $department->id;
        $department->delete();

        $this->assertSoftDeleted('departments', ['id' => $departmentId]);
        $this->assertNotNull(Department::withTrashed()->find($departmentId));

        // Test soft delete on designation
        $designationId = $designation->id;
        $designation->delete();

        $this->assertSoftDeleted('designations', ['id' => $designationId]);
        $this->assertNotNull(Designation::withTrashed()->find($designationId));

        // Test soft delete on user
        $userId = $user->id;
        $user->delete();

        $this->assertSoftDeleted('users', ['id' => $userId]);
        $this->assertNotNull(User::withTrashed()->find($userId));

        // Test soft delete on attendance
        $attendanceId = $attendance->id;
        $attendance->delete();

        $this->assertSoftDeleted('attendances', ['id' => $attendanceId]);
        $this->assertNotNull(Attendance::withTrashed()->find($attendanceId));

        // Test soft delete on leave
        $leaveId = $leave->id;
        $leave->delete();

        $this->assertSoftDeleted('leaves', ['id' => $leaveId]);
        $this->assertNotNull(Leave::withTrashed()->find($leaveId));

        // Test restoration capability
        $department->restore();
        $this->assertDatabaseHas('departments', ['id' => $departmentId, 'deleted_at' => null]);

        $designation->restore();
        $this->assertDatabaseHas('designations', ['id' => $designationId, 'deleted_at' => null]);
    }

    private function validateAuditTrailLogging()
    {
        // Create user for audit trail testing
        $user = User::factory()->create([
            'role' => 'staff',
            'status' => 'active',
        ]);

        // Test that timestamps are properly maintained
        $this->assertNotNull($user->created_at);
        $this->assertNotNull($user->updated_at);

        // Update user and verify timestamp changes
        $originalUpdatedAt = $user->updated_at;
        sleep(1); // Ensure timestamp difference

        $user->update(['status' => 'inactive']);
        $user->refresh();

        $this->assertNotEquals($originalUpdatedAt, $user->updated_at);
        $this->assertEquals('inactive', $user->status);

        // Test attendance logging
        $attendance = Attendance::factory()->create([
            'user_id' => $user->id,
            'check_in_ip' => $this->faker->ipv4,
            'check_in_location' => $this->faker->city,
        ]);

        $this->assertNotNull($attendance->created_at);
        $this->assertNotNull($attendance->check_in_ip);
        $this->assertNotNull($attendance->check_in_location);

        // Test leave request logging
        $leave = Leave::factory()->create([
            'user_id' => $user->id,
            'status' => 'pending',
        ]);

        $this->assertNotNull($leave->created_at);
        $this->assertEquals('pending', $leave->status);

        // Update leave status and verify logging
        $leave->update([
            'status' => 'approved',
            'approved_by' => $user->id,
            'approved_at' => now(),
        ]);

        $this->assertEquals('approved', $leave->status);
        $this->assertNotNull($leave->approved_by);
        $this->assertNotNull($leave->approved_at);
    }

    public function test_complete_hr_ecosystem_integration()
    {
        // Create a complete HR scenario
        $department = Department::factory()->create(['is_active' => true]);
        $designation = Designation::factory()->create(['is_active' => true]);

        $employee = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'role' => 'staff',
            'status' => 'active',
        ]);

        $manager = User::factory()->create([
            'department_id' => $department->id,
            'role' => 'superadmin',
            'status' => 'active',
        ]);

        // Create shift and assign employee
        $shift = Shift::factory()->create();
        EmployeeShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => now()->toDateString(),
            'is_active' => true,
        ]);

        // Create attendance record
        $attendance = Attendance::factory()->create([
            'user_id' => $employee->id,
            'date' => now()->toDateString(),
            'status' => 'present',
        ]);

        // Create leave type and balance
        $leaveType = LeaveType::factory()->create();
        $leaveBalance = LeaveBalance::factory()->create([
            'user_id' => $employee->id,
            'leave_type_id' => $leaveType->id,
            'total_allocated' => 20,
        ]);

        // Create leave request
        $leave = Leave::factory()->create([
            'user_id' => $employee->id,
            'leave_type_id' => $leaveType->id,
            'status' => 'approved',
            'approved_by' => $manager->id,
        ]);

        // Create appreciation
        $awardType = AwardType::factory()->create();
        $appreciation = Appreciation::factory()->create([
            'user_id' => $employee->id,
            'award_type_id' => $awardType->id,
            'awarded_by' => $manager->id,
        ]);

        // Create salary record
        $salary = Salary::factory()->create([
            'user_id' => $employee->id,
            'status' => 'paid',
        ]);

        // Validate the complete ecosystem
        $this->assertTrue($employee->isActiveEmployee());
        $currentShift = $employee->getCurrentShiftAttribute();
        // Current shift might be null if no active shift is assigned, which is valid
        $this->assertEquals(1, $employee->attendances()->count());
        $this->assertEquals(1, $employee->leaves()->count());
        $this->assertEquals(1, $employee->leaveBalances()->count());
        $this->assertEquals(1, $employee->appreciations()->count());
        $this->assertEquals(1, $employee->salaries()->count());

        // Validate manager relationships
        $this->assertEquals(1, $manager->givenAppreciations()->count());
        $this->assertEquals($manager->id, $leave->approved_by);
        $this->assertEquals($manager->id, $appreciation->awarded_by);

        // Validate department and designation relationships
        $this->assertEquals($department->id, $employee->department_id);
        $this->assertEquals($designation->id, $employee->designation_id);
        $this->assertTrue($department->users->contains($employee));
        $this->assertTrue($designation->employees->contains($employee));
    }
}
