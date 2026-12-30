<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\BankAccount;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\Payment;
use App\Models\Finance\PettyCash;
use App\Services\Finance\FinanceDocumentService;
use App\Services\Finance\JournalEntryService;
use App\Services\Finance\ReportService;

class ManualEntryAndDeletionTest extends FinanceAuditTestCase
{
    private function id(string $code): int
    {
        return ChartOfAccount::where('account_code', $code)->value('id');
    }

    private function balance(string $code): float
    {
        return (float) ChartOfAccount::where('account_code', $code)->value('current_balance');
    }

    private function payload(array $lines, array $data = []): array
    {
        return $data + ['entry_date' => now()->toDateString(), 'description' => 'قيد',
            'lines' => array_map(fn ($l) => ['account_id' => $this->id($l[0]), 'debit_amount' => $l[1], 'credit_amount' => $l[2]] + ($l[3] ?? []), $lines)];
    }

    public function test_current_year_periods_open_by_themselves_but_only_when_the_year_has_none(): void
    {
        FiscalPeriod::query()->delete();
        $url = route('finance.journal-entries.store');
        $this->post($url, $this->payload([['5200', 10, 0], ['3100', 0, 10]], ['entry_date' => now()->subYears(2)->toDateString()]))->assertSessionHasErrors('entry_date');
        $this->assertSame(0, FiscalPeriod::count());

        $this->post($url, $this->payload([['5200', 10, 0], ['3100', 0, 10]]))->assertSessionHasNoErrors();
        $this->assertSame(12, FiscalPeriod::count());
        $this->assertSame(FiscalPeriod::getCurrentPeriod()->id, JournalEntry::sole()->fiscal_period_id);

        // شهر حذفه المدير لا يعود وحده
        FiscalPeriod::getCurrentPeriod()->journalEntries()->delete();
        FiscalPeriod::getCurrentPeriod()->delete();
        $this->post($url, $this->payload([['5200', 10, 0], ['3100', 0, 10]]))->assertSessionHasErrors('entry_date');
    }

    public function test_lines_are_rounded_before_balancing_and_edit_needs_no_line_text(): void
    {
        $url = route('finance.journal-entries.store');
        $this->post($url, $this->payload([['5200', 33.335, 0], ['5300', 33.335, 0], ['3100', 0, 66.67]]))->assertSessionHasErrors('lines');
        $this->post($url, $this->payload([['5200', 100.01, 0], ['3100', 0, 100]]))->assertSessionHasErrors('lines');
        $this->post($url, $this->payload([['5200', 100, 0], ['3100', 0, 100]]))->assertSessionHasNoErrors();

        $entry = JournalEntry::sole();
        $entry->approve($this->admin->id);
        $this->put(route('finance.journal-entries.update', $entry), $this->payload([['5200', 250.5, 0], ['3100', 0, 250.5]]))->assertSessionHasNoErrors();
        $this->assertSame(['250.50', '250.50', null, 2], [$entry->fresh()->total_debit, $entry->fresh()->total_credit, $entry->fresh()->approved_by, $entry->lines()->count()]);
    }

    public function test_line_vat_goes_to_the_invoices_vat_account_not_withholding(): void
    {
        $documents = app(FinanceDocumentService::class);
        $documents->systemAccount('withholding_asset', $this->tenant); // 1260 «ضريبة خصم وإضافة»
        $this->post(route('finance.journal-entries.store'), $this->payload([['5200', 100, 0, ['tax_rate' => 14]], ['3100', 0, 114]]))->assertSessionHasNoErrors();
        $this->assertSame($documents->systemAccount('vat_input', $this->tenant)->id, JournalEntry::sole()->lines()->where('is_tax_line', true)->value('account_id'));
    }

    public function test_same_draft_posted_twice_moves_balances_once(): void
    {
        $this->post(route('finance.journal-entries.store'), $this->payload([['5200', 100, 0], ['3100', 0, 100]]));
        [$first, $second] = [JournalEntry::sole(), JournalEntry::sole()];
        $service = app(JournalEntryService::class);
        $service->postEntry($first, $this->admin->id);
        try {
            $service->postEntry($second, $this->admin->id);
            $this->fail('posted twice');
        } catch (\Exception $e) {
            $this->assertSame('القيد مرحل بالفعل', $e->getMessage());
        }
        $this->assertSame(100.0, $this->balance('5200'));
    }

    public function test_deleting_a_posted_payment_or_expense_reverses_it_and_restore_reposts(): void
    {
        $payment = Payment::create(['tenant_id' => $this->tenant, 'client_name' => 'ع', 'amount' => 500, 'currency' => 'EGP', 'payment_date' => now(), 'payment_method' => 'cash', 'status' => 'completed']);
        $expense = Expense::create(['tenant_id' => $this->tenant, 'category' => 'other', 'description' => 'م', 'amount' => 200, 'currency' => 'EGP', 'status' => 'approved', 'expense_date' => now(), 'account_id' => $this->id('5200')]);
        $this->assertSame(300.0, $this->balance('1100'));

        $this->delete(route('finance.expenses.destroy', $expense))->assertSessionHasNoErrors();
        $this->delete(route('finance.payments.destroy', $payment))->assertSessionHasNoErrors();
        $this->assertSame([0.0, 0.0, 0.0], [$this->balance('1100'), $this->balance('5200'), $this->balance('4100')]);

        $this->post("/system/trash/payments/{$payment->id}/restore")->assertSessionHasNoErrors();
        $this->assertSame(500.0, $this->balance('1100'));
    }

    public function test_new_bank_gets_a_ledger_account_and_its_opening_reaches_the_reports(): void
    {
        $bank = ['kind' => 'bank', 'account_name' => 'بنك مصر', 'bank_name' => 'بنك مصر', 'account_number' => '1', 'currency' => 'EGP', 'status' => 'active', 'opening_balance' => 1000, 'opening_date' => now()->toDateString()];
        $this->post(route('finance.bank-accounts.store'), $bank)->assertSessionHasNoErrors();
        $row = BankAccount::sole();
        $this->assertSame([1000.0, 1000.0], [(float) $row->balance, (float) $row->account->opening_balance]);
        $flow = fn () => app(ReportService::class)->getCashFlow(null, now()->startOfMonth(), now()->endOfMonth())['closing_balance'];
        $this->assertEquals(1000, $flow());

        $this->put(route('finance.bank-accounts.update', $row), ['opening_balance' => 1500] + $bank)->assertSessionHasNoErrors();
        $this->assertSame(1500.0, (float) $row->fresh()->balance);
        $this->assertEquals(1500, $flow());
    }

    public function test_empty_and_unknown_filters_keep_the_list(): void
    {
        BankAccount::create(['account_name' => 'ح', 'bank_name' => 'ب', 'account_number' => '7', 'currency' => 'EGP', 'status' => 'active']);
        foreach (['journal-entries', 'payments', 'expenses', 'bank-accounts', 'invoices', 'petty-cash'] as $page) {
            foreach (['status=&search=&date_from=&date_to=&client_id=&invoice_id=&currency=&category=&employee=', 'sort=zzz&direction=zzz'] as $query) {
                $this->get("/finance/{$page}?{$query}")->assertOk();
            }
        }
        $this->get('/finance/bank-accounts?status=')->assertInertia(fn ($p) => $p->has('bankAccounts.data', 1));
    }

    public function test_zero_amount_documents_are_refused(): void
    {
        $this->post(route('finance.expenses.store'), ['category' => 'other', 'description' => 'م', 'amount' => 0, 'currency' => 'EGP', 'payment_method' => 'cash', 'status' => 'pending', 'expense_date' => now()->toDateString()])->assertSessionHasErrors('amount');
        $this->post(route('finance.payments.store'), ['client_name' => 'ع', 'amount' => 0, 'currency' => 'EGP', 'payment_method' => 'cash', 'status' => 'pending', 'payment_date' => now()->toDateString()])->assertSessionHasErrors('amount');
    }

    public function test_editing_a_settled_petty_cash_goes_back_with_a_message(): void
    {
        $row = PettyCash::create(['tenant_id' => $this->tenant, 'description' => 'م', 'amount' => 10, 'currency' => 'EGP', 'category' => 'other', 'expense_date' => now(), 'status' => 'pending', 'employee_name' => 'ع', 'created_by' => $this->admin->id]);
        PettyCash::whereKey($row->id)->toBase()->update(['status' => 'rejected']);
        $this->get(route('finance.petty-cash.edit', $row))->assertRedirect(route('finance.petty-cash.show', $row))->assertSessionHasErrors('edit');
    }

    public function test_newest_entry_of_the_day_is_first_in_the_list(): void
    {
        $lines = [['account_id' => $this->id('5200'), 'debit_amount' => 5, 'credit_amount' => 0], ['account_id' => $this->id('3100'), 'debit_amount' => 0, 'credit_amount' => 5]];
        app(JournalEntryService::class)->createEntry(['entry_date' => now()->endOfDay(), 'description' => 'آلي', 'entry_type' => 'Manual', 'created_by' => $this->admin->id], $lines);
        $this->post(route('finance.journal-entries.store'), $this->payload([['5200', 10, 0], ['3100', 0, 10]]))->assertSessionHasNoErrors();
        $this->get('/finance/journal-entries?sort=entry_date&direction=desc')
            ->assertInertia(fn ($p) => $p->where('entries.data.0.id', JournalEntry::max('id'))->has('entries.data', 2));
    }
}
