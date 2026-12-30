<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientMaterial;
use App\Models\Contract;
use App\Models\Finance\CreditNote;
use App\Models\Finance\Invoice;
use App\Models\Finance\ProgressClaim;
use App\Models\InventoryItem;
use App\Models\LeadStatus;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\Warehouse;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Finance\FinanceAuditTestCase;

/** ضوابط كشفها اختبار الشاشات: إشعار دائن، حذف، خسارة العميل، تفعيل العقد، استلام التوريد، مستخلص المقاول. */
class FinishingCompanyGuardsTest extends FinanceAuditTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
    }

    private function client(): Client
    {
        return Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل', 'phone' => '01'.random_int(100000000, 999999999)]);
    }

    private function invoice(Client $c): Invoice
    {
        $today = now()->toDateString();
        $this->post('/finance/invoices', ['client_id' => $c->id, 'client_name' => $c->name, 'currency' => 'EGP', 'status' => 'sent', 'invoice_date' => $today, 'due_date' => $today,
            'items' => [['description' => 'x', 'quantity' => 1, 'rate' => 1000, 'amount' => 1000]]])->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    private function refused(callable $action, string $key = 'error'): void
    {
        try {
            $action();
            $this->fail('expected refusal');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }

    #[Test]
    public function credit_note_cannot_exceed_uncollected_balance(): void
    {
        $c = $this->client();
        $i = $this->invoice($c);
        $this->post('/finance/payments', ['invoice_id' => $i->id, 'client_id' => $c->id, 'client_name' => $c->name, 'amount' => 400, 'currency' => 'EGP',
            'payment_method' => 'cash', 'payment_date' => now()->toDateString(), 'status' => 'completed'])->assertSessionHasNoErrors();
        $note = fn (int $amount) => $this->post('/finance/credit-notes', ['client_id' => $c->id, 'invoice_id' => $i->id, 'amount' => $amount,
            'currency' => 'EGP', 'status' => 'issued', 'issue_date' => now()->toDateString()]);

        $note(700)->assertSessionHasErrors('amount');
        $this->assertSame(0, CreditNote::count());
        $note(600)->assertSessionHasNoErrors();
    }

    #[Test]
    public function project_and_item_with_history_cannot_be_deleted(): void
    {
        $c = $this->client();
        $p = Project::create(['tenant_id' => $this->tenant, 'name' => 'مشروع', 'code' => 'P'.uniqid(), 'start_date' => now(), 'end_date' => now()->addMonth(), 'client_id' => $c->id]);
        Contract::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'project_id' => $p->id, 'title' => 'عقد', 'subject' => 'عقد', 'status' => 'draft']);
        $this->refused(fn () => $p->delete());
        $this->assertNotSoftDeleted($p);

        $w = Warehouse::create(['tenant_id' => $this->tenant, 'name' => 'رئيسي', 'code' => 'W'.uniqid(), 'is_active' => true]);
        $item = InventoryItem::create(['warehouse_id' => $w->id, 'name' => 'جبس', 'unit' => 'م2', 'quantity' => 5]);
        $this->refused(fn () => $item->delete());
    }

    #[Test]
    public function client_with_unpaid_invoice_cannot_be_marked_lost(): void
    {
        $c = $this->client();
        $this->invoice($c);
        $lost = LeadStatus::withoutGlobalScopes()->where('key', 'lost')->value('id')
            ?? LeadStatus::create(['tenant_id' => $this->tenant, 'key' => 'lost', 'name' => 'خسارة'])->id;

        $this->refused(fn () => $c->fresh()->update(['lead_status_id' => $lost]), 'lead_status_id');
    }

    #[Test]
    public function contract_needs_a_value_to_be_activated_except_cost_plus(): void
    {
        $c = $this->client();
        $contract = fn (string $type) => Contract::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'title' => 'عقد', 'subject' => 'عقد', 'status' => 'draft', 'execution_type' => $type]);

        $boq = $contract('boq');
        $r = $this->post(route("work.contracts.activate", $boq));
        $r->assertSessionHasErrors("value");
        $this->assertSame('draft', $boq->fresh()->status);

        $plus = $contract('cost_plus');
        $r = $this->post(route("work.contracts.activate", $plus));
        $this->assertNull($r->exception);
        $this->assertSame('active', $plus->fresh()->status);
    }

    #[Test]
    public function supply_order_needs_supplier_and_unit_cost_to_be_received(): void
    {
        Warehouse::create(['tenant_id' => $this->tenant, 'name' => 'رئيسي', 'code' => 'W'.uniqid(), 'is_active' => true]);
        $c = $this->client();
        $o = SupplyOrder::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'number' => 'SO-1', 'status' => 'ordered', 'requested_at' => now()]);
        $m = ClientMaterial::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'name' => 'جبس', 'quantity' => 10, 'unit' => 'م2', 'availability' => 'unavailable', 'available_qty' => 0, 'supply_order_id' => $o->id]);
        $url = "/finance/supply-orders/{$o->id}/receive";

        $this->patch($url)->assertSessionHasErrors('supplier_id');
        $supplier = Supplier::create(['tenant_id' => $this->tenant, 'name' => 'مورد', 'status' => 'active']);
        $this->patch($url, ['supplier_id' => $supplier->id])->assertSessionHasErrors('unit_costs');
        $this->assertSame('ordered', $o->fresh()->status);
        $this->assertSame(0, InventoryItem::sum('quantity') + 0);

        $this->patch($url, ['supplier_id' => $supplier->id, 'unit_costs' => [$m->id => 25]])->assertSessionHasNoErrors();
        $this->assertSame('received', $o->fresh()->status);
        $this->assertEquals(25, InventoryItem::where('name', 'جبس')->value('purchase_price'));
        $this->assertDatabaseHas('journal_entries', ['reference_type' => SupplyOrder::class, 'reference_id' => $o->id]);
    }

    #[Test]
    public function subcontractor_claim_with_negative_net_is_refused(): void
    {
        $p = Project::create(['tenant_id' => $this->tenant, 'name' => 'مشروع', 'code' => 'P'.uniqid(), 'start_date' => now(), 'end_date' => now()->addMonth(), 'client_id' => $this->client()->id]);
        $s = Supplier::create(['tenant_id' => $this->tenant, 'name' => 'مقاول', 'status' => 'active']);

        $this->refused(fn () => ProgressClaim::create(['tenant_id' => $this->tenant, 'direction' => 'subcontractor', 'project_id' => $p->id, 'supplier_id' => $s->id,
            'claim_date' => now(), 'status' => 'draft', 'items' => [['description' => 'x', 'quantity' => 1, 'unit_price' => 100]], 'other_deductions' => 500]));
        $this->assertSame(0, ProgressClaim::count());
    }
}
