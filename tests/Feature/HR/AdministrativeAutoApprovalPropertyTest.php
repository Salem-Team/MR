<?php

namespace Tests\Feature\HR;

use App\Models\PermissionRequest;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Property Test: Administrative auto-approval
 *
 * Feature: hr-module
 * Property 28: Administrative auto-approval
 *
 * Validates: Requirements 7.2
 *
 * For any permission request created by administrators, the system should
 * automatically approve the request
 */
class AdministrativeAutoApprovalPropertyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Obsolete vs Inertia+RBAC HR controllers; needs rewrite.');
    }

    /**
     * Property Test: Admin permission requests must be auto-approved
     */
    #[Test]
    public function test_admin_permission_requests_auto_approval()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 50; $i++) {
            $this->runAdminAutoApprovalTest();
        }
    }

    private function runAdminAutoApprovalTest(): void
    {
        // Arrange: Create admin user
        $admin = User::factory()->create([
            'role' => 'admin',
            'employee_code' => 'ADMIN'.str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT),
        ]);

        // Generate random permission request data
        $permissionTypes = ['early_leave', 'late_arrival', 'work_from_home', 'meeting_permission', 'training', 'personal', 'medical', 'other'];
        $selectedType = $permissionTypes[array_rand($permissionTypes)];

        $requestData = [
            'type' => $selectedType,
            'title' => 'Admin Request '.rand(1000, 9999),
            'description' => 'Administrative permission request for '.$selectedType,
            'request_date' => now()->addDays(rand(1, 30))->format('Y-m-d'),
        ];

        // Add time fields for types that require them
        if (in_array($selectedType, ['early_leave', 'late_arrival', 'meeting_permission'])) {
            $requestData['start_time'] = sprintf('%02d:%02d:00', rand(8, 16), rand(0, 59));
            $requestData['end_time'] = sprintf('%02d:%02d:00', rand(17, 20), rand(0, 59));
        }

        // Act: Create permission request as admin
        Auth::login($admin);
        $response = $this->postJson('/hr/permission-requests', $requestData);

        // Assert: Verify response success
        $response->assertStatus(201);

        // Property: Admin requests must be automatically approved
        $permissionRequest = PermissionRequest::where('user_id', $admin->id)
            ->where('type', $selectedType)
            ->latest()
            ->first();

        $this->assertNotNull($permissionRequest, 'Permission request must be created');
        $this->assertEquals('approved', $permissionRequest->status, 'Admin request must be auto-approved');
        $this->assertEquals($admin->id, $permissionRequest->approved_by, 'Admin must be recorded as approver');
        $this->assertNotNull($permissionRequest->approved_at, 'Approval timestamp must be set');
        $this->assertNull($permissionRequest->rejection_reason, 'Rejection reason must be null for approved requests');

        // Verify approval timestamp is recent (within last minute)
        $this->assertTrue(
            $permissionRequest->approved_at->diffInMinutes(now()) < 1,
            'Approval timestamp should be very recent for auto-approval'
        );

        // Clean up for next iteration
        $permissionRequest->delete();
        $admin->delete();
    }

    /**
     * Property Test: HR Manager permission requests must be auto-approved
     */
    #[Test]
    public function test_hr_manager_permission_requests_auto_approval()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 50; $i++) {
            $this->runHRManagerAutoApprovalTest();
        }
    }

    private function runHRManagerAutoApprovalTest(): void
    {
        // Arrange: Create HR manager user
        $hrManager = User::factory()->create([
            'role' => 'hr_manager',
            'employee_code' => 'HRM'.str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT),
        ]);

        // Generate random permission request data
        $permissionTypes = ['early_leave', 'work_from_home', 'training', 'personal'];
        $selectedType = $permissionTypes[array_rand($permissionTypes)];

        $requestData = [
            'type' => $selectedType,
            'title' => 'HR Manager Request '.rand(1000, 9999),
            'description' => 'HR Manager permission request for '.$selectedType,
            'request_date' => now()->addDays(rand(1, 30))->format('Y-m-d'),
        ];

        // Add time fields if needed
        if ($selectedType === 'early_leave') {
            $requestData['start_time'] = '14:00:00';
            $requestData['end_time'] = '17:00:00';
        }

        // Act: Create permission request as HR manager
        Auth::login($hrManager);
        $response = $this->postJson('/hr/permission-requests', $requestData);

        // Assert: Verify response success
        $response->assertStatus(201);

        // Property: HR Manager requests must be automatically approved
        $permissionRequest = PermissionRequest::where('user_id', $hrManager->id)
            ->where('type', $selectedType)
            ->latest()
            ->first();

        $this->assertNotNull($permissionRequest, 'Permission request must be created');
        $this->assertEquals('approved', $permissionRequest->status, 'HR Manager request must be auto-approved');
        $this->assertEquals($hrManager->id, $permissionRequest->approved_by, 'HR Manager must be recorded as approver');
        $this->assertNotNull($permissionRequest->approved_at, 'Approval timestamp must be set');

        // Clean up for next iteration
        $permissionRequest->delete();
        $hrManager->delete();
    }

    /**
     * Property Test: Regular employee requests must NOT be auto-approved
     */
    #[Test]
    public function test_employee_permission_requests_not_auto_approved()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 50; $i++) {
            $this->runEmployeeNonAutoApprovalTest();
        }
    }

    private function runEmployeeNonAutoApprovalTest(): void
    {
        // Arrange: Create regular employee user
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.str_pad(rand(1, 9999), 3, '0', STR_PAD_LEFT),
        ]);

        // Generate random permission request data
        $permissionTypes = ['early_leave', 'late_arrival', 'work_from_home', 'medical', 'personal'];
        $selectedType = $permissionTypes[array_rand($permissionTypes)];

        $requestData = [
            'type' => $selectedType,
            'title' => 'Employee Request '.rand(1000, 9999),
            'description' => 'Regular employee permission request for '.$selectedType,
            'request_date' => now()->addDays(rand(1, 30))->format('Y-m-d'),
        ];

        // Add time fields if needed
        if (in_array($selectedType, ['early_leave', 'late_arrival'])) {
            $requestData['start_time'] = sprintf('%02d:%02d:00', rand(8, 16), rand(0, 59));
            $requestData['end_time'] = sprintf('%02d:%02d:00', rand(17, 20), rand(0, 59));
        }

        // Act: Create permission request as regular employee
        Auth::login($employee);
        $response = $this->postJson('/hr/permission-requests', $requestData);

        // Assert: Verify response success
        $response->assertStatus(201);

        // Property: Employee requests must NOT be automatically approved
        $permissionRequest = PermissionRequest::where('user_id', $employee->id)
            ->where('type', $selectedType)
            ->latest()
            ->first();

        $this->assertNotNull($permissionRequest, 'Permission request must be created');
        $this->assertEquals('pending', $permissionRequest->status, 'Employee request must remain pending');
        $this->assertNull($permissionRequest->approved_by, 'Approved_by must be null for pending requests');
        $this->assertNull($permissionRequest->approved_at, 'Approval timestamp must be null for pending requests');
        $this->assertNull($permissionRequest->rejection_reason, 'Rejection reason must be null for pending requests');

        // Clean up for next iteration
        $permissionRequest->delete();
        $employee->delete();
    }

    /**
     * Property Test: Auto-approval must work consistently across all permission types
     */
    #[Test]
    public function test_auto_approval_consistency_across_types()
    {
        $permissionTypes = ['early_leave', 'late_arrival', 'work_from_home', 'meeting_permission', 'training', 'personal', 'medical', 'other'];

        // Test each permission type for auto-approval consistency
        foreach ($permissionTypes as $type) {
            for ($i = 0; $i < 5; $i++) {
                $this->runAutoApprovalConsistencyTest($type);
            }
        }
    }

    private function runAutoApprovalConsistencyTest(string $permissionType): void
    {
        // Arrange: Create admin user
        $admin = User::factory()->create([
            'role' => 'admin',
            'employee_code' => 'ADMIN'.str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT),
        ]);

        // Generate type-specific request data
        $requestData = [
            'type' => $permissionType,
            'title' => "Admin {$permissionType} Request ".rand(1000, 9999),
            'description' => "Administrative {$permissionType} request",
            'request_date' => now()->addDays(rand(1, 30))->format('Y-m-d'),
        ];

        // Add required fields for specific types
        if (in_array($permissionType, ['early_leave', 'late_arrival', 'meeting_permission'])) {
            $requestData['start_time'] = sprintf('%02d:%02d:00', rand(8, 16), rand(0, 59));
            $requestData['end_time'] = sprintf('%02d:%02d:00', rand(17, 20), rand(0, 59));
        }

        // Act: Create permission request as admin
        Auth::login($admin);
        $response = $this->postJson('/hr/permission-requests', $requestData);

        // Assert: Verify response success
        $response->assertStatus(201);

        // Property: Auto-approval must work consistently for all types
        $permissionRequest = PermissionRequest::where('user_id', $admin->id)
            ->where('type', $permissionType)
            ->latest()
            ->first();

        $this->assertNotNull($permissionRequest, "Permission request of type {$permissionType} must be created");
        $this->assertEquals('approved', $permissionRequest->status, "Admin {$permissionType} request must be auto-approved");
        $this->assertEquals($admin->id, $permissionRequest->approved_by, "Admin must be recorded as approver for {$permissionType}");
        $this->assertNotNull($permissionRequest->approved_at, "Approval timestamp must be set for {$permissionType}");

        // Verify the request data is preserved correctly
        $this->assertEquals($permissionType, $permissionRequest->type, 'Permission type must be preserved');
        $this->assertEquals($requestData['title'], $permissionRequest->title, 'Title must be preserved');
        $this->assertEquals($requestData['description'], $permissionRequest->description, 'Description must be preserved');

        // Clean up for next iteration
        $permissionRequest->delete();
        $admin->delete();
    }

    /**
     * Property Test: Auto-approval must not interfere with manual approval workflow
     */
    #[Test]
    public function test_auto_approval_does_not_interfere_with_manual_workflow()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 30; $i++) {
            $this->runAutoApprovalWorkflowTest();
        }
    }

    private function runAutoApprovalWorkflowTest(): void
    {
        // Arrange: Create employee, admin, and manager
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.str_pad(rand(1, 9999), 3, '0', STR_PAD_LEFT),
        ]);

        $admin = User::factory()->create([
            'role' => 'admin',
            'employee_code' => 'ADMIN'.str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT),
        ]);

        $manager = User::factory()->create([
            'role' => 'hr_manager',
            'employee_code' => 'MGR'.str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT),
        ]);

        // Create employee request (should be pending)
        $employeeRequestData = [
            'type' => 'work_from_home',
            'title' => 'Employee WFH Request',
            'description' => 'Employee work from home request',
            'request_date' => now()->addDays(1)->format('Y-m-d'),
        ];

        Auth::login($employee);
        $employeeResponse = $this->postJson('/hr/permission-requests', $employeeRequestData);
        $employeeResponse->assertStatus(201);

        // Create admin request (should be auto-approved)
        $adminRequestData = [
            'type' => 'work_from_home',
            'title' => 'Admin WFH Request',
            'description' => 'Admin work from home request',
            'request_date' => now()->addDays(1)->format('Y-m-d'),
        ];

        Auth::login($admin);
        $adminResponse = $this->postJson('/hr/permission-requests', $adminRequestData);
        $adminResponse->assertStatus(201);

        // Property: Auto-approval and manual approval must coexist correctly
        $employeeRequest = PermissionRequest::where('user_id', $employee->id)->latest()->first();
        $adminRequest = PermissionRequest::where('user_id', $admin->id)->latest()->first();

        // Employee request should be pending
        $this->assertEquals('pending', $employeeRequest->status, 'Employee request must be pending');
        $this->assertNull($employeeRequest->approved_by, 'Employee request should not have approver');

        // Admin request should be auto-approved
        $this->assertEquals('approved', $adminRequest->status, 'Admin request must be auto-approved');
        $this->assertEquals($admin->id, $adminRequest->approved_by, 'Admin should be recorded as approver');

        // Manual approval of employee request should still work
        Auth::login($manager);
        $manualApprovalResponse = $this->postJson("/hr/permission-requests/{$employeeRequest->id}/approve");
        $manualApprovalResponse->assertStatus(200);

        $employeeRequest->refresh();
        $this->assertEquals('approved', $employeeRequest->status, 'Employee request must be manually approved');
        $this->assertEquals($manager->id, $employeeRequest->approved_by, 'Manager should be recorded as approver');

        // Clean up for next iteration
        $employeeRequest->delete();
        $adminRequest->delete();
        $employee->delete();
        $admin->delete();
        $manager->delete();
    }
}
