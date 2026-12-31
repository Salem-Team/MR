<?php

namespace Tests\Feature\HR;

use App\Models\Permission;
use App\Models\Role;
use App\Models\SalaryAdvanceRequest;
use App\Models\User;
use App\Services\HR\PayrollCalculationService;
use Tests\Feature\Finance\FinanceAuditTestCase;

class AdvanceStartAndPostponeRequestTest extends FinanceAuditTestCase
{
    private User $employee;

    private User $approver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfMonth()->addDays(10));
        $this->employee = $this->userWith(['hr.salary_advance.view', 'hr.salary_advance.create']);
        $this->approver = $this->userWith(['hr.salary_advance.view', 'hr.salary_advance.approve']);
    }

    private function userWith(array $slugs): User
    {
        $role = Role::create(['name' => 'r', 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
        $user = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant, 'salary' => 3000]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function advance(array $extra = []): SalaryAdvanceRequest
    {
        return SalaryAdvanceRequest::withoutEvents(fn () => SalaryAdvanceRequest::forceCreate($extra + [
            'user_id' => $this->employee->id, 'amount' => 900, 'remaining_balance' => 900, 'monthly_deduction' => 300,
            'repayment_type' => 'installments', 'installment_months' => 3, 'status' => 'disbursed',
            'disbursement_date' => now(), 'reason' => 't',
        ]));
    }

    private function deduction(int $monthsAhead = 0): float
    {
        $date = now()->startOfMonth()->addMonths($monthsAhead);

        return (float) app(PayrollCalculationService::class)->calculateForUser($this->employee->id, $date->year, $date->month)['deduction_advance'];
    }

    private function months(SalaryAdvanceRequest $advance): array
    {
        return array_map(fn ($r) => sprintf('%04d-%02d', $r['year'], $r['month']), $advance->fresh()->schedule());
    }

    private function ahead(int $months): string
    {
        return now()->startOfMonth()->addMonths($months)->format('Y-m');
    }

    private function request(SalaryAdvanceRequest $advance)
    {
        return $this->actingAs($this->employee)->post("/hr/salary-advance-requests/{$advance->id}/postpone-request", [
            'month' => now()->month, 'year' => now()->year, 'reason' => 'ظرف',
        ]);
    }

    private function decide(SalaryAdvanceRequest $advance, string $verb, ?User $as = null, array $data = [])
    {
        $row = $advance->postponements()->firstOrFail();

        return $this->actingAs($as ?? $this->approver)->post("/hr/salary-advance-requests/{$advance->id}/postponements/{$row->id}/{$verb}", $data);
    }

    public function test_start_month_is_respected_by_payroll_and_schedule(): void
    {
        $advance = $this->advance(['repayment_start_date' => $this->ahead(2).'-01']);

        $this->assertSame([0.0, 0.0, 300.0], [$this->deduction(0), $this->deduction(1), $this->deduction(2)]);
        $this->assertSame([$this->ahead(2), $this->ahead(3), $this->ahead(4)], $this->months($advance));
    }

    public function test_disbursement_after_the_start_month_starts_at_disbursement(): void
    {
        $advance = $this->advance(['repayment_start_date' => now()->startOfMonth()->subMonths(2)->toDateString()]);

        $this->assertSame($this->ahead(0), $this->months($advance)[0]);
        $this->assertSame(0.0, $this->deduction(-1));
        $this->assertSame(300.0, $this->deduction(0));
    }

    public function test_create_stores_the_start_month_and_rejects_a_past_one(): void
    {
        $data = ['amount' => 900, 'reason' => 'سلفة للتجربة', 'payment_method' => 'cash', 'repayment_type' => 'installments', 'installment_months' => 3];

        $this->actingAs($this->employee)->post('/hr/salary-advance-requests', $data + ['repayment_start' => $this->ahead(-1)])
            ->assertSessionHasErrors('repayment_start');
        $this->actingAs($this->employee)->post('/hr/salary-advance-requests', $data + ['repayment_start' => $this->ahead(1)])
            ->assertSessionHasNoErrors();

        $this->assertSame($this->ahead(1).'-01', SalaryAdvanceRequest::sole()->repayment_start_date->toDateString());
    }

    public function test_pending_request_has_no_effect_and_approval_shifts_the_end_by_one_month(): void
    {
        $advance = $this->advance();

        $this->request($advance)->assertSessionHas('success');
        $this->request($advance)->assertSessionHas('error');
        $this->assertSame(300.0, $this->deduction());
        $this->assertSame([$this->ahead(0), $this->ahead(1), $this->ahead(2)], $this->months($advance));

        $this->decide($advance, 'approve')->assertSessionHas('success');
        $this->assertSame(0.0, $this->deduction());
        $this->assertSame($this->ahead(3), $this->months($advance)[3]);
    }

    public function test_rejection_leaves_the_schedule_and_allows_asking_again(): void
    {
        $advance = $this->advance();
        $this->request($advance);

        $this->decide($advance, 'reject', data: ['rejection_reason' => 'لا'])->assertSessionHas('success');
        $this->assertSame([$this->ahead(0), $this->ahead(1), $this->ahead(2)], $this->months($advance));
        $this->assertSame('لا', $advance->postponements()->sole()->rejection_reason);

        $this->request($advance)->assertSessionHas('success');
        $this->assertSame('pending', $advance->postponements()->sole()->status);
    }

    public function test_owner_cannot_decide_and_others_cannot_request(): void
    {
        $advance = $this->advance();
        $other = $this->userWith(['hr.salary_advance.view']);
        $this->actingAs($other)->post("/hr/salary-advance-requests/{$advance->id}/postpone-request", ['month' => now()->month, 'year' => now()->year])
            ->assertForbidden();

        $this->request($advance);
        $this->employee->roles->first()->permissions()->attach(Permission::where('slug', 'hr.salary_advance.approve')->value('id'));
        $this->employee->clearPermissionSlugsCache();
        $this->decide($advance, 'approve', $this->employee)->assertForbidden();
        $this->assertSame('pending', $advance->postponements()->sole()->status);
    }

    public function test_bulk_reject_skips_own_requests(): void
    {
        $pending = ['status' => 'pending_hr_review', 'disbursement_date' => null];
        $theirs = $this->advance($pending);
        $own = $this->advance(['user_id' => $this->approver->id] + $pending);

        $this->actingAs($this->approver)->post('/hr/salary-advance-requests/bulk-reject', ['ids' => [$theirs->id, $own->id], 'rejection_reason' => 'x'])
            ->assertSessionHas('success');

        $this->assertSame('rejected', $theirs->fresh()->status);
        $this->assertSame('pending_hr_review', $own->fresh()->status);
    }

    public function test_only_the_super_admin_approves_their_own_advance(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $mine = $this->advance(['user_id' => $admin->id, 'status' => 'pending_hr_review']);
        $this->actingAs($admin)->post("/hr/salary-advance-requests/{$mine->id}/approve-hr")->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('pending_admin_review', $mine->fresh()->status);

        $theirs = $this->advance(['user_id' => $this->approver->id, 'status' => 'pending_hr_review']);
        $this->actingAs($this->approver)->post("/hr/salary-advance-requests/{$theirs->id}/approve-hr")->assertForbidden();
        $this->assertSame('pending_hr_review', $theirs->fresh()->status);
    }
}
