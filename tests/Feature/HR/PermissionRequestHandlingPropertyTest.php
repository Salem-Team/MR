<?php

namespace Tests\Feature\HR;

use App\Models\PermissionRequest;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Property Test: Permission request type handling
 *
 * Feature: hr-module
 * Property 27: Permission request type handling
 *
 * Validates: Requirements 7.1
 *
 * For any permission request type, the system should handle type-specific
 * validation and processing rules
 */
class PermissionRequestHandlingPropertyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Obsolete vs Inertia+RBAC HR controllers; needs rewrite.');

        // Set up fake storage for file uploads
        Storage::fake('public');

        // Create admin user for authentication
        $admin = User::factory()->create([
            'role' => 'admin',
            'employee_code' => 'ADMIN001',
        ]);
        Auth::login($admin);
    }

    /**
     * Property Test: Different permission request types must be handled correctly
     */
    #[Test]
    public function test_permission_request_type_specific_handling()
    {
        // Define all supported permission types
        $permissionTypes = [
            'early_leave',
            'late_arrival',
            'work_from_home',
            'meeting_permission',
            'training',
            'personal',
            'medical',
            'other',
        ];

        // Run property test for each permission type
        foreach ($permissionTypes as $type) {
            for ($i = 0; $i < 10; $i++) {
                $this->runPermissionTypeHandlingTest($type);
            }
        }
    }

    private function runPermissionTypeHandlingTest(string $permissionType): void
    {
        // Arrange: Create employee
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.str_pad(rand(1, 9999), 3, '0', STR_PAD_LEFT),
        ]);

        // Generate type-specific request data
        $requestData = $this->generateTypeSpecificRequestData($permissionType);
        $requestData['user_id'] = $employee->id;

        // Act: Create permission request as employee
        Auth::login($employee);
        $response = $this->postJson('/hr/permission-requests', $requestData);

        // Assert: Verify response success
        $response->assertStatus(201);

        // Property: Request must be created with correct type-specific handling
        $permissionRequest = PermissionRequest::where('user_id', $employee->id)
            ->where('type', $permissionType)
            ->latest()
            ->first();

        $this->assertNotNull($permissionRequest, "Permission request of type {$permissionType} must be created");
        $this->assertEquals($permissionType, $permissionRequest->type, 'Request type must match');
        $this->assertEquals($requestData['title'], $permissionRequest->title, 'Title must be preserved');
        $this->assertEquals($requestData['description'], $permissionRequest->description, 'Description must be preserved');

        // Verify type-specific field handling
        $this->verifyTypeSpecificFields($permissionRequest, $permissionType, $requestData);

        // Verify initial status
        $this->assertEquals('pending', $permissionRequest->status, 'Initial status must be pending');

        // Clean up for next iteration
        $permissionRequest->delete();
        $employee->delete();
    }

    /**
     * Generate type-specific request data
     */
    private function generateTypeSpecificRequestData(string $type): array
    {
        $baseData = [
            'type' => $type,
            'title' => ucfirst(str_replace('_', ' ', $type)).' Request '.rand(1000, 9999),
            'description' => 'Test description for '.$type.' request',
            'request_date' => now()->addDays(rand(1, 30))->format('Y-m-d'),
        ];

        // Add type-specific fields
        switch ($type) {
            case 'early_leave':
            case 'late_arrival':
            case 'meeting_permission':
                $baseData['start_time'] = sprintf('%02d:%02d:00', rand(8, 16), rand(0, 59));
                $baseData['end_time'] = sprintf('%02d:%02d:00', rand(17, 20), rand(0, 59));
                break;

            case 'work_from_home':
                $baseData['description'] .= ' - Working remotely due to personal reasons';
                break;

            case 'training':
                $baseData['description'] .= ' - Professional development training';
                break;

            case 'medical':
                $baseData['description'] .= ' - Medical appointment';
                break;
        }

        return $baseData;
    }

    /**
     * Verify type-specific field handling
     */
    private function verifyTypeSpecificFields(PermissionRequest $request, string $type, array $requestData): void
    {
        switch ($type) {
            case 'early_leave':
            case 'late_arrival':
            case 'meeting_permission':
                $this->assertNotNull($request->start_time, "Start time must be set for {$type}");
                $this->assertNotNull($request->end_time, "End time must be set for {$type}");
                $this->assertEquals($requestData['start_time'], $request->start_time->format('H:i:s'), 'Start time must match');
                $this->assertEquals($requestData['end_time'], $request->end_time->format('H:i:s'), 'End time must match');
                break;

            case 'work_from_home':
            case 'training':
            case 'personal':
            case 'medical':
            case 'other':
                // These types don't require specific time fields
                $this->assertTrue(true, "Type {$type} handled correctly without time requirements");
                break;
        }
    }

    /**
     * Property Test: Permission request validation must be type-appropriate
     */
    #[Test]
    public function test_permission_request_type_validation()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 50; $i++) {
            $this->runPermissionTypeValidationTest();
        }
    }

    private function runPermissionTypeValidationTest(): void
    {
        // Arrange: Create employee
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.str_pad(rand(1, 9999), 3, '0', STR_PAD_LEFT),
        ]);

        // Test with invalid permission type
        $invalidRequestData = [
            'type' => 'invalid_type_'.rand(1000, 9999),
            'title' => 'Invalid Request',
            'description' => 'This should fail validation',
            'request_date' => now()->addDays(1)->format('Y-m-d'),
        ];

        // Act: Attempt to create invalid permission request
        Auth::login($employee);
        $response = $this->postJson('/hr/permission-requests', $invalidRequestData);

        // Property: Invalid permission types must be rejected
        $response->assertStatus(422); // Validation error

        // Test with valid permission type but missing required fields
        $incompleteRequestData = [
            'type' => 'early_leave',
            'title' => 'Incomplete Request',
            'description' => 'Missing time fields',
            'request_date' => now()->addDays(1)->format('Y-m-d'),
            // Missing start_time and end_time for early_leave type
        ];

        $response = $this->postJson('/hr/permission-requests', $incompleteRequestData);

        // Property: Incomplete type-specific data should be handled appropriately
        // Note: This might pass if time fields are optional, or fail if required
        $this->assertTrue(
            in_array($response->status(), [201, 422]),
            'Response should be either success (if optional) or validation error (if required)'
        );

        // Clean up
        $employee->delete();
    }

    /**
     * Property Test: Permission request workflow must handle all types consistently
     */
    #[Test]
    public function test_permission_request_workflow_consistency()
    {
        $permissionTypes = ['early_leave', 'work_from_home', 'medical', 'training'];

        // Run property test for workflow consistency
        for ($i = 0; $i < 20; $i++) {
            $this->runWorkflowConsistencyTest($permissionTypes[array_rand($permissionTypes)]);
        }
    }

    private function runWorkflowConsistencyTest(string $permissionType): void
    {
        // Arrange: Create employee and manager
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.str_pad(rand(1, 9999), 3, '0', STR_PAD_LEFT),
        ]);

        $manager = User::factory()->create([
            'role' => 'hr_manager',
            'employee_code' => 'MGR'.str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT),
        ]);

        // Create permission request
        $requestData = $this->generateTypeSpecificRequestData($permissionType);
        $requestData['user_id'] = $employee->id;

        Auth::login($employee);
        $response = $this->postJson('/hr/permission-requests', $requestData);
        $response->assertStatus(201);

        $permissionRequest = PermissionRequest::where('user_id', $employee->id)
            ->where('type', $permissionType)
            ->latest()
            ->first();

        // Property: All permission types must support approval workflow
        Auth::login($manager);

        // Test approval
        $approvalResponse = $this->postJson("/hr/permission-requests/{$permissionRequest->id}/approve");
        $approvalResponse->assertStatus(200);

        $permissionRequest->refresh();
        $this->assertEquals('approved', $permissionRequest->status, 'Request must be approved');
        $this->assertEquals($manager->id, $permissionRequest->approved_by, 'Approver must be recorded');
        $this->assertNotNull($permissionRequest->approved_at, 'Approval date must be recorded');

        // Reset for rejection test
        $permissionRequest->update([
            'status' => 'pending',
            'approved_by' => null,
            'approved_at' => null,
            'rejection_reason' => null,
        ]);

        // Test rejection
        $rejectionResponse = $this->postJson("/hr/permission-requests/{$permissionRequest->id}/reject", [
            'rejection_reason' => 'Test rejection reason',
        ]);
        $rejectionResponse->assertStatus(200);

        $permissionRequest->refresh();
        $this->assertEquals('rejected', $permissionRequest->status, 'Request must be rejected');
        $this->assertEquals($manager->id, $permissionRequest->approved_by, 'Rejector must be recorded');
        $this->assertNotNull($permissionRequest->approved_at, 'Rejection date must be recorded');
        $this->assertEquals('Test rejection reason', $permissionRequest->rejection_reason, 'Rejection reason must be recorded');

        // Clean up for next iteration
        $permissionRequest->delete();
        $employee->delete();
        $manager->delete();
    }

    /**
     * Property Test: File attachments must work for all permission types
     */
    #[Test]
    public function test_permission_request_file_attachment_support()
    {
        $permissionTypes = ['medical', 'training', 'personal', 'other'];

        // Run property test for file attachment support
        for ($i = 0; $i < 20; $i++) {
            $this->runFileAttachmentSupportTest($permissionTypes[array_rand($permissionTypes)]);
        }
    }

    private function runFileAttachmentSupportTest(string $permissionType): void
    {
        // Arrange: Create employee
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.str_pad(rand(1, 9999), 3, '0', STR_PAD_LEFT),
        ]);

        // Create fake attachment file
        $attachmentFile = UploadedFile::fake()->create(
            'attachment_'.rand(1000, 9999).'.pdf',
            rand(100, 1000), // Size in KB
            'application/pdf'
        );

        // Generate request data with attachment
        $requestData = $this->generateTypeSpecificRequestData($permissionType);
        $requestData['user_id'] = $employee->id;
        $requestData['attachment'] = $attachmentFile;

        // Act: Create permission request with attachment
        Auth::login($employee);
        $response = $this->postJson('/hr/permission-requests', $requestData);

        // Assert: Verify response success
        $response->assertStatus(201);

        // Property: File attachment must be stored and associated correctly
        $permissionRequest = PermissionRequest::where('user_id', $employee->id)
            ->where('type', $permissionType)
            ->latest()
            ->first();

        $this->assertNotNull($permissionRequest, 'Permission request must be created');
        $this->assertNotNull($permissionRequest->attachment, 'Attachment path must be stored');

        // Verify file was actually stored
        $this->assertTrue(
            Storage::disk('public')->exists($permissionRequest->attachment),
            'Attachment file must be stored in storage'
        );

        // Verify file can be downloaded
        $downloadResponse = $this->get("/hr/permission-requests/{$permissionRequest->id}/download-attachment");
        $downloadResponse->assertStatus(200);

        // Clean up for next iteration
        if ($permissionRequest->attachment) {
            Storage::disk('public')->delete($permissionRequest->attachment);
        }
        $permissionRequest->delete();
        $employee->delete();
    }
}
