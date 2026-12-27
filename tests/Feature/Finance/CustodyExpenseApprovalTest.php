<?php

namespace Tests\Feature\Finance;

use App\Models\Custody;
use App\Models\CustodyExpense;
use App\Models\Finance\ChartOfAccount;
use App\Services\Finance\JournalEntryService;
use PHPUnit\Framework\Attributes\Test;

class CustodyExpenseApprovalTest extends FinanceAuditTestCase
{
    private function balance(string $code): float
    {
        return (float) ChartOfAccount::where('account_code', $code)->firstOrFail()->current_balance;
    }

    #[Test]
    public function expense_waits_for_approval_and_settlement_returns_the_leftover(): void
    {
        $this->fundCash();
        foreach ([['1100', 'assets'], ['1300', 'assets'], ['5200', 'expenses']] as [$code, $type]) {
            ChartOfAccount::firstOrCreate(['account_code' => $code], ['account_name' => $code, 'account_type' => $type, 'is_active' => true]);
        }
        $custody = Custody::create([
            'employee_id' => $this->admin->id, 'amount' => 1000, 'status' => Custody::STATUS_APPROVED,
            'given_at' => now(), 'created_by' => $this->admin->id,
        ]);
        $journal = app(JournalEntryService::class);
        $journal->postEntry($journal->createFromCustody($custody->fresh()), $this->admin->id);

        $payload = ['type' => 'expenses', 'expense_category' => 'other', 'amount' => 300, 'description' => 'بند', 'expense_date' => now()->toDateString(), 'payment_method' => 'cash'];
        $this->post(route('custodies.add-expense', $custody), $payload)->assertSessionHasNoErrors();
        $this->post(route('custodies.add-expense', $custody), array_merge($payload, ['amount' => 100]))->assertSessionHasNoErrors();
        [$first, $second] = CustodyExpense::orderBy('id')->get()->all();

        $this->assertSame('pending', $first->status);
        $this->assertSame(1000.0, (float) $custody->fresh()->remaining_amount);
        $this->assertSame(1000.0, $this->balance('1300'));
        $this->post(route('custodies.close', $custody))->assertSessionHasErrors('error');

        $this->post(route('custodies.expenses.approve', [$custody, $first]))->assertSessionHasNoErrors();
        $this->post(route('custodies.expenses.reject', [$custody, $second]))->assertSessionHasErrors('rejection_reason');
        $this->post(route('custodies.expenses.reject', [$custody, $second]), ['rejection_reason' => 'بلا مستند'])->assertSessionHasNoErrors();
        $this->post(route('custodies.expenses.approve', [$custody, $second]))->assertSessionHasErrors('error');

        $this->assertSame(700.0, (float) $custody->fresh()->remaining_amount);
        $this->assertSame(700.0, $this->balance('1300'));
        $this->assertSame(300.0, $this->balance('5200'));
        $this->delete(route('custodies.expenses.destroy', [$custody, $first]))->assertSessionHasErrors('error');

        $cashBefore = $this->balance('1100');
        $this->post(route('custodies.close', $custody))->assertSessionHasNoErrors();
        $this->post(route('custodies.settle', $custody))->assertSessionHasNoErrors();
        // مستخدم واحد لا يُتم التسوية
        $this->post(route('custodies.settle', $custody))->assertSessionHasErrors('error');
        $this->assertSame(Custody::STATUS_CLOSED, $custody->fresh()->status);

        $second = $this->admin->replicate()->fill(['email' => 'second@example.test', 'employee_code' => 'EMP-SECOND']);
        $second->save();
        $second->roles()->sync($this->admin->roles()->pluck('roles.id'));
        $this->actingAs($second->fresh())->post(route('custodies.settle', $custody))->assertSessionHasNoErrors();

        $this->assertSame(Custody::STATUS_SETTLED, $custody->fresh()->status);
        $this->assertSame(0.0, $this->balance('1300'));
        $this->assertSame(700.0, $this->balance('1100') - $cashBefore);
    }
}
