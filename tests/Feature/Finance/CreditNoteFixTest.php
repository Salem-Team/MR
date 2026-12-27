<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\Finance\{CreditNote, Invoice, JournalEntry, Payment};

class CreditNoteFixTest extends FinanceAuditTestCase
{
    public function test_credit_note_apply_validation_and_invoice_guards(): void
    {
        Client::$skipJourneyStart = true;
        $c = Client::create(['name' => 'عميل', 'phone' => '01000000001']);
        $other = Client::create(['name' => 'تاني', 'phone' => '01000000002']);
        $today = now()->toDateString();
        $this->post('/finance/invoices', ['client_id' => $c->id, 'client_name' => $c->name, 'currency' => 'EGP', 'status' => 'sent', 'invoice_date' => $today,
            'items' => [['description' => 'x', 'quantity' => 1, 'rate' => 1000, 'amount' => 1000]]]);
        $i = Invoice::latest('id')->firstOrFail();
        $cn = ['client_id' => $c->id, 'invoice_id' => $i->id, 'amount' => 100, 'currency' => 'EGP', 'status' => 'issued', 'issue_date' => $today];

        $this->post('/finance/credit-notes', array_merge($cn, ['client_id' => $other->id]))->assertSessionHasErrors('invoice_id');
        $this->post('/finance/credit-notes', array_merge($cn, ['amount' => 1001]))->assertSessionHasErrors('amount');
        $this->post('/finance/credit-notes', array_merge($cn, ['currency' => 'USD']))->assertSessionHasErrors('currency');
        $this->assertSame(0, CreditNote::count());

        $this->post('/finance/credit-notes', $cn)->assertSessionHasNoErrors();
        $this->post('/finance/credit-notes', array_merge($cn, ['amount' => 950]))->assertSessionHasNoErrors();
        [$a, $b] = CreditNote::orderBy('id')->get()->all();

        $this->post("/finance/credit-notes/{$a->id}/apply")->assertSessionHasNoErrors();
        $this->assertSame('applied', $a->fresh()->status);
        $this->assertSame('posted', JournalEntry::where('reference_type', CreditNote::class)->where('reference_id', $a->id)->value('status'));
        $this->post("/finance/credit-notes/{$a->id}/apply")->assertSessionHasErrors('apply');
        $this->post("/finance/credit-notes/{$b->id}/apply")->assertSessionHasErrors('amount'); // 950 > 900
        $this->assertSame('pending', $b->fresh()->status);

        $this->delete("/finance/invoices/{$i->id}")->assertSessionHasErrors('error');
        $this->assertNotNull($i->fresh());

        $pay = ['client_id' => $c->id, 'client_name' => $c->name, 'invoice_id' => $i->id, 'currency' => 'EGP', 'status' => 'completed', 'payment_method' => 'cash', 'payment_date' => $today];
        $this->post('/finance/payments', $pay + ['amount' => 1000])->assertSessionHasErrors('amount');
        $this->post('/finance/payments', $pay + ['amount' => 900])->assertSessionHasNoErrors();
        $this->assertSame('paid', $i->fresh()->status);
    }
}
