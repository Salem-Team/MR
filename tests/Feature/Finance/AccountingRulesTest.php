<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\Finance\BankAccount;
use App\Models\Finance\BankInstrument;
use App\Models\Finance\BankInstrumentMovement;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\Cheque;
use App\Models\Finance\CreditNote;
use App\Models\Finance\Expense;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\JournalEntryLine;
use App\Models\Finance\Liability;
use App\Models\Finance\Payment;
use App\Models\Finance\ProgressClaim;
use App\Models\Finance\Reconciliation;
use App\Models\Finance\SupplierInvoice;
use App\Models\Project;
use App\Models\Supplier;
use App\Services\Finance\ReportService;
use PHPUnit\Framework\Attributes\Test;

/** قواعد محاسبية لا تُكسر: الفترة المغلقة، الضريبة، الأعمار، المقدمات، المستخلصات، الموردين والبنوك. */
class AccountingRulesTest extends FinanceAuditTestCase
{
    private Client $client;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->client = Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل', 'status' => 'active']);
        $this->project = Project::create(['tenant_id' => $this->tenant, 'name' => 'مشروع', 'code' => 'PRJ-R-1', 'start_date' => now(), 'client_id' => $this->client->id]);
    }

    private function account(string $code): int
    {
        return ChartOfAccount::where('account_code', $code)->value('id')
            ?? ChartOfAccount::create(['tenant_id' => $this->tenant, 'account_code' => $code, 'account_name' => $code, 'account_type' => 'assets', 'normal_balance' => 'Debit', 'is_active' => true])->id;
    }

    /** مدين − دائن للقيود المرحّلة. */
    private function balance(string $code): float
    {
        return round((float) JournalEntryLine::query()->where('account_id', ChartOfAccount::where('account_code', $code)->value('id') ?? 0)
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))
            ->get()->sum(fn ($l) => $l->debit_amount - $l->credit_amount), 2) + 0.0;
    }

    private function bank(string $code = '1110'): BankAccount
    {
        return BankAccount::create([
            'tenant_id' => $this->tenant, 'account_name' => "بنك $code", 'bank_name' => 'بنك', 'account_number' => $code, 'opening_date' => now(),
            'currency' => 'EGP', 'status' => 'active', 'account_id' => $this->account($code),
        ]);
    }

    private function invoice(array $extra = []): Invoice
    {
        return Invoice::create($extra + [
            'tenant_id' => $this->tenant, 'client_id' => $this->client->id, 'client_name' => 'عميل', 'currency' => 'EGP', 'status' => 'sent',
            'invoice_date' => now(), 'due_date' => now()->addDays(10), 'subtotal' => 1000, 'tax_rate' => 14, 'tax_amount' => 140, 'total' => 1140,
            'items' => [['description' => 'x', 'quantity' => 1, 'rate' => 1000, 'amount' => 1000]],
        ]);
    }

    #[Test]
    public function a_closed_period_refuses_reversal(): void
    {
        $this->invoice();
        $entry = JournalEntry::latest('id')->firstOrFail();
        $this->period->update(['status' => 'Closed']);

        $this->post("/finance/journal-entries/{$entry->id}/reverse");

        $this->assertSame('posted', $entry->fresh()->status);
        $this->assertSame(1, JournalEntry::count());
    }

    #[Test]
    public function output_vat_is_split_and_a_credit_note_reverses_it_pro_rata(): void
    {
        $invoice = $this->invoice();
        $this->assertSame([-1000.0, -140.0], [$this->balance('4100'), $this->balance('2210')]);

        $this->post('/finance/credit-notes', ['client_id' => $this->client->id, 'invoice_id' => $invoice->id, 'amount' => 570, 'currency' => 'EGP', 'status' => 'issued', 'issue_date' => now()->toDateString()])
            ->assertSessionHasNoErrors();
        $this->post('/finance/credit-notes/'.CreditNote::latest('id')->value('id').'/apply')->assertSessionHasNoErrors();

        $this->assertSame([-500.0, -70.0, 570.0], [$this->balance('4100'), $this->balance('2210'), $this->balance('1200')]);
    }

    #[Test]
    public function aging_includes_receivables_not_yet_due(): void
    {
        $this->invoice();

        $aging = app(ReportService::class)->getAccountsReceivableAging(now());

        $this->assertEquals(1140, $aging['grand_total']);
        $this->assertStringContainsString('not_due', json_encode($aging));
    }

    #[Test]
    public function an_advance_is_accepted_while_the_client_has_open_invoices(): void
    {
        $this->invoice();

        $this->post('/finance/payments', ['is_advance' => true, 'client_id' => $this->client->id, 'client_name' => 'عميل', 'amount' => 300,
            'currency' => 'EGP', 'payment_method' => 'cash', 'payment_date' => now()->toDateString(), 'status' => 'completed'])->assertSessionHasNoErrors();

        $this->assertSame(-300.0, $this->balance('2300'));
    }

    #[Test]
    public function a_liability_cannot_sit_on_a_bank_account_and_needs_an_offset(): void
    {
        $data = ['type' => array_key_first(Liability::TYPES), 'party' => 'جهة', 'description' => 'x', 'amount' => 100,
            'issue_date' => now()->toDateString(), 'due_date' => now()->toDateString()];

        $this->post('/finance/liabilities', $data + ['account_id' => $this->bank()->account_id])->assertSessionHasErrors('account_id');

        $payable = ChartOfAccount::where('account_type', 'liabilities')->whereDoesntHave('children')->value('id');
        $this->post('/finance/liabilities', $data + ['account_id' => $payable])->assertSessionHasErrors('offset_account_id');
        $this->post('/finance/liabilities', $data + ['account_id' => $payable, 'already_booked' => true])->assertSessionHasNoErrors();
    }

    #[Test]
    public function a_supplier_with_history_cannot_be_deleted_and_an_invoice_date_edit_does_not_double_count(): void
    {
        $this->period(now()->subMonthNoOverflow(), 'Open');
        $supplier = Supplier::create(['tenant_id' => $this->tenant, 'name' => 'مورد', 'kind' => 'supplier']);
        $data = ['supplier_id' => $supplier->id, 'invoice_number' => 'S-1', 'invoice_date' => now()->toDateString(), 'due_date' => now()->toDateString(),
            'subtotal' => 500, 'account_id' => ChartOfAccount::where('account_type', 'expenses')->whereDoesntHave('children')->value('id')];
        $this->post('/finance/supplier-invoices', $data)->assertSessionHasNoErrors();
        $invoice = SupplierInvoice::latest('id')->firstOrFail();

        $old = now()->subMonthNoOverflow()->toDateString();
        $this->put("/finance/supplier-invoices/{$invoice->id}", ['invoice_date' => $old] + $data)->assertSessionHasNoErrors();

        // صافي الشهر الحالي صفر: العكس بتاريخ القيد المعكوس عليه لا بتاريخ جديد
        $thisMonth = JournalEntryLine::whereHas('journalEntry', fn ($q) => $q->where('status', 'posted')->whereDate('entry_date', '>', now()->subMonthNoOverflow()->endOfMonth()))
            ->where('account_id', $data['account_id'])->get()->sum(fn ($l) => $l->debit_amount - $l->credit_amount);
        $this->assertEquals(0, $thisMonth);

        $this->delete("/inventory/suppliers/{$supplier->id}");
        $this->assertNotNull(Supplier::find($supplier->id));
    }

    #[Test]
    public function claim_quantities_carry_forward_and_never_exceed_the_contract(): void
    {
        $contractor = Supplier::create(['tenant_id' => $this->tenant, 'name' => 'مقاول', 'kind' => 'subcontractor']);
        $claim = fn (float $quantity) => $this->post(route('finance.client-claims.store'), [
            'project_id' => $this->project->id, 'supplier_id' => $contractor->id, 'claim_date' => now()->toDateString(), 'due_date' => now()->toDateString(),
            'items' => [['description' => 'بياض', 'unit' => 'م2', 'contract_quantity' => 100, 'previous_quantity' => 0, 'quantity' => $quantity, 'unit_price' => 10, 'amount' => 0]],
            'retention_percent' => 0, 'tax_percent' => 0, 'withholding_percent' => 0, 'advance_deduction' => 0, 'other_deductions' => 0,
        ]);

        $approve = function () {
            $claim = ProgressClaim::latest('id')->firstOrFail();
            $this->post(route('finance.progress-claims.submit', $claim))->assertSessionHasNoErrors();
            $this->post(route('finance.progress-claims.approve', $claim))->assertSessionHasNoErrors();
        };
        $claim(60)->assertSessionHasNoErrors();
        $approve();
        $claim(50)->assertSessionHasErrors('error');
        $claim(40)->assertSessionHasNoErrors();

        $this->assertEquals(60, ProgressClaim::latest('id')->first()->items[0]['previous_quantity']);
    }

    #[Test]
    public function reconciliation_reads_the_ledger_and_refuses_an_unexplained_difference(): void
    {
        $bank = $this->bank();
        $this->post('/finance/payments', ['is_advance' => true, 'client_id' => $this->client->id, 'client_name' => 'عميل', 'amount' => 300, 'currency' => 'EGP',
            'payment_method' => 'bank_transfer', 'bank_account_id' => $bank->id, 'payment_date' => now()->toDateString(), 'status' => 'completed'])->assertSessionHasNoErrors();

        $this->post('/finance/reconciliations', ['reconciliation_type' => 'Bank', 'entity_id' => $bank->id, 'reconciliation_date' => now()->toDateString(),
            'system_balance' => 999, 'actual_balance' => 999])->assertSessionHasNoErrors();
        $r = Reconciliation::latest('id')->firstOrFail();
        $this->assertEquals(300, $r->system_balance);

        $this->post("/finance/reconciliations/{$r->id}/reconcile")->assertSessionHasErrors('error');
        $this->assertNotSame('Reconciled', $r->fresh()->status);
    }

    #[Test]
    public function an_incoming_cheque_without_an_invoice_is_an_advance_not_revenue(): void
    {
        $bank = $this->bank();
        $this->post('/finance/cheques', ['direction' => 'incoming', 'number' => '1', 'bank_name' => 'بنك', 'bank_account_id' => $bank->id, 'amount' => 250,
            'client_id' => $this->client->id, 'issue_date' => now()->toDateString(), 'due_date' => now()->toDateString()])->assertSessionHasNoErrors();
        $cheque = Cheque::latest('id')->firstOrFail();
        $this->post("/finance/cheques/{$cheque->id}/move", ['status' => 'collected', 'date' => now()->toDateString(), 'bank_account_id' => $bank->id])->assertSessionHasNoErrors();

        $this->assertTrue((bool) Payment::latest('id')->firstOrFail()->is_advance);
        $this->assertSame(0.0, $this->balance('4100'));
    }

    #[Test]
    public function a_closed_bank_document_takes_no_movements(): void
    {
        $bank = $this->bank();
        $doc = BankInstrument::create(['tenant_id' => $this->tenant, 'kind' => 'facility', 'type' => array_key_first(BankInstrument::KINDS['facility']['types']),
            'number' => 'F-1', 'bank_name' => 'بنك', 'bank_account_id' => $bank->id, 'amount' => 1000, 'currency' => 'EGP', 'exchange_rate' => 1,
            'start_date' => now(), 'end_date' => now()->addYear(), 'status' => BankInstrument::FINAL[0]]);
        $movement = BankInstrumentMovement::create(['tenant_id' => $this->tenant, 'bank_instrument_id' => $doc->id, 'type' => 'drawdown', 'amount' => 100, 'exchange_rate' => 1,
            'due_date' => now()]);

        $this->post("/finance/bank-instrument-movements/{$movement->id}/post", ['date' => now()->toDateString()]);

        $this->assertNull($movement->fresh()->posted_on);
    }

    #[Test]
    public function a_negative_cash_box_does_not_block_paying_from_a_funded_bank(): void
    {
        $bank = $this->bank();
        $this->post('/finance/payments', ['is_advance' => true, 'client_id' => $this->client->id, 'client_name' => 'عميل', 'amount' => 500, 'currency' => 'EGP',
            'payment_method' => 'bank_transfer', 'bank_account_id' => $bank->id, 'payment_date' => now()->toDateString(), 'status' => 'completed'])->assertSessionHasNoErrors();
        $cash = JournalEntry::create(['tenant_id' => $this->tenant, 'entry_number' => 'NEG-1', 'entry_date' => now(), 'description' => 'عجز', 'status' => 'posted',
            'fiscal_period_id' => $this->period->id, 'total_debit' => 900, 'total_credit' => 900]);
        $cash->lines()->create(['account_id' => $this->account('1100'), 'debit_amount' => 0, 'credit_amount' => 900, 'line_order' => 1]);
        $cash->lines()->create(['account_id' => $this->account('3100'), 'debit_amount' => 900, 'credit_amount' => 0, 'line_order' => 2]);

        $this->post('/finance/expenses', ['category' => 'عام', 'description' => 'x', 'amount' => 200, 'currency' => 'EGP', 'expense_date' => now()->toDateString(),
            'status' => 'paid', 'payment_method' => 'bank_transfer', 'bank_account_id' => $bank->id])->assertSessionHasNoErrors();

        $this->assertSame(1, Expense::count());
        $this->assertSame(300.0, $this->balance('1110'));
    }
}
