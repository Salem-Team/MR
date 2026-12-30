<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\ClientFile;
use App\Models\ClientFileInvoice;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\Payment;
use Inertia\Testing\AssertableInertia;

/** بلاغات المستخدم: الحساب الجديد، كشف حساب العميل، الضريبة الاختيارية في القيد. */
class AccountAndStatementBugsTest extends FinanceAuditTestCase
{
    private function newAccount(): ChartOfAccount
    {
        for ($i = 0; $i < 20; $i++) {
            ChartOfAccount::create(['tenant_id' => $this->tenant, 'account_code' => (string) (1900 + $i), 'account_name' => "أصل {$i}", 'account_type' => 'assets']);
        }
        $response = $this->post(route('finance.chart-of-accounts.store'), ['account_name' => 'حساب جديد', 'account_type' => 'expenses']);
        $response->assertSessionHasNoErrors();
        $this->newAccountRedirect = $response->headers->get('Location');

        return ChartOfAccount::where('account_name', 'حساب جديد')->sole();
    }

    private string $newAccountRedirect;

    public function test_new_account_is_open_on_the_page_shown_after_saving(): void
    {
        $account = $this->newAccount();

        $this->get($this->newAccountRedirect)->assertInertia(fn (AssertableInertia $p) => $p
            ->where('detail.id', $account->id)->where('accounts', fn ($rows) => collect($rows)->contains('id', $account->id)));
    }

    public function test_new_account_is_selectable_and_usable_without_tax(): void
    {
        $account = $this->newAccount();

        $this->get(route('finance.journal-entries.create'))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('accounts', fn ($rows) => collect($rows)->contains('id', $account->id)));

        $cash = ChartOfAccount::where('account_code', 'like', '1100%')->value('id');
        $this->post(route('finance.journal-entries.store'), [
            'entry_date' => now()->toDateString(), 'description' => 'قيد بلا ضريبة',
            'lines' => [
                ['account_id' => $account->id, 'debit_amount' => 100, 'credit_amount' => 0, 'tax_rate' => '', 'tax_amount' => ''],
                ['account_id' => $cash, 'debit_amount' => 0, 'credit_amount' => 100],
            ],
        ])->assertSessionHasNoErrors();

        $entry = JournalEntry::where('description', 'قيد بلا ضريبة')->sole();
        $this->assertSame(2, $entry->lines()->count());
    }

    public function test_client_statement_opened_from_client_page_lists_all_fees_and_invoices(): void
    {
        $client = Client::create(['name' => 'عميل', 'tenant_id' => $this->tenant]);
        $old = now()->subMonths(3);
        $this->period($old, 'Open');
        Payment::create([
            'tenant_id' => $this->tenant, 'client_id' => $client->id, 'client_name' => $client->name, 'amount' => 300, 'currency' => 'EGP',
            'payment_method' => 'cash', 'status' => 'completed', 'payment_date' => $old, 'description' => 'رسوم معاينة',
        ]);
        $file = ClientFile::create(['tenant_id' => $this->tenant, 'client_id' => $client->id, 'created_by' => $this->admin->id]);
        $invoice = ClientFileInvoice::create([
            'tenant_id' => $this->tenant, 'client_file_id' => $file->id, 'invoice_number' => 'CF-1', 'fees_total' => 500,
            'honorarium_total' => 0, 'invoice_date' => now(), 'status' => 'sent', 'created_by' => $this->admin->id,
        ]);
        $this->post(route('finance.client-files.invoices.payments.store', [$file, $invoice]), [
            'amount' => 200, 'payment_date' => now()->toDateString(), 'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();

        $this->get('/finance/reports/client-statement?client_id='.$client->id)->assertInertia(fn (AssertableInertia $p) => $p
            ->where('data.transactions', fn ($rows) => collect($rows)->pluck('description')->contains('رسوم معاينة')
                && collect($rows)->pluck('reference')->contains('CF-1'))
            ->where('data.total_debit', fn ($v) => (float) $v === 800.0)
            ->where('data.total_credit', fn ($v) => (float) $v === 500.0)
            ->where('data.closing_balance', fn ($v) => (float) $v === 300.0));
    }
}
