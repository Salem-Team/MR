<?php

namespace Tests\Feature;

use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\Permission;
use App\Models\PermissionRequest;
use App\Models\Role;
use App\Models\SalaryAdjustmentRequest;
use App\Models\SalaryAdvanceRequest;
use App\Models\ShortLeaveRequest;
use App\Models\User;
use Tests\Feature\Finance\FinanceAuditTestCase;

class HrBulkApprovalTest extends FinanceAuditTestCase
{
    private User $manager;

    private User $employee;

    private User $hr;

    private LeaveType $type;

    protected function setUp(): void
    {
        parent::setUp();
        $basic = ['hr.leaves.view', 'hr.salary_adjustment.view', 'hr.salary_adjustment.create'];
        $this->manager = $this->userWith($basic);
        $this->employee = $this->userWith($basic, ['manager_id' => $this->manager->id]);
        $this->hr = $this->userWith([...$basic, 'hr.leaves.view_all', 'hr.leaves.approve', 'hr.salary_adjustment.approve',
            'hr.overtime.view', 'hr.overtime.approve', 'hr.salary_advance.approve', 'hr.permission_requests.approve', 'hr.salaries.view_all']);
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

    private function leave(User $user): Leave
    {
        LeaveBalance::firstOrCreate(
            ['user_id' => $user->id, 'leave_type_id' => $this->type->id, 'year' => now()->addMonth()->year],
            ['allocated' => 21, 'used' => 0, 'pending' => 0, 'remaining' => 21],
        );

        return Leave::create([
            'user_id' => $user->id, 'leave_type_id' => $this->type->id, 'reason' => 'test', 'status' => 'pending', 'total_days' => 2,
            'start_date' => now()->addMonth()->startOfMonth()->toDateString(),
            'end_date' => now()->addMonth()->startOfMonth()->addDay()->toDateString(),
        ]);
    }

    private function bulk(User $by, string $url, array $ids, string $key = 'ids')
    {
        return $this->actingAs($by)->post($url, [$key => $ids])->assertRedirect();
    }

    public function test_bulk_leaves_keeps_two_stages_and_reports_failures(): void
    {
        $team = $this->leave($this->employee);
        $foreign = $this->leave($this->manager);
        $own = $this->leave($this->hr);

        // HR قبل المدير: طلب الفريق يتعذر، وطلبه هو يتعذر، والباقي يعدي
        $this->bulk($this->hr, '/hr/leaves/bulk-approve', [$team->id, $foreign->id, $own->id])->assertSessionHas('success');
        $this->assertStringContainsString('تمت الموافقة على 1، وتعذر 2', session('success'));
        $this->assertSame(['pending', 'approved', 'pending'], [$team->fresh()->status, $foreign->fresh()->status, $own->fresh()->status]);

        // ضغطة المدير تعدي مرحلته بس
        $this->bulk($this->manager, '/hr/leaves/bulk-approve', [$team->id, $own->id]);
        $this->assertStringContainsString('تمت الموافقة على 1، وتعذر 1', session('success'));
        $this->assertNotNull($team->fresh()->manager_approved_at);
        $this->assertSame('pending', $team->fresh()->status);

        $this->bulk($this->hr, '/hr/leaves/bulk-approve', [$team->id]);
        $this->assertSame('approved', $team->fresh()->status);
        $this->assertSame(2.0, (float) LeaveBalance::where('user_id', $this->employee->id)->value('used'));
    }

    public function test_bulk_overtime_and_adjustments_require_the_approve_permission(): void
    {
        $viewer = $this->userWith(['hr.salary_adjustment.view', 'hr.overtime.view', 'hr.salaries.view_all']);
        $overtime = OvertimeRequest::create([
            'tenant_id' => $this->tenant, 'user_id' => $this->manager->id, 'month' => now()->month, 'year' => now()->year,
            'minutes' => 60, 'hour_rate' => 10, 'amount' => 10, 'status' => 'pending',
        ]);
        $this->actingAs($this->hr)->post('/hr/salary-adjustments', [
            'user_id' => $this->manager->id, 'type' => 'deduction', 'amount' => 300, 'months' => 3,
            'month' => now()->month, 'year' => now()->year, 'reason' => 'test',
        ])->assertSessionHasNoErrors();
        $rows = SalaryAdjustmentRequest::where('user_id', $this->manager->id)->pluck('id')->all();
        $this->assertCount(3, $rows);

        $this->bulk($viewer, '/hr/overtime/bulk-approve', [$overtime->id])->assertSessionHas('error');
        $this->bulk($viewer, '/hr/salary-adjustments/bulk-approve', $rows)->assertSessionHas('error');
        $this->assertSame('pending', $overtime->fresh()->status);
        $this->assertSame(3, SalaryAdjustmentRequest::whereIn('id', $rows)->where('status', 'pending')->count());

        $this->bulk($this->hr, '/hr/overtime/bulk-approve', [$overtime->id]);
        $this->bulk($this->hr, '/hr/salary-adjustments/bulk-approve', $rows);
        $this->assertStringContainsString('تمت الموافقة على 3', session('success'));
        $this->assertStringNotContainsString('تعذر', session('success'));
        $this->assertSame('approved', $overtime->fresh()->status);
        $this->assertSame(0, SalaryAdjustmentRequest::whereIn('id', $rows)->where('status', 'pending')->count());
    }

    public function test_bulk_advances_move_one_stage_per_click(): void
    {
        [$a, $own] = array_map(fn (User $user) => SalaryAdvanceRequest::create([
            'user_id' => $user->id, 'amount' => 500, 'reason' => 'test', 'repayment_type' => 'one_time', 'status' => 'pending_hr_review',
        ]), [$this->employee, $this->hr]);

        $this->bulk($this->hr, '/hr/salary-advance-requests/bulk-approve', [$a->id, $own->id]);
        $this->assertStringContainsString('تمت الموافقة على 1، وتعذر 1', session('success'));
        $this->assertSame('pending_admin_review', $a->fresh()->status);
        $this->assertSame('pending_hr_review', $own->fresh()->status);

        $this->bulk($this->hr, '/hr/salary-advance-requests/bulk-approve', [$a->id]);
        $this->assertSame('approved', $a->fresh()->status);
    }

    public function test_bulk_short_leaves_move_one_stage_per_click(): void
    {
        $approver = $this->userWith(['hr.short_leave.view', 'hr.short_leave.approve']);
        [$a, $done] = array_map(fn (string $status) => ShortLeaveRequest::create([
            'user_id' => $this->employee->id, 'date' => now()->toDateString(), 'start_time' => '10:00', 'end_time' => '11:00',
            'duration_minutes' => 60, 'type' => 'personal', 'reason' => 'test', 'status' => $status,
        ]), ['pending_hr_review', 'rejected_by_hr']);

        $this->bulk($approver, '/hr/short-leave-requests/bulk-approve', [$a->id, $done->id]);
        $this->assertStringContainsString('تمت الموافقة على 1، وتعذر 1', session('success'));
        $this->assertSame('pending_admin_review', $a->fresh()->status);

        $this->bulk($approver, '/hr/short-leave-requests/bulk-approve', [$a->id]);
        $this->assertSame('approved', $a->fresh()->status);
    }

    public function test_bulk_permission_requests(): void
    {
        $request = fn (string $status) => PermissionRequest::create([
            'user_id' => $this->employee->id, 'type' => 'other', 'title' => 't', 'description' => 'd',
            'start_date' => now()->toDateString(), 'status' => $status,
        ]);
        $pending = $request('pending');
        $rejected = $request('rejected');

        $this->actingAs($this->manager)->post('/hr/permission-requests/bulk-approve', ['request_ids' => [$pending->id]])->assertRedirectContains('/unauthorized');

        $this->bulk($this->hr, '/hr/permission-requests/bulk-approve', [$pending->id, $rejected->id], 'request_ids');
        $this->assertStringContainsString('تمت الموافقة على 1، وتعذر 1', session('success'));
        $this->assertSame('approved', $pending->fresh()->status);
        $this->assertSame('rejected', $rejected->fresh()->status);
    }
}
