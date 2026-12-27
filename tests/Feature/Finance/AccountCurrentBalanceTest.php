<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\Expense;
use App\Models\Finance\JournalEntry;
use App\Services\Finance\JournalEntryService;

class AccountCurrentBalanceTest extends FinanceAuditTestCase
{
    public function test_posting_and_reversal_keep_current_balance_and_recompute_is_idempotent(): void
    {
        $this->fundCash();
        $expense = Expense::create([
            'category' => 'other', 'description' => 'مصروف', 'amount' => 80, 'currency' => 'EGP', 'payment_method' => 'cash',
            'status' => 'approved', 'expense_date' => now(), 'tenant_id' => $this->tenant,
        ]);
        event(new \App\Events\Finance\ExpenseApproved($expense));
        $entry = JournalEntry::where('reference_type', 'expense')->firstOrFail();
        $debit = $entry->lines->firstWhere('debit_amount', '>', 0);
        $balance = fn () => (float) ChartOfAccount::findOrFail($debit->account_id)->current_balance;
        $opening = (float) ChartOfAccount::findOrFail($debit->account_id)->opening_balance;
        $this->assertEquals($opening + 80, $balance());

        ChartOfAccount::whereKey($debit->account_id)->update(['current_balance' => 0]);
        $migration = require database_path('migrations/2026_12_23_110000_recompute_chart_account_current_balance.php');
        $migration->up();
        $migration->up();
        $this->assertEquals($opening + 80, $balance());

        app(JournalEntryService::class)->reversePosted($entry, $this->admin->id);
        $this->assertEquals($opening, $balance());
    }
}
