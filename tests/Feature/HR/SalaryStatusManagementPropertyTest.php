<?php

namespace Tests\Feature\HR;

use App\Models\Salary;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Property Test: Salary status management
 *
 * Feature: hr-module
 * Property 33: Salary status management
 *
 * Validates: Requirements 8.3, 8.5
 *
 * For any salary record, status transitions (pending, paid, cancelled) should be
 * properly managed with workflow controls
 */
class SalaryStatusManagementPropertyTest extends TestCase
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
     * Property Test: Salary status transitions must follow valid workflow
     */
    #[Test]
    public function test_salary_status_transition_workflow()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 50; $i++) {
            $this->runStatusTransitionWorkflowTest();
        }
    }

    private function runStatusTransitionWorkflowTest(): void
    {
        // Arrange: Create employee and salary record
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.str_pad(rand(1, 9999), 3, '0', STR_PAD_LEFT),
            'salary' => rand(5000, 15000),
        ]);

        $salary = Salary::create([
            'user_id' => $employee->id,
            'month' => now()->format('Y-m'),
            'base_salary' => $employee->salary,
            'allowances' => rand(100, 1000),
            'deductions' => rand(50, 500),
            'overtime_amount' => rand(0, 800),
            'bonus' => rand(0, 1000),
            'total_salary' => $employee->salary + rand(100, 1000),
            'status' => 'pending',
        ]);

        // Property: Valid status transitions must be allowed
        $validTransitions = [
            'pending' => ['approved', 'cancelled'],
            'approved' => ['paid', 'cancelled'],
            'paid' => [], // Final state
            'cancelled' => [], // Final state
        ];

        $currentStatus = 'pending';
        $transitionPath = [];

        // Test valid transitions
        while (! empty($validTransitions[$currentStatus])) {
            $nextStatus = $validTransitions[$currentStatus][array_rand($validTransitions[$currentStatus])];

            // Act: Update salary status
            $response = $this->putJson("/hr/salaries/{$salary->id}/status", [
                'status' => $nextStatus,
            ]);

            // Assert: Verify transition is allowed
            $response->assertStatus(200);

            $salary->refresh();
            $this->assertEquals($nextStatus, $salary->status, "Status must transition from {$currentStatus} to {$nextStatus}");

            $transitionPath[] = "{$currentStatus} -> {$nextStatus}";
            $currentStatus = $nextStatus;

            // Break if we reach a final state
            if (in_array($currentStatus, ['paid', 'cancelled'])) {
                break;
            }
        }

        // Verify transition path was recorded
        $this->assertNotEmpty($transitionPath, 'At least one status transition must occur');

        // Clean up for next iteration
        $salary->delete();
        $employee->delete();
    }

    /**
     * Property Test: Invalid status transitions must be rejected
     */
    #[Test]
    public function test_invalid_status_transitions_rejected()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 50; $i++) {
            $this->runInvalidTransitionTest();
        }
    }

    private function runInvalidTransitionTest(): void
    {
        // Arrange: Create employee and salary record
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.str_pad(rand(1, 9999), 3, '0', STR_PAD_LEFT),
            'salary' => rand(5000, 15000),
        ]);

        $statuses = ['pending', 'approved', 'paid', 'cancelled'];
        $currentStatus = $statuses[array_rand($statuses)];

        $salary = Salary::create([
            'user_id' => $employee->id,
            'month' => now()->format('Y-m'),
            'base_salary' => $employee->salary,
            'allowances' => rand(100, 1000),
            'deductions' => rand(50, 500),
            'overtime_amount' => rand(0, 800),
            'bonus' => rand(0, 1000),
            'total_salary' => $employee->salary + rand(100, 1000),
            'status' => $currentStatus,
        ]);

        // Define invalid transitions
        $invalidTransitions = [
            'pending' => ['paid'], // Cannot go directly from pending to paid
            'approved' => ['pending'], // Cannot go back to pending
            'paid' => ['pending', 'approved', 'cancelled'], // Cannot change from paid
            'cancelled' => ['pending', 'approved', 'paid'], // Cannot change from cancelled
        ];

        if (isset($invalidTransitions[$currentStatus])) {
            $invalidStatus = $invalidTransitions[$currentStatus][array_rand($invalidTransitions[$currentStatus])];

            // Act: Attempt invalid status transition
            $response = $this->putJson("/hr/salaries/{$salary->id}/status", [
                'status' => $invalidStatus,
            ]);

            // Property: Invalid transitions must be rejected
            $response->assertStatus(422); // Validation error

            // Verify status hasn't changed
            $salary->refresh();
            $this->assertEquals($currentStatus, $salary->status, "Status must remain {$currentStatus} after invalid transition attempt");
        }

        // Clean up for next iteration
        $salary->delete();
        $employee->delete();
    }

    /**
     * Property Test: Salary approval workflow must be enforced
     */
    #[Test]
    public function test_salary_approval_workflow_enforcement()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 50; $i++) {
            $this->runApprovalWorkflowTest();
        }
    }

    private function runApprovalWorkflowTest(): void
    {
        // Arrange: Create employee, manager, and salary record
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.str_pad(rand(1, 9999), 3, '0', STR_PAD_LEFT),
            'salary' => rand(5000, 15000),
        ]);

        $manager = User::factory()->create([
            'role' => 'hr_manager',
            'employee_code' => 'MGR'.str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT),
        ]);

        $salary = Salary::create([
            'user_id' => $employee->id,
            'month' => now()->format('Y-m'),
            'base_salary' => $employee->salary,
            'allowances' => rand(100, 1000),
            'deductions' => rand(50, 500),
            'overtime_amount' => rand(0, 800),
            'bonus' => rand(0, 1000),
            'total_salary' => $employee->salary + rand(100, 1000),
            'status' => 'pending',
        ]);

        // Act: Approve salary as manager
        Auth::login($manager);
        $response = $this->postJson("/hr/salaries/{$salary->id}/approve");

        // Assert: Verify approval workflow
        $response->assertStatus(200);

        // Property: Approval must update status and record approver
        $salary->refresh();
        $this->assertEquals('approved', $salary->status, 'Salary must be approved');
        $this->assertEquals($manager->id, $salary->approved_by, 'Approver must be recorded');
        $this->assertNotNull($salary->approved_at, 'Approval timestamp must be set');

        // Test payment after approval
        $paymentResponse = $this->postJson("/hr/salaries/{$salary->id}/mark-paid");
        $paymentResponse->assertStatus(200);

        $salary->refresh();
        $this->assertEquals('paid', $salary->status, 'Salary must be marked as paid');
        $this->assertNotNull($salary->paid_at, 'Payment timestamp must be set');

        // Clean up for next iteration
        $salary->delete();
        $employee->delete();
        $manager->delete();
    }

    /**
     * Property Test: Bulk salary status operations must work correctly
     */
    #[Test]
    public function test_bulk_salary_status_operations()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 30; $i++) {
            $this->runBulkStatusOperationsTest();
        }
    }

    private function runBulkStatusOperationsTest(): void
    {
        // Arrange: Create multiple employees and salary records
        $employees = User::factory()->count(rand(3, 8))->create([
            'role' => 'employee',
        ]);

        $salaries = [];
        foreach ($employees as $employee) {
            $salary = Salary::create([
                'user_id' => $employee->id,
                'month' => now()->format('Y-m'),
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

        $salaryIds = collect($salaries)->pluck('id')->toArray();

        // Act: Bulk approve salaries
        $response = $this->postJson('/hr/salaries/bulk-approve', [
            'salary_ids' => $salaryIds,
        ]);

        // Assert: Verify bulk approval
        $response->assertStatus(200);

        // Property: All salaries must be approved
        foreach ($salaries as $salary) {
            $salary->refresh();
            $this->assertEquals('approved', $salary->status, 'Each salary must be approved');
            $this->assertNotNull($salary->approved_by, 'Approver must be recorded for each salary');
            $this->assertNotNull($salary->approved_at, 'Approval timestamp must be set for each salary');
        }

        // Test bulk payment
        $paymentResponse = $this->postJson('/hr/salaries/bulk-pay', [
            'salary_ids' => $salaryIds,
        ]);
        $paymentResponse->assertStatus(200);

        // Verify all salaries are paid
        foreach ($salaries as $salary) {
            $salary->refresh();
            $this->assertEquals('paid', $salary->status, 'Each salary must be paid');
            $this->assertNotNull($salary->paid_at, 'Payment timestamp must be set for each salary');
        }

        // Clean up for next iteration
        foreach ($salaries as $salary) {
            $salary->delete();
        }
        foreach ($employees as $employee) {
            $employee->delete();
        }
    }

    /**
     * Property Test: Salary status history must be maintained
     */
    #[Test]
    public function test_salary_status_history_maintenance()
    {
        // Run property test with multiple iterations
        for ($i = 0; $i < 30; $i++) {
            $this->runStatusHistoryTest();
        }
    }

    private function runStatusHistoryTest(): void
    {
        // Arrange: Create employee and salary record
        $employee = User::factory()->create([
            'role' => 'employee',
            'employee_code' => 'EMP'.str_pad(rand(1, 9999), 3, '0', STR_PAD_LEFT),
            'salary' => rand(5000, 15000),
        ]);

        $manager = User::factory()->create([
            'role' => 'hr_manager',
            'employee_code' => 'MGR'.str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT),
        ]);

        $salary = Salary::create([
            'user_id' => $employee->id,
            'month' => now()->format('Y-m'),
            'base_salary' => $employee->salary,
            'allowances' => rand(100, 1000),
            'deductions' => rand(50, 500),
            'overtime_amount' => rand(0, 800),
            'bonus' => rand(0, 1000),
            'total_salary' => $employee->salary + rand(100, 1000),
            'status' => 'pending',
        ]);

        $initialCreatedAt = $salary->created_at;

        // Act: Go through complete workflow
        Auth::login($manager);

        // Approve
        $approveResponse = $this->postJson("/hr/salaries/{$salary->id}/approve");
        $approveResponse->assertStatus(200);

        $salary->refresh();
        $approvedAt = $salary->approved_at;

        // Mark as paid
        $payResponse = $this->postJson("/hr/salaries/{$salary->id}/mark-paid");
        $payResponse->assertStatus(200);

        $salary->refresh();
        $paidAt = $salary->paid_at;

        // Property: Status history timestamps must be maintained correctly
        $this->assertNotNull($initialCreatedAt, 'Creation timestamp must be preserved');
        $this->assertNotNull($approvedAt, 'Approval timestamp must be recorded');
        $this->assertNotNull($paidAt, 'Payment timestamp must be recorded');

        // Verify chronological order
        $this->assertTrue(
            $initialCreatedAt <= $approvedAt,
            'Approval must come after creation'
        );
        $this->assertTrue(
            $approvedAt <= $paidAt,
            'Payment must come after approval'
        );

        // Verify final state
        $this->assertEquals('paid', $salary->status, 'Final status must be paid');
        $this->assertEquals($manager->id, $salary->approved_by, 'Approver must be preserved');

        // Clean up for next iteration
        $salary->delete();
        $employee->delete();
        $manager->delete();
    }
}
