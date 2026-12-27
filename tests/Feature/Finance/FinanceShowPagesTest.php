<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CostCenter;
use App\Models\Finance\Expense;
use App\Models\Finance\JournalEntry;

class FinanceShowPagesTest extends FinanceAuditTestCase
{
    public function test_account_page_opens_with_tenantless_entries(): void
    {
        $account = ChartOfAccount::query()->firstOrFail();
        $entry = JournalEntry::create(['entry_date' => now(), 'description' => 'قديم', 'status' => 'draft', 'created_by' => $this->admin->id]);
        $entry->lines()->create(['account_id' => $account->id, 'debit_amount' => 10, 'credit_amount' => 0]);
        JournalEntry::whereKey($entry->id)->update(['tenant_id' => null]);

        $this->get(route('finance.chart-of-accounts.show', $account))->assertOk()
            ->assertInertia(fn ($page) => $page->has('recentTransactions', 1));
    }

    public function test_expense_and_journal_show_accounting_dimensions(): void
    {
        $this->fundCash();
        $center = CostCenter::create(['tenant_id' => $this->tenant, 'code' => 'CC1', 'name' => 'مركز أ']);
        $expense = Expense::create([
            'category' => 'other', 'description' => 'مصروف', 'amount' => 20, 'currency' => 'EGP', 'payment_method' => 'cash',
            'status' => 'approved', 'expense_date' => now(), 'tenant_id' => $this->tenant, 'cost_center_id' => $center->id,
        ]);
        $this->get(route('finance.expenses.show', $expense))->assertOk()
            ->assertInertia(fn ($page) => $page->where('expense.cost_center_name', 'مركز أ')->where('expense.payment_method_label', 'نقد'));

        event(new \App\Events\Finance\ExpenseApproved($expense));
        $entry = JournalEntry::where('reference_type', 'expense')->firstOrFail();
        $entry->lines()->update(['cost_center_id' => $center->id]);
        $this->get(route('finance.journal-entries.show', $entry))->assertOk()
            ->assertInertia(fn ($page) => $page->where('entry.lines.0.cost_center_name', 'مركز أ'));
    }
}
