<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\Contract;
use App\Models\Finance\BankAccount;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntryLine;
use App\Models\Finance\Payment;
use App\Services\ClientWorkflowService;
use App\Services\Finance\ReportService;

/** أخطاء الفلوس: جدول دفعات العقد، حالة الفاتورة، رصيد البنك، الحذف، رسوم الرحلة. */
class MoneyRegressionTest extends FinanceAuditTestCase
{
    private function client(): Client
    {
        return Client::create(['name' => 'عميل', 'tenant_id' => $this->tenant]);
    }

    private function contract(Client $client): Contract
    {
        return Contract::create([
            'tenant_id' => $this->tenant, 'contract_number' => 'C-'.uniqid(), 'subject' => 'عقد', 'type' => 'service',
            'party_type' => 'client', 'client_id' => $client->id, 'value' => 1000, 'status' => 'active', 'created_by' => $this->admin->id,
        ]);
    }

    private function invoice(Client $client, float $total = 1000, string $status = 'sent'): Invoice
    {
        return Invoice::create([
            'tenant_id' => $this->tenant, 'client_id' => $client->id, 'client_name' => $client->name, 'status' => $status,
            'items' => [['description' => 'خدمة', 'quantity' => 1, 'rate' => $total]], 'currency' => 'EGP',
        ]);
    }

    private function form(array $data = []): array
    {
        return array_merge([
            'client_name' => 'عميل', 'amount' => 300, 'currency' => 'EGP', 'payment_method' => 'cash',
            'status' => 'completed', 'payment_date' => now()->toDateString(),
        ], $data);
    }

    private function balance(string $code): float
    {
        $lines = JournalEntryLine::whereHas('account', fn ($q) => $q->where('account_code', 'like', $code.'%'))
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))->get();

        return round((float) ($lines->sum('debit_amount') - $lines->sum('credit_amount')), 2);
    }

    private function scheduleRows(array $ids = [null, null]): array
    {
        return ['rows' => [
            ['id' => $ids[0], 'title' => 'مقدم', 'amount' => 400, 'milestone' => 'توقيع', 'status' => 'paid'],
            ['id' => $ids[1], 'title' => 'باقي', 'amount' => 600, 'milestone' => 'تسليم', 'status' => 'pending'],
        ]];
    }

    public function test_paid_schedule_row_reaches_the_ledger_once(): void
    {
        $contract = $this->contract($this->client());
        $this->put(route('work.contracts.payment-schedule.replace', $contract), $this->scheduleRows())->assertSessionHasNoErrors();

        $ids = $contract->paymentSchedules()->orderBy('sort_order')->pluck('id')->all();
        $this->put(route('work.contracts.payment-schedule.replace', $contract), $this->scheduleRows($ids))->assertSessionHasNoErrors();

        $invoice = Invoice::where('contract_id', $contract->id)->sole();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame(1, Payment::where('invoice_id', $invoice->id)->count());
        $this->assertSame(-400.0, $this->balance('4100'));
        $this->assertSame(0.0, $this->balance('1200'));
    }

    public function test_row_stays_unpaid_when_the_ledger_cannot_post(): void
    {
        $contract = $this->contract($this->client());
        ChartOfAccount::withoutGlobalScopes()->where('account_code', 'like', '4100%')->delete();

        $this->put(route('work.contracts.payment-schedule.replace', $contract), $this->scheduleRows())->assertSessionHasErrors();
        $this->assertSame(0, $contract->paymentSchedules()->count());
        $this->assertSame(0, Invoice::count());
    }

    public function test_only_completed_payments_pay_an_invoice(): void
    {
        $invoice = $this->invoice($this->client());
        $payment = Payment::create($this->form(['invoice_id' => $invoice->id, 'client_id' => $invoice->client_id, 'amount' => 1000, 'status' => 'pending']));
        $this->assertSame('sent', $invoice->fresh()->status);

        $payment->update(['status' => 'completed']);
        $this->assertSame('paid', $invoice->fresh()->status);

        $payment->update(['status' => 'cancelled']);
        $this->assertSame('sent', $invoice->fresh()->status);
    }

    public function test_bank_balance_follows_edit_cancel_and_recomplete(): void
    {
        $bank = BankAccount::create(['tenant_id' => $this->tenant, 'account_name' => 'بنك', 'bank_name' => 'بنك', 'account_number' => '1', 'balance' => 0, 'currency' => 'EGP', 'status' => 'active']);
        $payment = Payment::create($this->form(['bank_account_id' => $bank->id]));
        $balance = fn () => (float) $bank->fresh()->balance;
        $this->assertSame(300.0, $balance());

        $payment->update(['amount' => 500]);
        $this->assertSame(500.0, $balance());
        $payment->update(['status' => 'cancelled']);
        $this->assertSame(0.0, $balance());
        $payment->update(['status' => 'completed']);
        $this->assertSame(500.0, $balance());
    }

    public function test_manual_payment_needs_the_invoice_and_cannot_exceed_it(): void
    {
        $client = $this->client();
        $invoice = $this->invoice($client);
        $this->post(route('finance.payments.store'), $this->form(['client_id' => $client->id]))->assertSessionHasErrors('invoice_id');
        $this->post(route('finance.payments.store'), $this->form(['invoice_id' => $invoice->id, 'amount' => 1001]))->assertSessionHasErrors('amount');
        $this->assertSame(0, Payment::count());

        $this->post(route('finance.payments.store'), $this->form(['invoice_id' => $invoice->id, 'amount' => 600]))->assertSessionHasNoErrors();
        $this->put(route('finance.payments.update', Payment::sole()), $this->form(['invoice_id' => $invoice->id, 'amount' => 1200]))->assertSessionHasErrors('amount');
    }

    public function test_statement_balances_direct_fees_and_ignores_drafts(): void
    {
        $client = $this->client();
        $this->invoice($client, 5000, 'draft');
        Payment::create($this->form(['client_id' => $client->id, 'description' => 'رسوم معاينة']));

        $statement = app(ReportService::class)->getClientStatement($client->id);
        $this->assertSame(300.0, $statement['total_debit']);
        $this->assertSame(0.0, $statement['closing_balance']);
    }

    public function test_contract_and_client_with_money_cannot_be_deleted(): void
    {
        $client = $this->client();
        $contract = $this->contract($client);
        $this->invoice($client)->update(['contract_id' => $contract->id]);

        $this->delete(route('work.contracts.destroy', $contract))->assertSessionHasErrors('error');
        $this->delete(route('clients.destroy', $client))->assertSessionHasErrors('error');
        $this->assertNotSoftDeleted($contract);
        $this->assertNotSoftDeleted($client);
    }

    public function test_cancelled_visit_fee_can_be_collected_again(): void
    {
        $client = $this->client();
        $row = ClientAssignment::create(['tenant_id' => $this->tenant, 'client_id' => $client->id, 'stage' => 'visit', 'assigned_at' => now(), 'meta' => ['fee_amount' => 300]]);
        $workflow = app(ClientWorkflowService::class);
        $workflow->confirmVisitFee($row, 300, $this->admin);
        $payment = Payment::sole();

        $this->put(route('finance.payments.update', $payment), $this->form(['client_id' => $client->id, 'amount' => 200]))->assertSessionHasErrors('amount');
        $this->put(route('finance.payments.update', $payment), $this->form(['client_id' => $client->id, 'status' => 'cancelled']))->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('fee_confirmed_at', $row->fresh()->meta);
        $this->assertSame(0.0, $this->balance('4100'));

        $workflow->confirmVisitFee($row->fresh(), 250, $this->admin);
        $this->assertSame(-250.0, $this->balance('4100'));
        $this->put(route('finance.payments.update', $payment), $this->form(['client_id' => $client->id]))->assertSessionHasErrors('status');
    }

    public function test_cancelled_3d_fee_is_collected_from_the_queue_after_the_stage_passed(): void
    {
        $client = $this->client();
        $row = ClientAssignment::create(['tenant_id' => $this->tenant, 'client_id' => $client->id, 'stage' => 'price3d', 'assigned_at' => now(), 'completed_at' => now(), 'meta' => ['price_amount' => 700, 'paid_at' => now()->toIso8601String()]]);
        $payment = Payment::create($this->form(['client_id' => $client->id, 'amount' => 700, 'idempotency_key' => 'price-3d-'.$row->id]));
        $row->update(['meta' => [...$row->meta, 'payment_id' => $payment->id]]);

        $payment->update(['status' => 'cancelled']);
        $this->assertArrayNotHasKey('paid_at', $row->fresh()->meta);

        $this->post("/finance/visit-fees/{$row->id}/confirm", ['amount' => 700])->assertSessionHasNoErrors();
        $this->assertArrayHasKey('paid_at', $row->fresh()->meta);
        $this->assertSame(-700.0, $this->balance('4100'));
    }
}
