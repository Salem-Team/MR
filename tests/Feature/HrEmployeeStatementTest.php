<?php

namespace Tests\Feature;

use App\Models\Salary;
use App\Models\SalaryAdjustmentRequest;
use App\Models\SalaryAdvanceRequest;
use App\Models\User;
use App\Services\HR\PayrollCalculationService;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Finance\FinanceAuditTestCase;

class HrEmployeeStatementTest extends FinanceAuditTestCase
{
    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfMonth()->addDays(10));
        $this->employee = $this->user(['salary' => 3000]);
    }

    private function user(array $extra = []): User
    {
        return User::factory()->create($extra + ['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant]);
    }

    public function test_totals_with_a_postponed_installment_and_a_paid_salary(): void
    {
        $advance = SalaryAdvanceRequest::withoutEvents(fn () => SalaryAdvanceRequest::forceCreate([
            'user_id' => $this->employee->id, 'amount' => 900, 'remaining_balance' => 600, 'monthly_deduction' => 300,
            'repayment_type' => 'installments', 'installment_months' => 3, 'status' => 'disbursed',
            'disbursement_date' => now(), 'reason' => 't',
        ]));
        // طلب غير معتمد لا يدخل الإجماليات
        SalaryAdvanceRequest::withoutEvents(fn () => SalaryAdvanceRequest::forceCreate([
            'user_id' => $this->employee->id, 'amount' => 5000, 'remaining_balance' => 5000, 'repayment_type' => 'single',
            'status' => 'pending_hr_review', 'reason' => 't',
        ]));
        $next = now()->startOfMonth()->addMonth();
        $advance->postponements()->create(['month' => $next->month, 'year' => $next->year]);
        foreach ([['deduction', 100, 'approved'], ['addition', 50, 'approved'], ['deduction', 999, 'pending']] as [$type, $amount, $status]) {
            SalaryAdjustmentRequest::create([
                'tenant_id' => $this->tenant, 'user_id' => $this->employee->id, 'created_by' => $this->admin->id,
                'type' => $type, 'amount' => $amount, 'month' => now()->month, 'year' => now()->year, 'reason' => 't', 'status' => $status,
            ]);
        }
        $service = app(PayrollCalculationService::class);
        $salary = new Salary(['user_id' => $this->employee->id, 'year' => now()->year, 'month' => now()->month, 'status' => 'pending']);
        $service->applyToSalary($salary, $service->calculateForUser($this->employee->id, now()->year, now()->month));
        // بلا أحداث: السداد محسوب في remaining_balance أعلاه
        Salary::withoutEvents(fn () => $salary->forceFill(['tenant_id' => $this->tenant, 'status' => 'paid', 'payment_date' => now()])->save());

        $this->get("/hr/employees/{$this->employee->id}/statement")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('HR/Employees/Statement')
            ->where('totals.advances_taken', fn ($v) => (float) $v === 900.0)
            ->where('totals.advances_repaid', fn ($v) => (float) $v === 300.0)
            ->where('totals.advances_outstanding', fn ($v) => (float) $v === 600.0)
            ->where('totals.deductions', fn ($v) => (float) $v === 100.0)
            ->where('totals.additions', fn ($v) => (float) $v === 50.0)
            ->where('totals.deductions_applied', fn ($v) => (float) $v === 100.0)
            ->where('totals.net_paid', fn ($v) => (float) $v === (float) $salary->net_salary)
            ->where('advances.1.schedule', fn ($rows) => collect($rows)->pluck('status')->all() === ['paid', 'postponed', 'due', 'due']));

        // فلتر التاريخ يخفي الحركات ولا يغيّر الرصيد
        $this->get("/hr/employees/{$this->employee->id}/statement?from=2000-01&to=2000-02")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('advances', 0)->has('salaries', 0)->has('adjustments', 0)
            ->where('totals.advances_outstanding', fn ($v) => (float) $v === 600.0));
    }

    public function test_only_the_owner_or_salary_viewers_may_open_it(): void
    {
        $manager = $this->user();
        $this->employee->forceFill(['manager_id' => $manager->id])->save();
        $url = "/hr/employees/{$this->employee->id}/statement";

        $this->actingAs($this->employee)->get($url)->assertOk();
        $this->actingAs($manager)->get($url)->assertForbidden();
        $this->actingAs($this->user())->get($url)->assertForbidden();
        $this->actingAs($this->admin)->get($url)->assertOk();
    }
}
