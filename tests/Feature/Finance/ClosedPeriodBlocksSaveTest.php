<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\Expense;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\Payment;

class ClosedPeriodBlocksSaveTest extends FinanceAuditTestCase
{
    public function test_posting_documents_are_rejected_in_closed_or_missing_period(): void
    {
        $this->period(now()->subMonthNoOverflow(), 'Closed');
        $closed = now()->subMonthNoOverflow()->toDateString();
        $missing = now()->subYears(3)->toDateString();

        foreach ([$closed, $missing] as $date) {
            $this->post(route('finance.expenses.store'), [
                'category' => 'other', 'description' => 'مصروف', 'amount' => 50, 'currency' => 'EGP',
                'payment_method' => 'cash', 'status' => 'approved', 'expense_date' => $date,
            ])->assertSessionHasErrors('expense_date');

            $this->post(route('finance.payments.store'), [
                'client_name' => 'عميل', 'amount' => 100, 'currency' => 'EGP', 'payment_method' => 'cash',
                'payment_date' => $date, 'status' => 'completed',
            ])->assertSessionHasErrors('payment_date');
        }

        $this->assertSame(0, Expense::count() + Payment::count() + JournalEntry::count());
        $this->assertStringContainsString('الفترة المحاسبية', $this->expenseError($closed));
    }

    private function expenseError(string $date): string
    {
        $this->post(route('finance.expenses.store'), [
            'category' => 'other', 'description' => 'مصروف', 'amount' => 50, 'currency' => 'EGP',
            'payment_method' => 'cash', 'status' => 'approved', 'expense_date' => $date,
        ]);

        return session('errors')->first('expense_date');
    }
}
