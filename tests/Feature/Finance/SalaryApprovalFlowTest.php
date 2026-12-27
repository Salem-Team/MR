<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\JournalEntry;
use App\Models\Salary;

class SalaryApprovalFlowTest extends FinanceAuditTestCase
{
    public function test_salary_is_approved_then_paid_and_cannot_skip_approval(): void
    {
        $this->fundCash();
        $salary = Salary::create([
            'tenant_id' => $this->tenant, 'user_id' => $this->admin->id, 'year' => now()->year, 'month' => now()->month,
            'base_salary' => 1000, 'status' => 'pending', 'processed_by' => $this->admin->id,
        ]);

        $this->post(route('hr.salaries.mark-as-paid', $salary))->assertSessionHasErrors('error');
        $this->post(route('hr.salaries.bulk-mark-as-paid'), ['salary_ids' => [$salary->id]]);
        $this->assertSame('pending', $salary->fresh()->status);

        $this->post(route('hr.salaries.approve', $salary))->assertSessionHasNoErrors();
        $this->assertSame('approved', $salary->fresh()->status);
        $this->assertSame(0, JournalEntry::where('reference_type', 'salary')->count());

        $this->post(route('hr.salaries.mark-as-paid', $salary))->assertSessionHasErrors('payment_method');
        $this->post(route('hr.salaries.mark-as-paid', $salary), ['payment_method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $salary->fresh()->status);
        $this->assertSame(1, JournalEntry::where('reference_type', 'salary')->count());
    }
}
