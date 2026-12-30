<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\Finance\BankAccount;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CreditNote;
use App\Models\Finance\Expense;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\Payment;
use App\Models\Finance\PettyCash;
use App\Services\Finance\FinanceDocumentService;
use App\Services\Finance\FinanceOverviewService;
use App\Services\Finance\JournalEntryService;
use App\Services\Finance\ReportService;

class ExchangeRateTest extends FinanceAuditTestCase
{
    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->client = Client::create(['name' => 'عميل', 'phone' => '01000000001']);
    }

    private function balance(string $code): float
    {
        return (float) ChartOfAccount::where('account_code', $code)->value('current_balance');
    }

    private function system(string $key): float
    {
        return (float) app(FinanceDocumentService::class)->systemAccount($key, $this->tenant)->fresh()->current_balance;
    }

    private function invoiceData(array $data = []): array
    {
        return $data + ['client_id' => $this->client->id, 'client_name' => 'عميل', 'currency' => 'USD', 'exchange_rate' => 50, 'status' => 'sent',
            'invoice_date' => now()->toDateString(), 'due_date' => now()->toDateString(), 'items' => [['description' => 'x', 'quantity' => 1, 'rate' => 100, 'amount' => 100]]];
    }

    private function invoice(array $data = []): Invoice
    {
        $this->post('/finance/invoices', $this->invoiceData($data))->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    private function pay(Invoice $invoice, float $amount, float $rate, array $data = [])
    {
        return $this->post('/finance/payments', $data + ['invoice_id' => $invoice->id, 'client_id' => $this->client->id, 'client_name' => 'عميل', 'amount' => $amount, 'currency' => 'USD',
            'exchange_rate' => $rate, 'payment_method' => 'cash', 'payment_date' => now()->toDateString(), 'status' => 'completed']);
    }

    public function test_rate_is_required_for_foreign_currency_and_one_for_egp(): void
    {
        foreach ([null, 0, -5] as $bad) {
            $this->post('/finance/invoices', $this->invoiceData(['exchange_rate' => $bad]))->assertSessionHasErrors('exchange_rate');
        }
        $this->assertSame(0, Invoice::count());
        $this->assertSame(1.0, $this->invoice(['currency' => 'EGP', 'exchange_rate' => 50])->rate());
        $this->assertSame(100.0, $this->balance('1200'));
    }

    public function test_payment_at_another_rate_clears_the_receivable_and_books_the_difference(): void
    {
        $invoice = $this->invoice();
        $this->assertSame([5000.0, 5000.0], [$this->balance('1200'), abs($this->balance('4100'))]);

        $this->pay($invoice, 40, 52)->assertSessionHasNoErrors();
        $this->assertSame([3000.0, 2080.0, -80.0], [$this->balance('1200'), $this->balance('1100'), $this->system('fx_difference')]);

        $this->pay($invoice, 60, 48)->assertSessionHasNoErrors();
        $this->assertSame([0.0, 4960.0, 40.0], [$this->balance('1200'), $this->balance('1100'), $this->system('fx_difference')]);
        $this->assertSame('paid', $invoice->fresh()->status);

        // حذف الدفعة يعكس فرق العملة معها
        Payment::latest('id')->first()->delete();
        $this->assertSame([3000.0, -80.0], [$this->balance('1200'), $this->system('fx_difference')]);
    }

    public function test_correcting_the_invoice_rate_reposts_its_payments_and_credit_notes(): void
    {
        $invoice = $this->invoice(['exchange_rate' => 1]);
        $this->pay($invoice, 60, 50)->assertSessionHasNoErrors();
        $this->post('/finance/credit-notes', ['client_id' => $this->client->id, 'invoice_id' => $invoice->id, 'amount' => 40, 'currency' => 'USD', 'exchange_rate' => 9, 'status' => 'issued', 'issue_date' => now()->toDateString()])->assertSessionHasNoErrors();
        $note = CreditNote::sole();
        $this->assertSame(1.0, $note->rate()); // سعر الفاتورة لا المرسل
        $this->post("/finance/credit-notes/{$note->id}/apply")->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->balance('1200'));

        $this->put("/finance/invoices/{$invoice->id}", $this->invoiceData(['status' => 'paid']))->assertSessionHasNoErrors();
        $this->assertSame([0.0, 3000.0, 3000.0, 0.0], [$this->balance('1200'), $this->balance('1100'), abs($this->balance('4100')), $this->system('fx_difference')]);
        $this->assertSame(50.0, $note->fresh()->rate());
        $this->assertCount(1, app(JournalEntryService::class)->liveEntries('payment', Payment::sole()->id));
        $this->assertCount(1, app(JournalEntryService::class)->liveEntries(CreditNote::class, $note->id));

        // العملة لا تتغير من تحت المدفوعات
        $this->put("/finance/invoices/{$invoice->id}", $this->invoiceData(['currency' => 'EUR']))->assertSessionHasErrors('currency');
    }

    public function test_tax_is_converted_and_rounding_keeps_entries_balanced(): void
    {
        $invoice = $this->invoice(['exchange_rate' => 48.3377, 'tax_rate' => 14, 'items' => [['description' => 'x', 'quantity' => 1, 'rate' => 33.33, 'amount' => 33.33]]]);
        $this->assertSame($invoice->toEgp($invoice->total), $this->balance('1200'));
        $this->assertSame($invoice->toEgp($invoice->tax_amount), abs($this->system('vat_output')));

        $this->post('/finance/credit-notes', ['client_id' => $this->client->id, 'invoice_id' => $invoice->id, 'amount' => (float) $invoice->total, 'currency' => 'USD', 'status' => 'issued', 'issue_date' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->post('/finance/credit-notes/'.CreditNote::sole()->id.'/apply')->assertSessionHasNoErrors();
        $this->assertSame([0.0, 0.0, 0.0], [$this->balance('1200'), round($this->balance('4100'), 2), $this->system('vat_output')]);
        foreach (JournalEntry::all() as $entry) {
            $this->assertSame($entry->total_debit, $entry->total_credit);
        }
    }

    public function test_payment_currency_must_match_its_invoice(): void
    {
        $invoice = $this->invoice();
        $this->pay($invoice, 100, 50, ['currency' => 'EGP'])->assertSessionHasErrors('currency');
        $this->assertSame(0, Payment::count());
    }

    public function test_expense_and_petty_cash_post_and_report_in_egp(): void
    {
        ChartOfAccount::where('account_code', '1100')->firstOrFail()->update(['opening_balance' => 10000]);
        $expense = ['category' => 'other', 'description' => 'اشتراك', 'amount' => 20, 'currency' => 'USD', 'exchange_rate' => 50, 'expense_date' => now()->toDateString(), 'status' => 'approved', 'payment_method' => 'cash'];
        $this->post('/finance/expenses', ['exchange_rate' => null] + $expense)->assertSessionHasErrors('exchange_rate');
        $this->post('/finance/expenses', $expense)->assertSessionHasNoErrors();
        $this->assertSame(1000.0, $this->balance('5200'));
        $this->put('/finance/expenses/'.Expense::sole()->id, ['exchange_rate' => 51] + $expense)->assertSessionHasNoErrors();
        $this->assertSame([1020.0, 8980.0], [$this->balance('5200'), $this->balance('1100')]);

        [$from, $to] = [now()->startOfMonth(), now()->endOfMonth()];
        $report = app(ReportService::class)->getExpenseReport(null, $from, $to);
        $this->assertEquals([1020, 1020, 1020], [$report['total_expenses'], $report['by_category'][0]['total'], app(ReportService::class)->expensesByCategory($from, $to)->sum('total')]);

        $petty = ['expense_date' => now()->toDateString(), 'description' => 'نثرية', 'amount' => 10, 'currency' => 'EUR', 'employee_name' => 'موظف', 'payment_method' => 'cash'];
        $this->post('/finance/petty-cash', $petty)->assertSessionHasErrors('exchange_rate');
        $this->post('/finance/petty-cash', $petty + ['exchange_rate' => 55])->assertSessionHasNoErrors();
        PettyCash::sole()->update(['status' => 'reimbursed']);
        app(\App\Services\Finance\AutoEntryService::class)->createEntryFromPettyCash(PettyCash::sole());
        $this->assertSame(1570.0, $this->balance('5200'));
    }

    public function test_receivable_reports_match_the_ledger_in_egp(): void
    {
        $invoice = $this->invoice();
        $this->pay($invoice, 40, 52)->assertSessionHasNoErrors();
        $reports = app(ReportService::class);

        $this->assertSame(3000.0, $this->balance('1200'));
        $this->assertEquals(3000, $reports->getAccountsReceivableAging()['grand_total']);
        $this->assertEquals(3000, app(FinanceOverviewService::class)->receivables()['total']);
        $lines = collect($reports->getClientStatement($this->client->id, now()->startOfMonth(), now()->endOfMonth())['transactions']);
        $this->assertEquals([5000, 2000], [$lines->sum('debit'), $lines->sum('credit')]);
        $this->get('/reports/finance/financial-summary')->assertSuccessful();
    }

    public function test_foreign_bank_shows_its_ledger_balance_as_egp(): void
    {
        $this->post('/finance/bank-accounts', ['account_name' => 'دولار', 'bank_name' => 'بنك', 'account_number' => '9', 'currency' => 'USD', 'status' => 'active', 'opening_date' => now()->toDateString()])->assertSessionHasNoErrors();
        $bank = BankAccount::latest('id')->first();
        $this->pay($this->invoice(), 100, 50, ['payment_method' => 'bank_transfer', 'bank_account_id' => $bank->id])->assertSessionHasNoErrors();
        $this->get("/finance/bank-accounts/{$bank->id}")->assertInertia(fn ($p) => $p->where('bankAccount.balance', fn ($v) => (float) $v === 5000.0)->where('bankAccount.balance_currency', 'EGP')->where('bankAccount.currency', 'USD'));
    }
}
