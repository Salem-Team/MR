<?php

namespace Tests\Feature;

use App\Models\Salary;
use App\Models\SalaryAdjustmentRequest;
use App\Models\SalaryAdvanceRequest;
use App\Models\User;
use App\Services\HR\PayrollCalculationService;
use Tests\Feature\Finance\FinanceAuditTestCase;

class HrInstallmentPostponeTest extends FinanceAuditTestCase
{
    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfMonth()->addDays(10));
        $this->employee = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant, 'salary' => 3000]);
    }

    private function salary(string $status = 'pending'): Salary
    {
        $service = app(PayrollCalculationService::class);
        $salary = new Salary(['user_id' => $this->employee->id, 'year' => now()->year, 'month' => now()->month, 'status' => 'pending']);
        $service->applyToSalary($salary, $service->calculateForUser($this->employee->id, now()->year, now()->month));
        $salary->status = $status;
        $salary->save();

        return $salary;
    }

    private function advance(): SalaryAdvanceRequest
    {
        return SalaryAdvanceRequest::withoutEvents(fn () => SalaryAdvanceRequest::forceCreate([
            'user_id' => $this->employee->id, 'amount' => 900, 'remaining_balance' => 900, 'monthly_deduction' => 300,
            'repayment_type' => 'installments', 'installment_months' => 3, 'status' => 'disbursed',
            'disbursement_date' => now(), 'reason' => 't',
        ]));
    }

    private function toggle(SalaryAdvanceRequest $advance, string $method = 'post')
    {
        return $this->{$method}("/hr/salary-advance-requests/{$advance->id}/postpone", ['month' => now()->month, 'year' => now()->year]);
    }

    public function test_postponed_advance_month_is_not_deducted_and_schedule_runs_longer(): void
    {
        $advance = $this->advance();
        $salary = $this->salary();
        $this->assertEquals(2700, (float) $salary->net_salary);

        $this->toggle($advance)->assertSessionHas('success');
        $this->assertEquals(3000, (float) $salary->fresh()->net_salary);
        $schedule = $advance->fresh()->schedule();
        $this->assertSame(['postponed', 'due', 'due', 'due'], array_column($schedule, 'status'));
        $this->assertEquals(900, array_sum(array_column($schedule, 'amount')));

        $this->toggle($advance, 'delete')->assertSessionHas('success');
        $this->assertEquals(2700, (float) $salary->fresh()->net_salary);
        $this->toggle($advance)->assertSessionHas('success');
    }

    public function test_paying_the_salary_does_not_repay_a_postponed_advance(): void
    {
        // الراتب كله يقفل القسط (صافي صفر) فلا يحتاج رصيد نقدية
        $this->employee->forceFill(['salary' => 300])->save();
        $skipped = $this->advance();
        $due = $this->advance();
        $this->toggle($skipped)->assertSessionHas('success');
        $salary = $this->salary('approved');

        $this->post(route('hr.salaries.mark-as-paid', $salary->id), ['payment_method' => 'cash'])->assertSessionHasNoErrors();

        $this->assertEquals(900, (float) $skipped->fresh()->remaining_balance);
        $this->assertEquals(600, (float) $due->fresh()->remaining_balance);
        $this->assertSame('paid', $due->fresh()->schedule()[0]['status']);
    }

    public function test_locked_month_cannot_be_postponed(): void
    {
        $advance = $this->advance();
        $row = SalaryAdjustmentRequest::create([
            'user_id' => $this->employee->id, 'created_by' => $this->admin->id, 'type' => 'deduction', 'amount' => 50,
            'month' => now()->month, 'year' => now()->year, 'status' => 'approved', 'reason' => 't',
        ]);
        $this->salary('approved');

        $this->toggle($advance)->assertSessionHas('error');
        $this->post("/hr/salary-adjustments/{$row->id}/postpone")->assertSessionHas('error');

        $this->assertSame(0, $advance->postponements()->count());
        $this->assertSame(now()->month, $row->fresh()->month);
    }

    public function test_split_deduction_is_approved_together_and_postponed_after_the_last_row(): void
    {
        $salary = $this->salary();
        $this->post('/hr/salary-adjustments', [
            'user_id' => $this->employee->id, 'type' => 'deduction', 'amount' => 100, 'months' => 3,
            'month' => now()->month, 'year' => now()->year, 'reason' => 't',
        ])->assertSessionHasNoErrors();
        $rows = SalaryAdjustmentRequest::orderBy('id')->get();
        $this->assertSame([33.33, 33.33, 33.34], $rows->map(fn ($r) => (float) $r->amount)->all());
        $this->assertSame(1, $rows->pluck('group_id')->unique()->count());

        $this->post("/hr/salary-adjustments/{$rows[0]->id}/approve")->assertSessionHas('success');
        $this->assertSame(3, SalaryAdjustmentRequest::where('status', 'approved')->count());
        $this->assertEquals(2966.67, (float) $salary->fresh()->net_salary);

        $this->post("/hr/salary-adjustments/{$rows[0]->id}/postpone")->assertSessionHas('success');
        $moved = $rows[0]->fresh();
        $expected = now()->startOfMonth()->addMonths(3);
        $this->assertSame([$expected->month, $expected->year], [$moved->month, $moved->year]);
        $this->assertSame([now()->month, now()->year], [$moved->original_month, $moved->original_year]);
        $this->assertEquals(3000, (float) $salary->fresh()->net_salary);
    }
}
