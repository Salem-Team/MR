<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\Finance\{CreditNote, Invoice};
use App\Services\Finance\ReportService;
use Inertia\Testing\AssertableInertia;

class CreditNoteAmountDueTest extends FinanceAuditTestCase
{
    public function test_applied_credit_notes_reduce_amount_due(): void
    {
        Client::$skipJourneyStart = true;
        $c = Client::create(['name' => 'عميل', 'phone' => '01000000001']);
        $today = now()->toDateString();
        $this->post('/finance/invoices', ['client_id' => $c->id, 'client_name' => $c->name, 'currency' => 'EGP', 'status' => 'sent', 'invoice_date' => $today, 'due_date' => $today,
            'items' => [['description' => 'x', 'quantity' => 1, 'rate' => 1000, 'amount' => 1000]]]);
        $i = Invoice::latest('id')->firstOrFail();
        $note = function (int $amount, string $status) use ($c, $i, $today) {
            $this->post('/finance/credit-notes', ['client_id' => $c->id, 'invoice_id' => $i->id, 'amount' => $amount, 'currency' => 'EGP', 'status' => $status, 'issue_date' => $today])
                ->assertSessionHasNoErrors();

            return CreditNote::latest('id')->firstOrFail();
        };
        $due = function (float $expected, int $notes) use ($i) {
            $this->get("/finance/invoices/{$i->id}")->assertInertia(fn (AssertableInertia $p) => $p
                ->where('invoice.total', fn ($v) => (float) $v === 1000.0)
                ->where('invoice.amount_due', fn ($v) => (float) $v === $expected)
                ->has('invoice.credit_notes', $notes));
            $this->assertEquals($expected, app(ReportService::class)->getAccountsReceivableAging(now()->addDay())['grand_total']);
        };

        $note(500, 'draft');
        $due(1000, 0);

        $this->post('/finance/credit-notes/'.$note(400, 'issued')->id.'/apply')->assertSessionHasNoErrors();
        $due(600, 1);
        $this->assertSame('sent', $i->fresh()->status);

        $this->post('/finance/credit-notes/'.$note(600, 'issued')->id.'/apply')->assertSessionHasNoErrors();
        $due(0, 2);
        $this->assertSame('paid', $i->fresh()->status);
        $this->travel(3)->days();
        $this->get("/finance/invoices/{$i->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('invoice.is_overdue', false));
    }
}
