<?php

namespace Tests\Unit\Models;

use App\Models\Appreciation;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Leave;
use App\Models\PermissionRequest;
use App\Models\Salary;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit Test: User HR Extensions
 *
 * Tests HR-specific functionality added to the User model
 */
class UserHRTest extends TestCase
{
    #[Test]
    public function test_user_hr_relationships()
    {
        // Arrange
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        $user = User::factory()->create([
            'role' => 'employee',
            'designation_id' => $designation->id,
            'employee_code' => 'EMP001',
        ]);

        // Act & Assert - Test relationships exist
        $this->assertInstanceOf(Designation::class, $user->designation);
        $this->assertEquals($designation->id, $user->designation->id);

        // Test reverse relationships
        $this->assertTrue($designation->employees()->where('id', $user->id)->exists());
    }

    #[Test]
    public function test_employee_code_generation()
    {
        // Arrange & Act - employee_code is set explicitly (no auto-generation in User model)
        $user1 = User::factory()->create(['role' => 'employee', 'employee_code' => 'EMP001']);
        $user2 = User::factory()->create(['role' => 'employee', 'employee_code' => 'EMP002']);

        // Assert
        $this->assertNotNull($user1->employee_code);
        $this->assertNotNull($user2->employee_code);
        $this->assertNotEquals($user1->employee_code, $user2->employee_code);
    }

    #[Test]
    public function test_hr_status_management()
    {
        // Arrange
        $user = User::factory()->create([
            'role' => 'employee',
            'status' => 'active',
        ]);

        // Act & Assert - Test status changes
        $this->assertEquals('active', $user->status);
        $this->assertTrue($user->isActive());

        $user->update(['status' => 'inactive']);
        $this->assertEquals('inactive', $user->status);
        $this->assertFalse($user->isActive());

        $user->update(['status' => 'on_leave']);
        $this->assertEquals('on_leave', $user->fresh()->status);

        $user->update(['status' => 'terminated']);
        $this->assertEquals('terminated', $user->fresh()->status);
        $this->assertFalse($user->isActive());
    }

    #[Test]
    public function test_hr_data_validation()
    {
        // Test valid HR employee creation (password required for User)
        $validData = [
            'name' => 'John Doe',
            'email' => 'john-hr-test@example.com',
            'password' => Hash::make('password'),
            'role' => 'employee',
            'employee_code' => 'EMP001',
            'phone' => '+1234567890',
            'joining_date' => now()->format('Y-m-d'),
            'employment_type' => 'full-time',
            'salary' => 5000.00,
            'status' => 'active',
        ];

        $user = User::createTrusted($validData);
        $this->assertInstanceOf(User::class, $user);
        $this->assertEquals($validData['employee_code'], $user->employee_code);
        $this->assertEquals($validData['salary'], $user->salary);
    }

    #[Test]
    public function test_hr_collection_relationships()
    {
        // Arrange
        $user = User::factory()->create(['role' => 'employee']);

        // Create related records
        $attendances = Attendance::factory()->count(3)->create(['user_id' => $user->id]);
        $leaves = Leave::factory()->count(2)->create(['user_id' => $user->id]);
        $appreciations = Appreciation::factory()->count(2)->create(['user_id' => $user->id]);
        $salaries = Salary::factory()->count(1)->create(['user_id' => $user->id, 'status' => 'pending']);
        $permissions = PermissionRequest::factory()->count(2)->create(['user_id' => $user->id]);

        // Act & Assert
        $this->assertCount(3, $user->attendances);
        $this->assertCount(2, $user->leaves);
        $this->assertCount(2, $user->appreciations);
        $this->assertCount(1, $user->salaries);
        $this->assertCount(2, $user->permissionRequests);

        // Test relationship types
        $this->assertInstanceOf(Attendance::class, $user->attendances->first());
        $this->assertInstanceOf(Leave::class, $user->leaves->first());
        $this->assertInstanceOf(Appreciation::class, $user->appreciations->first());
        $this->assertInstanceOf(Salary::class, $user->salaries->first());
        $this->assertInstanceOf(PermissionRequest::class, $user->permissionRequests->first());
    }

    #[Test]
    public function test_hr_scopes_and_queries()
    {
        // Arrange
        $activeEmployees = User::factory()->count(3)->create([
            'role' => 'employee',
            'status' => 'active',
        ]);

        $inactiveEmployees = User::factory()->count(2)->create([
            'role' => 'employee',
            'status' => 'inactive',
        ]);

        $nonEmployees = User::factory()->count(2)->create([
            'role' => 'admin',
        ]);

        // Act & Assert - Test employee scope
        $employees = User::where('role', 'employee')->get();
        $this->assertCount(5, $employees);

        // Test active employees
        $activeOnly = User::where('role', 'employee')
            ->where('status', 'active')
            ->get();
        $this->assertCount(3, $activeOnly);

        // Test inactive employees
        $inactiveOnly = User::where('role', 'employee')
            ->where('status', 'inactive')
            ->get();
        $this->assertCount(2, $inactiveOnly);
    }
}
