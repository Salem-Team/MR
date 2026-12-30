<?php

namespace Tests\Feature;

use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Salary;
use App\Models\SalaryAdjustmentRequest;
use App\Models\User;
use App\Services\HR\PayrollCalculationService;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Finance\FinanceAuditTestCase;

class HrTwoStageApprovalTest extends FinanceAuditTestCase
{
    private User $manager;

    private User $employee;

    private User $hr;

    private LeaveType $type;

    protected function setUp(): void
    {
        parent::setUp();
        $basic = ['hr.leaves.view', 'hr.leaves.create', 'hr.leaves.edit', 'hr.salary_adjustment.view', 'hr.salary_adjustment.create'];
        $this->manager = $this->userWith($basic);
        $this->employee = $this->userWith($basic, ['manager_id' => $this->manager->id]);
        $this->hr = $this->userWith([...$basic, 'hr.leaves.view_all', 'hr.leaves.approve', 'hr.salary_adjustment.approve', 'hr.salaries.view_all']);
        $this->type = LeaveType::create(['name' => 'Annual', 'name_ar' => 'سنوية', 'code' => 'ANN-2', 'max_days_per_year' => 21]);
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

    private function used(User $user): float
    {
        return (float) LeaveBalance::where('user_id', $user->id)->value('used');
    }

    private function adjustment(User $by, User $for, string $type = 'addition', float $amount = 500): SalaryAdjustmentRequest
    {
        $this->actingAs($by)->post('/hr/salary-adjustments', [
            'user_id' => $for->id, 'type' => $type, 'amount' => $amount,
            'month' => now()->month, 'year' => now()->year, 'reason' => 'test',
        ])->assertSessionHasNoErrors()->assertRedirect();

        return SalaryAdjustmentRequest::latest('id')->firstOrFail();
    }

    private function payroll(): array
    {
        return app(PayrollCalculationService::class)->calculateForUser($this->employee->id, now()->year, now()->month);
    }

    public function test_hr_cannot_approve_leave_before_manager(): void
    {
        $leave = $this->leave($this->employee);

        $this->actingAs($this->hr)->post("/hr/leaves/{$leave->id}/approve")->assertSessionHasErrors('error');

        $this->assertSame('pending', $leave->fresh()->status);
        $this->assertSame(0.0, $this->used($this->employee));
    }

    public function test_manager_then_hr_approves_leave(): void
    {
        $leave = $this->leave($this->employee);

        $this->actingAs($this->manager)->post("/hr/leaves/{$leave->id}/manager-approve")->assertSessionHasNoErrors();
        $this->assertSame('pending', $leave->fresh()->status);
        $this->assertNotNull($leave->fresh()->manager_approved_at);

        $this->actingAs($this->hr)->post("/hr/leaves/{$leave->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame('approved', $leave->fresh()->status);
        $this->assertSame(2.0, $this->used($this->employee));
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $this->employee->id]);
    }

    public function test_only_the_direct_manager_passes_the_manager_stage(): void
    {
        $leave = $this->leave($this->employee);

        $this->actingAs($this->hr)->post("/hr/leaves/{$leave->id}/manager-approve")->assertForbidden();
        $this->actingAs($this->hr)->post("/hr/leaves/{$leave->id}/manager-reject", ['rejection_reason' => 'x'])->assertForbidden();
    }

    public function test_override_permission_passes_the_manager_stage_but_not_on_own_request(): void
    {
        Permission::firstOrCreate(['slug' => 'hr.requests.approve_as_manager'], ['name' => 'Approve as manager', 'module' => 'hr']);
        $boss = $this->userWith(['hr.leaves.view', 'hr.requests.approve_as_manager']);
        $leave = $this->leave($this->employee);

        $this->actingAs($boss)->post("/hr/leaves/{$leave->id}/manager-approve")->assertSessionHasNoErrors();
        $this->assertSame($boss->id, (int) $leave->fresh()->manager_approved_by);

        $boss->update(['manager_id' => $this->manager->id]);
        $own = $this->leave($boss->fresh());
        $this->actingAs($boss)->post("/hr/leaves/{$own->id}/manager-approve")->assertForbidden();
    }

    public function test_leave_without_manager_goes_straight_to_hr(): void
    {
        $leave = $this->leave($this->manager);

        $this->actingAs($this->hr)->post("/hr/leaves/{$leave->id}/approve")->assertSessionHasNoErrors();

        $this->assertSame('approved', $leave->fresh()->status);
    }

    public function test_no_self_approval_on_leave(): void
    {
        $own = $this->leave($this->hr);
        $this->actingAs($this->hr)->post("/hr/leaves/{$own->id}/approve")->assertForbidden();
        $this->actingAs($this->hr)->post("/hr/leaves/{$own->id}/reject", ['rejection_reason' => 'x'])->assertForbidden();

        $this->employee->update(['manager_id' => $this->employee->id]);
        $self = $this->leave($this->employee);
        $this->actingAs($this->employee)->post("/hr/leaves/{$self->id}/manager-approve")->assertForbidden();
    }

    public function test_manager_reject_ends_leave(): void
    {
        $leave = $this->leave($this->employee);

        $this->actingAs($this->manager)->post("/hr/leaves/{$leave->id}/manager-reject", ['rejection_reason' => 'ضغط شغل']);
        $this->actingAs($this->hr)->post("/hr/leaves/{$leave->id}/approve")->assertSessionHasErrors('error');

        $this->assertSame('rejected', $leave->fresh()->status);
        $this->assertSame('ضغط شغل', $leave->fresh()->rejection_reason);
    }

    public function test_editing_leave_clears_manager_approval(): void
    {
        $leave = $this->leave($this->employee);
        $leave->managerApprove($this->manager);

        $this->actingAs($this->employee)->put("/hr/leaves/{$leave->id}", [
            'leave_type_id' => $this->type->id, 'reason' => 'test',
            'start_date' => $leave->start_date->copy()->addDays(5)->toDateString(),
            'end_date' => $leave->end_date->copy()->addDays(5)->toDateString(),
        ])->assertSessionHasNoErrors();

        $this->assertNull($leave->fresh()->manager_approved_at);
    }

    public function test_manager_sees_team_leaves_only(): void
    {
        $team = $this->leave($this->employee);
        $other = $this->leave($this->hr);

        $this->actingAs($this->manager)->get('/hr/leaves')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('leaves.data', 1)->where('leaves.data.0.id', $team->id)->where('leaves.data.0.awaits_manager', true));
        $this->get("/hr/leaves/{$team->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canManagerApprove', true)->where('canHrApprove', false));
        $this->get("/hr/leaves/{$other->id}")->assertForbidden();
    }

    public function test_manager_cannot_be_self_or_subordinate(): void
    {
        foreach ([$this->manager->id, $this->employee->id] as $managerId) {
            $this->actingAs($this->admin)->put("/hr/employees/{$this->manager->id}", ['manager_id' => $managerId])
                ->assertSessionHasErrors('manager_id');
        }
    }

    private function approvedLeave(): Leave
    {
        $leave = $this->leave($this->employee);
        $leave->managerApprove($this->manager);
        $leave->approve($this->hr->id);

        return $leave;
    }

    /** يؤخر الإجازة يوماً، فتتداخل مع الأصلية. */
    private function change(Leave $leave, array $data = [])
    {
        return $this->actingAs($this->employee)->put("/hr/leaves/{$leave->id}", $data + [
            'leave_type_id' => $this->type->id, 'reason' => 'test',
            'start_date' => $leave->start_date->copy()->addDay()->toDateString(),
            'end_date' => $leave->end_date->copy()->addDay()->toDateString(),
        ]);
    }

    private function assertOriginalUntouched(Leave $leave): void
    {
        $fresh = $leave->fresh();
        $this->assertSame('approved', $fresh->status);
        $this->assertTrue($fresh->start_date->eq($leave->start_date) && $fresh->end_date->eq($leave->end_date));
        $this->assertSame(2.0, $this->used($this->employee));
    }

    public function test_changing_approved_leave_is_a_new_request_that_replaces_it(): void
    {
        $leave = $this->approvedLeave();
        // الرصيد المتبقي صفر: التعديل مقبول لأن أيام الأصلية تُحتسب له
        LeaveBalance::where('user_id', $this->employee->id)->update(['remaining' => 0]);

        $this->change($leave)->assertSessionHasNoErrors();
        $change = Leave::where('replaces_leave_id', $leave->id)->firstOrFail();
        $this->assertSame('pending', $change->status);
        $this->assertNull($change->manager_approved_at);
        $this->assertOriginalUntouched($leave);
        $this->get("/hr/leaves/{$leave->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('leave.pending_change_id', $change->id)->where('canModify', false));

        $this->actingAs($this->hr)->post("/hr/leaves/{$change->id}/approve")->assertSessionHasErrors('error');
        $this->actingAs($this->manager)->post("/hr/leaves/{$change->id}/manager-approve");
        $this->assertOriginalUntouched($leave);
        $this->actingAs($this->hr)->post("/hr/leaves/{$change->id}/approve")->assertSessionHasNoErrors();

        $this->assertSame('cancelled', $leave->fresh()->status);
        $this->assertSame('approved', $change->fresh()->status);
        $this->assertSame(2.0, $this->used($this->employee));
    }

    public function test_rejected_change_leaves_the_original_approved(): void
    {
        $leave = $this->approvedLeave();

        $this->change($leave);
        $first = Leave::latest('id')->firstOrFail();
        $this->actingAs($this->manager)->post("/hr/leaves/{$first->id}/manager-reject");
        $this->assertSame('rejected', $first->fresh()->status);
        $this->assertOriginalUntouched($leave);

        $this->change($leave);
        $second = Leave::latest('id')->firstOrFail();
        $this->actingAs($this->manager)->post("/hr/leaves/{$second->id}/manager-approve");
        $this->actingAs($this->hr)->post("/hr/leaves/{$second->id}/reject");
        $this->assertSame('rejected', $second->fresh()->status);
        $this->assertOriginalUntouched($leave);
    }

    public function test_only_one_pending_change_and_reason_only_edit_is_in_place(): void
    {
        $leave = $this->approvedLeave();

        $this->change($leave, ['reason' => 'سبب أوضح', 'start_date' => $leave->start_date->toDateString(), 'end_date' => $leave->end_date->toDateString()])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, Leave::count());
        $this->assertSame('سبب أوضح', $leave->fresh()->reason);

        $this->change($leave)->assertSessionHasNoErrors();
        $this->change($leave)->assertSessionHasErrors('error');
        $this->assertSame(2, Leave::count());
    }

    public function test_cancelling_or_deleting_the_original_cancels_the_pending_change(): void
    {
        foreach (['cancel', 'delete'] as $action) {
            $leave = $this->approvedLeave();
            $this->change($leave)->assertSessionHasNoErrors();
            $change = Leave::where('replaces_leave_id', $leave->id)->firstOrFail();

            $action === 'cancel'
                ? $this->post("/hr/leaves/{$leave->id}/cancel")
                : $this->actingAs($this->admin)->delete("/hr/leaves/{$leave->id}");

            $this->assertSame('cancelled', $change->fresh()->status, $action);
            $this->assertSame(0.0, $this->used($this->employee), $action);
            $leave->fresh()?->delete();
            $change->delete();
        }
    }

    public function test_adjustment_counts_in_payroll_only_after_both_stages(): void
    {
        $addition = $this->adjustment($this->employee, $this->employee, 'addition', 500);
        $deduction = $this->adjustment($this->employee, $this->employee, 'deduction', 200);
        $before = $this->payroll()['net_salary'];

        foreach ([$addition, $deduction] as $row) {
            $this->actingAs($this->hr)->post("/hr/salary-adjustments/{$row->id}/approve")->assertSessionHas('error');
            $this->actingAs($this->manager)->post("/hr/salary-adjustments/{$row->id}/manager-approve");
        }
        $this->assertSame($before, $this->payroll()['net_salary']);

        foreach ([$addition, $deduction] as $row) {
            $this->actingAs($this->hr)->post("/hr/salary-adjustments/{$row->id}/approve")->assertSessionHasNoErrors();
        }
        $calculated = $this->payroll();
        $this->assertEquals($before + 300, $calculated['net_salary']);

        // الحفظ ثم إعادة الحساب لا يكرر البنود
        $salary = new Salary(['user_id' => $this->employee->id, 'year' => now()->year, 'month' => now()->month, 'status' => 'pending']);
        app(PayrollCalculationService::class)->applyToSalary($salary, $calculated);
        $salary->save();
        $this->assertEquals($before + 300, (float) $salary->net_salary);
        $this->assertEquals($before + 300, $this->payroll()['net_salary']);
    }

    public function test_hr_approval_updates_the_pending_salary_and_refuses_an_approved_one(): void
    {
        $salary = Salary::create(['user_id' => $this->employee->id, 'year' => now()->year, 'month' => now()->month, 'base_salary' => 3000, 'status' => 'pending']);
        $first = $this->adjustment($this->manager, $this->employee, 'addition', 500);
        $this->actingAs($this->hr)->post("/hr/salary-adjustments/{$first->id}/approve")->assertSessionHasNoErrors();
        $this->assertEquals(3500, (float) $salary->fresh()->net_salary);

        $salary->fresh()->update(['status' => 'approved']);
        $late = $this->adjustment($this->manager, $this->employee, 'deduction', 100);
        $this->actingAs($this->hr)->post("/hr/salary-adjustments/{$late->id}/approve")->assertSessionHas('error');
        $this->assertSame('pending', $late->fresh()->status);
    }

    public function test_adjustment_manager_reject_and_self_approval(): void
    {
        $row = $this->adjustment($this->employee, $this->employee);
        $this->actingAs($this->manager)->post("/hr/salary-adjustments/{$row->id}/manager-reject", ['rejection_reason' => 'لا']);
        $this->actingAs($this->hr)->post("/hr/salary-adjustments/{$row->id}/approve")->assertSessionHas('error');
        $this->assertSame('rejected', $row->fresh()->status);

        $own = $this->adjustment($this->hr, $this->hr);
        $this->actingAs($this->hr)->post("/hr/salary-adjustments/{$own->id}/approve")->assertForbidden();
        $this->assertSame('pending', $own->fresh()->status);
    }

    public function test_adjustment_amounts_are_private(): void
    {
        $row = $this->adjustment($this->employee, $this->employee);
        $peer = $this->userWith(['hr.salary_adjustment.view', 'hr.salary_adjustment.create', 'hr.salary_adjustment.approve']);

        foreach ([[$this->employee, 1], [$this->manager, 1], [$this->hr, 1], [$peer, 0]] as [$viewer, $count]) {
            $this->actingAs($viewer)->get('/hr/salary-adjustments')->assertInertia(fn (AssertableInertia $page) => $page->has('requests.data', $count));
        }
        $this->actingAs($peer)->post("/hr/salary-adjustments/{$row->id}/approve")->assertForbidden();
        $this->post('/hr/salary-adjustments', [
            'user_id' => $this->employee->id, 'type' => 'deduction', 'amount' => 1, 'month' => now()->month, 'year' => now()->year, 'reason' => 'x',
        ])->assertForbidden();
    }

    public function test_pending_leave_edit_validates_the_merged_dates_and_balance(): void
    {
        $leave = $this->leave($this->employee);

        foreach ([['start_date' => $leave->end_date->copy()->addDays(3)->toDateString()], ['end_date' => $leave->start_date->copy()->addDays(40)->toDateString()]] as $data) {
            $this->actingAs($this->employee)->put("/hr/leaves/{$leave->id}", $data)->assertSessionHasErrors('error');
        }

        $this->assertSame(2, $leave->fresh()->total_days);
        $this->assertTrue($leave->fresh()->end_date->eq($leave->end_date));
    }

    public function test_changing_the_leave_type_recomputes_is_paid(): void
    {
        $leave = $this->leave($this->employee);
        $unpaid = LeaveType::create(['name' => 'Unpaid', 'name_ar' => 'بدون أجر', 'code' => 'UNP-2', 'max_days_per_year' => 21, 'is_paid' => false]);
        LeaveBalance::create(['user_id' => $this->employee->id, 'leave_type_id' => $unpaid->id, 'year' => $leave->start_date->year, 'allocated' => 21, 'used' => 0, 'pending' => 0, 'remaining' => 21]);

        $this->actingAs($this->employee)->put("/hr/leaves/{$leave->id}", ['leave_type_id' => $unpaid->id])->assertSessionHasNoErrors();

        $this->assertFalse($leave->fresh()->is_paid);
    }

    public function test_change_is_refused_once_the_original_has_started(): void
    {
        $leave = $this->approvedLeave();
        $this->change($leave);
        $change = Leave::latest('id')->firstOrFail();
        $change->managerApprove($this->manager);
        $this->travelTo($leave->start_date->copy()->addHours(9));

        $this->actingAs($this->hr)->post("/hr/leaves/{$change->id}/approve")->assertSessionHasErrors('error');

        $this->assertSame('pending', $change->fresh()->status);
        $this->assertOriginalUntouched($leave);
    }

    public function test_approval_refuses_overlap_and_stale_double_approval(): void
    {
        $first = $this->leave($this->manager);
        $second = $this->leave($this->manager);
        $stale = Leave::findOrFail($first->id);

        $this->actingAs($this->hr)->post("/hr/leaves/{$first->id}/approve")->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->post("/hr/leaves/{$second->id}/approve")->assertSessionHasErrors('error');
        try {
            $stale->approve($this->hr->id);
            $this->fail('approved twice');
        } catch (\Exception) {
        }

        $this->assertSame('pending', $second->fresh()->status);
        $this->assertSame(2.0, $this->used($this->manager));
    }

    public function test_user_cannot_change_own_manager(): void
    {
        $role = Role::where('slug', $this->employee->roles()->value('slug'))->firstOrFail();
        $role->permissions()->attach(Permission::whereIn('slug', ['hr.employees.view', 'hr.employees.edit'])->pluck('id'));
        $this->employee->clearPermissionSlugsCache();
        $data = ['name' => $this->employee->name, 'email' => $this->employee->email, 'role' => $role->slug, 'status' => 'active', 'phone' => '01000000000', 'date_of_birth' => '1990-01-01', 'experience_years' => 3, 'marital_status' => 'single', 'gender' => 'male'];

        foreach ([null, $this->hr->id] as $managerId) {
            $this->actingAs($this->employee)->put("/hr/employees/{$this->employee->id}", $data + ['manager_id' => $managerId])
                ->assertSessionHasErrors('manager_id');
        }

        $this->assertSame($this->manager->id, $this->employee->fresh()->manager_id);
    }

    public function test_reason_only_edit_of_approved_leave_keeps_manager_approval(): void
    {
        $leave = $this->approvedLeave();

        $this->actingAs($this->employee)->put("/hr/leaves/{$leave->id}", ['reason' => 'أوضح'])->assertSessionHasNoErrors();

        $this->assertNotNull($leave->fresh()->manager_approved_at);
        $this->assertSame($this->manager->id, (int) $leave->fresh()->manager_approved_by);
    }
}
