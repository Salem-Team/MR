<?php

namespace Tests\Feature;

use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\Permission;
use App\Models\PermissionRequest;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Finance\FinanceAuditTestCase;

class HrBulkRejectAndTeamLeaveTest extends FinanceAuditTestCase
{
    private User $manager;

    private User $employee;

    private User $hr;

    private LeaveType $type;

    protected function setUp(): void
    {
        parent::setUp();
        $basic = ['hr.leaves.view', 'hr.leaves.create', 'hr.overtime.view'];
        $this->manager = $this->userWith($basic);
        $this->employee = $this->userWith($basic, ['manager_id' => $this->manager->id, 'employee_code' => 'E-77']);
        $this->hr = $this->userWith([...$basic, 'hr.leaves.view_all', 'hr.leaves.approve', 'hr.permission_requests.view', 'hr.permission_requests.approve']);
        $this->type = LeaveType::create(['name' => 'Annual', 'name_ar' => 'سنوية', 'code' => 'ANN-3', 'max_days_per_year' => 21]);
    }

    private function userWith(array $slugs, array $attributes = []): User
    {
        $role = Role::create(['name' => 'r', 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
        $user = User::factory()->create($attributes + ['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant, 'salary' => 3000]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function file(User $for): array
    {
        LeaveBalance::firstOrCreate(
            ['user_id' => $for->id, 'leave_type_id' => $this->type->id, 'year' => now()->addMonth()->year],
            ['allocated' => 21, 'used' => 0, 'pending' => 0, 'remaining' => 21],
        );
        $start = now()->addMonth()->startOfMonth();

        return ['user_id' => $for->id, 'leave_type_id' => $this->type->id, 'reason' => 't',
            'start_date' => $start->toDateString(), 'end_date' => $start->copy()->addDay()->toDateString()];
    }

    private function notices(User $user): int
    {
        return $user->notifications()->count();
    }

    public function test_manager_files_for_a_direct_report_only(): void
    {
        $this->actingAs($this->manager)->get('/hr/leaves/create')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('team', 1)->where('team.0.employee_code', 'E-77'));
        $this->actingAs($this->manager)->post('/hr/leaves', $this->file($this->employee))->assertSessionHasNoErrors();
        $this->assertSame($this->employee->id, Leave::sole()->user_id);

        $this->actingAs($this->manager)->post('/hr/leaves', $this->file($this->hr))->assertForbidden();

        // تقديمه للطلب لا يعطيه مرحلة الموارد البشرية
        $leave = Leave::sole();
        $this->actingAs($this->manager)->post("/hr/leaves/{$leave->id}/manager-approve");
        $this->actingAs($this->manager)->post("/hr/leaves/{$leave->id}/approve");
        $this->assertSame('pending', $leave->fresh()->status);
    }

    public function test_rejection_at_either_stage_notifies_employee_and_manager_but_not_actor(): void
    {
        $this->actingAs($this->manager)->post('/hr/leaves', $this->file($this->employee));
        $leave = Leave::sole();

        \DB::table('notifications')->delete();
        $this->actingAs($this->manager)->post("/hr/leaves/{$leave->id}/manager-reject", ['rejection_reason' => 'x']);
        $this->assertSame([1, 0], [$this->notices($this->employee), $this->notices($this->manager)]);

        $leave->refresh()->forceFill(['status' => 'pending', 'manager_approved_at' => now(), 'manager_approved_by' => $this->manager->id])->save();
        \DB::table('notifications')->delete();
        $this->actingAs($this->hr)->post("/hr/leaves/{$leave->id}/reject", ['rejection_reason' => 'x']);
        $this->assertSame([1, 1, 0], [$this->notices($this->employee), $this->notices($this->manager), $this->notices($this->hr)]);
    }

    public function test_bulk_reject_leaves_skips_own_and_untouchable_rows(): void
    {
        $this->actingAs($this->manager)->post('/hr/leaves', $this->file($this->employee));
        $this->actingAs($this->hr)->post('/hr/leaves', $this->file($this->hr));
        $ids = Leave::orderBy('id')->pluck('id')->all();

        // زميل بلا علاقة: لا شيء يتغير
        $this->actingAs($this->userWith(['hr.leaves.view']))->post('/hr/leaves/bulk-reject', ['ids' => $ids])->assertSessionHas('error');
        $this->assertSame(2, Leave::where('status', 'pending')->count());

        $this->actingAs($this->manager)->post('/hr/leaves/bulk-reject', ['ids' => [$ids[0]], 'rejection_reason' => 'x'])->assertSessionHas('success');
        $this->actingAs($this->hr)->post('/hr/leaves/bulk-reject', ['ids' => $ids])->assertSessionHas('error');

        $this->assertSame(['rejected', 'pending'], Leave::orderBy('id')->pluck('status')->all());
    }

    public function test_bulk_reject_permission_requests_and_required_reason_on_overtime(): void
    {
        $row = fn (User $user) => PermissionRequest::create(['user_id' => $user->id, 'title' => 't', 'request_type' => 'other',
            'request_date' => now()->toDateString(), 'description' => 't', 'reason' => 't', 'status' => 'pending']);
        $theirs = $row($this->employee);

        $this->actingAs($this->manager)->post('/hr/permission-requests/bulk-reject', ['request_ids' => [$theirs->id]])->assertRedirectContains('/unauthorized');
        $this->assertSame('pending', $theirs->fresh()->status);

        $this->actingAs($this->hr)->post('/hr/permission-requests/bulk-reject', ['request_ids' => [$theirs->id]])->assertSessionHas('success');
        $this->assertSame('rejected', $theirs->fresh()->status);

        $overtime = OvertimeRequest::create(['tenant_id' => $this->tenant, 'user_id' => $this->employee->id, 'month' => now()->month,
            'year' => now()->year, 'minutes' => 60, 'hour_rate' => 10, 'amount' => 10, 'status' => 'pending']);
        $this->actingAs($this->manager)->post('/hr/overtime/bulk-reject', ['ids' => [$overtime->id]])->assertSessionHas('error');
        $this->assertSame('pending', $overtime->fresh()->status);
        $this->actingAs($this->manager)->post('/hr/overtime/bulk-reject', ['ids' => [$overtime->id], 'rejection_reason' => 'x'])->assertSessionHas('success');
        $this->assertSame('rejected', $overtime->fresh()->status);
    }
}
