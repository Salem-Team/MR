<?php

namespace Tests\Feature\HR;

use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\JournalEntryLine;
use App\Models\Leave;
use App\Models\LeaveType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Salary;
use App\Models\SalaryAdjustmentRequest;
use App\Models\SalaryAdvanceRequest;
use App\Models\User;
use Tests\Feature\Finance\FinanceAuditTestCase;

/** سيناريوهات شركة التشطيبات: خصومات وسلف وإجازات ورواتب، وأثرها في الدفاتر مرة واحدة. */
class FinishingCompanyScenariosTest extends FinanceAuditTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->fundCash();
    }

    private function employee(array $slugs = [], float $salary = 3000): User
    {
        $user = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant, 'salary' => $salary]);
        if ($slugs) {
            $role = Role::create(['name' => 'r', 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
            $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
            $user->syncRoles([$role->id]);
            $user->clearPermissionSlugsCache();
        }

        return $user;
    }

    private function adjustment(User $user, string $type, float $amount): void
    {
        SalaryAdjustmentRequest::create([
            'user_id' => $user->id, 'created_by' => $this->admin->id, 'type' => $type, 'amount' => $amount,
            'month' => now()->month, 'year' => now()->year, 'status' => 'approved', 'reason' => 'x',
        ]);
    }

    private function advance(User $user, float $amount, float $monthly): SalaryAdvanceRequest
    {
        return SalaryAdvanceRequest::create([
            'user_id' => $user->id, 'amount' => $amount, 'monthly_deduction' => $monthly, 'remaining_balance' => $amount,
            'status' => 'disbursed', 'reason' => 'سلفة', 'repayment_type' => 'installments', 'installment_months' => 2,
        ]);
    }

    private function calculate(User $user): Salary
    {
        $this->actingAs($this->admin)->postJson(route('hr.salaries.calculate'), ['user_id' => $user->id, 'year' => now()->year, 'month' => now()->month])->assertSuccessful();

        return Salary::where('user_id', $user->id)->sole();
    }

    private function pay(Salary $salary): void
    {
        $this->actingAs($this->admin)->post(route('hr.salaries.approve', $salary), [])->assertSessionHasNoErrors();
        $this->post(route('hr.salaries.mark-as-paid', $salary), ['payment_method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $salary->fresh()->status);
    }

    private function balance(string $code): float
    {
        return round((float) JournalEntryLine::query()->where('account_id', ChartOfAccount::where('account_code', $code)->value('id'))
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))
            ->get()->sum(fn ($l) => $l->debit_amount - $l->credit_amount), 2) + 0.0;
    }

    private function salaryEntries(Salary $salary): int
    {
        return JournalEntry::where('reference_type', 'salary')->where('reference_id', $salary->id)->count();
    }

    public function test_bonus_and_damage_penalty_reach_the_ledger_once(): void
    {
        $user = $this->employee();
        $this->adjustment($user, 'addition', 500);
        $this->adjustment($user, 'deduction', 800);
        $salary = $this->calculate($user);
        $this->assertEquals(2700, $salary->net_salary);
        $this->pay($salary);
        $this->assertSame(1, $this->salaryEntries($salary));
        $this->assertEquals(2700, $this->balance('5100'));
    }

    public function test_penalty_larger_than_salary_never_goes_negative(): void
    {
        $user = $this->employee();
        $this->adjustment($user, 'deduction', 5000);
        $salary = $this->calculate($user);
        $this->assertEquals(0, $salary->net_salary);
        $this->pay($salary);
        $this->assertEquals(0, $this->balance('5100'));
    }

    public function test_advance_bigger_than_salary_is_carried_to_next_month(): void
    {
        $user = $this->employee();
        $advance = $this->advance($user, 5000, 4000);
        $salary = $this->calculate($user);
        $this->assertEquals(0, $salary->net_salary);
        $this->pay($salary);
        $this->assertEquals(2000, $advance->fresh()->remaining_balance);
        $this->assertSame('disbursed', $advance->fresh()->status);
        $this->assertSame(1, $this->salaryEntries($salary));
        $this->assertEquals(-3000, $this->balance('1300'));
        $this->assertEquals(3000, $this->balance('5100'));
    }

    public function test_several_advances_installments_are_deducted_together(): void
    {
        $user = $this->employee();
        $first = $this->advance($user, 1000, 500);
        $second = $this->advance($user, 600, 300);
        $salary = $this->calculate($user);
        $this->assertEquals(2200, $salary->net_salary);
        $this->pay($salary);
        $this->assertEquals(500, $first->fresh()->remaining_balance);
        $this->assertEquals(300, $second->fresh()->remaining_balance);
    }

    public function test_payroll_run_twice_and_edits_after_payment_are_refused(): void
    {
        $user = $this->employee();
        $this->calculate($user);
        $salary = $this->calculate($user);
        $this->pay($salary);

        $this->post(route('hr.salaries.calculate'), ['user_id' => $user->id, 'year' => now()->year, 'month' => now()->month])->assertSessionHasErrors('error');
        $this->post(route('hr.salaries.mark-as-paid', $salary), ['payment_method' => 'cash'])->assertSessionHasErrors('error');
        $this->delete(route('hr.salaries.destroy', $salary));
        $this->post(route('hr.salaries.cancel', $salary), ['reason' => 'x']);
        $this->assertSame('paid', $salary->fresh()->status);
        $this->assertSame(1, $this->salaryEntries($salary));
        $this->assertEquals(3000, $this->balance('5100'));
    }

    public function test_nobody_approves_or_disburses_own_advance(): void
    {
        $user = $this->employee(['hr.salary_advance.view', 'hr.salary_advance.approve']);
        foreach (['approve-hr' => 'pending_hr_review', 'approve-admin' => 'pending_admin_review', 'disburse' => 'approved'] as $action => $status) {
            $advance = $this->advance($user, 1000, 500);
            $advance->update(['status' => $status]);
            $this->actingAs($user)->post(route("hr.salary-advance-requests.{$action}", $advance))->assertForbidden();
            $this->assertSame($status, $advance->fresh()->status);
        }
    }

    public function test_employee_cannot_see_another_salary(): void
    {
        $salary = $this->calculate($this->employee());
        $other = $this->employee(['hr.salaries.view']);

        $this->actingAs($other)->get(route('hr.salaries.show', $salary))->assertForbidden();
        $this->actingAs($other)->get(route('hr.salaries.user-history', $salary->user_id))->assertForbidden();
    }

    public function test_unpaid_leave_is_deducted_and_over_balance_leave_is_rejected(): void
    {
        $user = $this->employee(['hr.leaves.view', 'hr.leaves.create']);
        $unpaid = LeaveType::create(['name' => 'u', 'name_ar' => 'بدون أجر', 'max_days_per_year' => 30, 'is_paid' => false, 'is_active' => true]);
        $annual = LeaveType::create(['name' => 'a', 'name_ar' => 'سنوية', 'max_days_per_year' => 2, 'is_paid' => true, 'is_active' => true]);
        Leave::create([
            'user_id' => $user->id, 'leave_type_id' => $unpaid->id, 'start_date' => now()->startOfMonth(), 'end_date' => now()->startOfMonth()->addDays(2),
            'total_days' => 3, 'reason' => 'x', 'status' => 'approved', 'is_paid' => false,
        ]);
        $salary = $this->calculate($user);
        $this->assertLessThan(3000, (float) $salary->net_salary);

        $this->actingAs($user)->post(route('hr.leaves.store'), [
            'leave_type_id' => $annual->id, 'start_date' => now()->addDays(10)->toDateString(), 'end_date' => now()->addDays(20)->toDateString(), 'reason' => 'x',
        ])->assertSessionHasErrors();
        $this->assertSame(0, Leave::where('leave_type_id', $annual->id)->count());
    }

    /** لا تقسيم لشهر إنهاء الخدمة ولا تسوية للسلفة: السلوك الحالي، القرار للمالك. */
    public function test_current_termination_behaviour_keeps_full_salary_and_one_installment(): void
    {
        $user = $this->employee();
        $advance = $this->advance($user, 2000, 500);
        $this->post(route('hr.employees.terminate', $user))->assertSessionHasNoErrors();
        $salary = $this->calculate($user->fresh());
        $this->assertEquals(2500, $salary->net_salary);
        $this->assertEquals(2000, $advance->fresh()->remaining_balance);
    }

    public function test_damage_above_stock_is_refused_and_stock_stays(): void
    {
        $warehouse = \App\Models\Warehouse::create(['name' => 'م', 'location' => 'x', 'tenant_id' => $this->tenant]);
        $item = \App\Models\InventoryItem::create(['name' => 'خشب', 'unit' => 'لوح', 'quantity' => 2, 'purchase_price' => 10, 'warehouse_id' => $warehouse->id]);

        $this->post(route('warehouses.damage.store'), ['item_id' => $item->id, 'quantity' => 3, 'reason' => 'damage'])->assertSessionHasErrors('error');
        $this->assertEquals(2, $item->fresh()->quantity);
    }

    public function test_two_cash_repayments_each_post_once(): void
    {
        $advance = $this->advance($this->employee(), 1000, 500);
        foreach ([300, 200] as $amount) {
            $this->postJson(route('hr.salary-advance-requests.repayment', $advance), ['amount' => $amount])->assertOk();
        }
        $this->assertEquals(500, $advance->fresh()->remaining_balance);
        $this->assertEquals(-500, $this->balance('1300'));
    }
}
