<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\{BankAccount, ChartOfAccount, JournalEntry, Payment};

class PaymentBankRequiredTest extends FinanceAuditTestCase
{
    public function test_non_cash_payment_requires_linked_bank_account(): void
    {
        $pay = ['client_name' => 'عميل', 'amount' => 100, 'currency' => 'EGP', 'payment_method' => 'bank_transfer',
            'payment_date' => now()->toDateString(), 'status' => 'completed'];

        $this->post(route('finance.payments.store'), $pay)->assertSessionHasErrors('bank_account_id');

        $account = ['tenant_id' => $this->tenant, 'account_number' => '1', 'bank_name' => 'ب', 'currency' => 'EGP', 'status' => 'active'];
        $unlinked = BankAccount::create($account + ['account_name' => 'بلا دليل']);
        $this->post(route('finance.payments.store'), $pay + ['bank_account_id' => $unlinked->id])->assertSessionHasErrors('bank_account_id');
        $this->assertSame(0, Payment::count());

        $chart = ChartOfAccount::where('account_code', '1100')->firstOrFail()->replicate();
        $chart->fill(['account_code' => '1110', 'account_name' => 'بنك'])->save();
        $bank = BankAccount::create($account + ['account_name' => 'البنك', 'account_id' => $chart->id]);
        $this->post(route('finance.payments.store'), $pay + ['bank_account_id' => $bank->id])->assertSessionHasNoErrors();

        $payment = Payment::firstOrFail();
        $entry = JournalEntry::where('reference_type', 'payment')->where('reference_id', $payment->id)->firstOrFail();
        $this->assertSame($chart->id, (int) $entry->lines()->where('debit_amount', '>', 0)->value('account_id'));

        $this->put(route('finance.payments.update', $payment), $pay)->assertSessionHasErrors('bank_account_id');
        $this->post(route('finance.payments.store'), ['payment_method' => 'cash'] + $pay)->assertSessionHasNoErrors();
    }

    public function test_payment_rejects_another_clients_invoice(): void
    {
        [$mine, $other] = [\App\Models\Client::create(['name' => 'أ', 'tenant_id' => $this->tenant]), \App\Models\Client::create(['name' => 'ب', 'tenant_id' => $this->tenant])];
        $invoice = \App\Models\Finance\Invoice::create(['tenant_id' => $this->tenant, 'invoice_number' => 'INV-X-1', 'client_id' => $other->id, 'client_name' => 'ب',
            'items' => [], 'subtotal' => 500, 'total' => 500, 'status' => 'sent', 'invoice_date' => now(), 'due_date' => now(), 'created_by' => $this->admin->id]);

        $this->post(route('finance.payments.store'), ['client_id' => $mine->id, 'client_name' => 'عميل', 'invoice_id' => $invoice->id,
            'amount' => 100, 'currency' => 'EGP', 'payment_method' => 'cash', 'payment_date' => now()->toDateString(), 'status' => 'completed'])
            ->assertSessionHasErrors('invoice_id');
        $this->assertSame(0, Payment::count());
    }
}
