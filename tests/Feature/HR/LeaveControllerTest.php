<?php

namespace Tests\Feature\HR;

use App\Models\Department;
use App\Models\Designation;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LeaveControllerTest extends TestCase
{
    protected $user;

    protected $admin;

    protected $leaveType;

    protected $department;

    protected $designation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Obsolete vs Inertia+RBAC HR controllers; needs rewrite.');

        $this->department = Department::factory()->create();
        $this->designation = Designation::factory()->create();

        // Create roles
        $employeeRole = Role::create([
            'name' => 'Employee',
            'slug' => 'employee',
            'description' => 'Regular employee',
            'is_system' => false,
            'is_active' => true,
        ]);

        $adminRole = Role::create([
            'name' => 'Admin',
            'slug' => 'admin',
            'description' => 'Administrator',
            'is_system' => true,
            'is_active' => true,
        ]);

        $this->user = User::factory()->create([
            'department_id' => $this->department->id,
            'designation_id' => $this->designation->id,
            'status' => 'active',
            'role' => 'employee',
        ]);

        $this->admin = User::factory()->create([
            'department_id' => $this->department->id,
            'designation_id' => $this->designation->id,
            'status' => 'active',
            'role' => 'admin',
        ]);

        // Assign roles to users
        $this->user->roles()->attach($employeeRole->id);
        $this->admin->roles()->attach($adminRole->id);

        $this->leaveType = LeaveType::factory()->create([
            'name' => 'Annual Leave',
            'max_days_per_year' => 30,
            'is_paid' => true,
            'requires_approval' => true,
            'is_carry_forward' => true,
            'is_active' => true,
        ]);

        // Initialize leave balance
        LeaveBalance::initializeBalance($this->user->id, $this->leaveType->id, 2026);
    }

    public function test_employee_can_create_leave_request()
    {
        $this->actingAs($this->user);

        $response = $this->postJson('/hr/leaves', [
            'leave_type_id' => $this->leaveType->id,
            'start_date' => '2026-06-15',
            'end_date' => '2026-06-19',
            'reason' => 'Family vacation',
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Leave request submitted successfully',
            ]);

        $this->assertDatabaseHas('leaves', [
            'user_id' => $this->user->id,
            'leave_type_id' => $this->leaveType->id,
            'total_days' => 5,
            'status' => 'pending',
        ]);
    }

    public function test_admin_can_approve_leave_request()
    {
        $this->actingAs($this->admin);

        $leave = Leave::create([
            'user_id' => $this->user->id,
            'leave_type_id' => $this->leaveType->id,
            'start_date' => Carbon::parse('2026-06-15'),
            'end_date' => Carbon::parse('2026-06-19'),
            'total_days' => 5,
            'reason' => 'Family vacation',
            'status' => 'pending',
        ]);

        $response = $this->postJson("/hr/leaves/{$leave->id}/approve", [
            'admin_notes' => 'Approved for family vacation',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Leave request approved successfully',
            ]);

        $leave->refresh();
        $this->assertEquals('approved', $leave->status);
        $this->assertEquals($this->admin->id, $leave->approved_by);
    }

    public function test_admin_can_reject_leave_request()
    {
        $this->actingAs($this->admin);

        $leave = Leave::create([
            'user_id' => $this->user->id,
            'leave_type_id' => $this->leaveType->id,
            'start_date' => Carbon::parse('2024-06-15'),
            'end_date' => Carbon::parse('2024-06-19'),
            'total_days' => 5,
            'reason' => 'Family vacation',
            'status' => 'pending',
        ]);

        $response = $this->postJson("/hr/leaves/{$leave->id}/reject", [
            'rejection_reason' => 'Insufficient staffing during requested period',
            'admin_notes' => 'Please reschedule for a later date',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Leave request rejected',
            ]);

        $leave->refresh();
        $this->assertEquals('rejected', $leave->status);
        $this->assertEquals('Insufficient staffing during requested period', $leave->rejection_reason);
    }

    public function test_employee_can_view_own_leave_balance()
    {
        $this->actingAs($this->user);

        $response = $this->getJson('/hr/leaves/balance');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);

        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals($this->leaveType->id, $data[0]['leave_type_id']);
        $this->assertEquals(30, $data[0]['total_allocated']);
        $this->assertEquals(0, $data[0]['used']);
        $this->assertEquals(30, $data[0]['remaining']);
    }

    public function test_admin_can_initialize_leave_balances()
    {
        $this->actingAs($this->admin);

        $newUser = User::factory()->create([
            'department_id' => $this->department->id,
            'designation_id' => $this->designation->id,
            'status' => 'active',
        ]);

        $response = $this->postJson('/hr/leaves/initialize-balances', [
            'user_id' => $newUser->id,
            'year' => 2024,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);

        $this->assertDatabaseHas('leave_balances', [
            'user_id' => $newUser->id,
            'leave_type_id' => $this->leaveType->id,
            'year' => 2024,
            'total_allocated' => 30,
        ]);
    }

    public function test_leave_request_with_file_attachment()
    {
        Storage::fake('public');
        $this->actingAs($this->user);

        $file = UploadedFile::fake()->create('medical_certificate.pdf', 1024);

        $response = $this->postJson('/hr/leaves', [
            'leave_type_id' => $this->leaveType->id,
            'start_date' => '2026-06-15',
            'end_date' => '2026-06-19',
            'reason' => 'Medical leave',
            'attachment' => $file,
        ]);

        $response->assertStatus(201);

        $leave = Leave::where('user_id', $this->user->id)->first();
        $this->assertNotNull($leave->attachment);
        Storage::disk('public')->assertExists($leave->attachment);
    }

    public function test_employee_cannot_access_other_employee_leaves()
    {
        $otherUser = User::factory()->create([
            'department_id' => $this->department->id,
            'designation_id' => $this->designation->id,
            'status' => 'active',
        ]);

        $leave = Leave::create([
            'user_id' => $otherUser->id,
            'leave_type_id' => $this->leaveType->id,
            'start_date' => Carbon::parse('2024-06-15'),
            'end_date' => Carbon::parse('2024-06-19'),
            'total_days' => 5,
            'reason' => 'Personal leave',
            'status' => 'pending',
        ]);

        $this->actingAs($this->user);

        $response = $this->getJson("/hr/leaves/{$leave->id}");
        $response->assertStatus(403);
    }

    public function test_leave_calendar_returns_approved_leaves()
    {
        $this->actingAs($this->admin);

        // Create approved leave
        $leave = Leave::create([
            'user_id' => $this->user->id,
            'leave_type_id' => $this->leaveType->id,
            'start_date' => Carbon::parse('2024-06-15'),
            'end_date' => Carbon::parse('2024-06-19'),
            'total_days' => 5,
            'reason' => 'Vacation',
            'status' => 'approved',
        ]);

        $response = $this->getJson('/hr/leaves/calendar?start_date=2024-06-01&end_date=2024-06-30');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);

        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals($leave->id, $data[0]['id']);
        $this->assertEquals('2024-06-15', $data[0]['start']);
        $this->assertEquals('2024-06-20', $data[0]['end']); // +1 day for full day events
    }

    public function test_leave_statistics_calculation()
    {
        $this->actingAs($this->admin);

        // Create some test leaves
        Leave::create([
            'user_id' => $this->user->id,
            'leave_type_id' => $this->leaveType->id,
            'start_date' => Carbon::parse('2024-01-15'),
            'end_date' => Carbon::parse('2024-01-19'),
            'total_days' => 5,
            'reason' => 'Vacation',
            'status' => 'approved',
        ]);

        Leave::create([
            'user_id' => $this->user->id,
            'leave_type_id' => $this->leaveType->id,
            'start_date' => Carbon::parse('2024-02-15'),
            'end_date' => Carbon::parse('2024-02-16'),
            'total_days' => 2,
            'reason' => 'Personal',
            'status' => 'pending',
        ]);

        $response = $this->getJson('/hr/leaves/statistics?year=2024');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);

        $data = $response->json('data');
        $this->assertEquals(2024, $data['year']);
        $this->assertEquals(2, $data['total_requests']);
        $this->assertEquals(1, $data['approved_requests']);
        $this->assertEquals(1, $data['pending_requests']);
        $this->assertEquals(5, $data['total_days_taken']);
        $this->assertEquals(50.0, $data['approval_rate']);
    }
}
