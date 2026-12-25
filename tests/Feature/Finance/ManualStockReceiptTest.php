<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\JournalEntry;
use App\Models\InventoryItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Warehouse;

class ManualStockReceiptTest extends FinanceAuditTestCase
{
    public function test_receipt_from_supplier_posts_inventory_against_payable_and_reverses(): void
    {
        $warehouse = Warehouse::create(['tenant_id' => $this->tenant, 'name' => 'رئيسي', 'code' => 'W1', 'status' => 'active']);
        $item = InventoryItem::create(['tenant_id' => $this->tenant, 'name' => 'أسمنت', 'category' => 'مواد', 'quantity' => 0, 'warehouse_id' => $warehouse->id]);
        $supplier = Supplier::create(['tenant_id' => $this->tenant, 'name' => 'مورد']);

        $this->post('/inventory/warehouses/movements', [
            'type' => 'in', 'item_id' => $item->id, 'quantity' => 4, 'supplier_id' => $supplier->id, 'unit_price' => 25,
        ])->assertSessionHasNoErrors();

        $entry = JournalEntry::where('reference_type', 'stock_receipt')->firstOrFail();
        $this->assertSame('posted', $entry->status);
        $debit = $entry->lines->firstWhere('debit_amount', '>', 0);
        $credit = $entry->lines->firstWhere('credit_amount', '>', 0);
        $this->assertStringStartsWith('1400', $debit->account->account_code);
        $this->assertStringStartsWith('2100', $credit->account->account_code);
        $this->assertEquals(100, (float) $credit->credit_amount);
        $this->assertSame($supplier->id, (int) $credit->supplier_id);

        $this->post(route('warehouses.movements.reverse', StockMovement::where('type', 'in')->firstOrFail()));
        $this->assertSame(1, JournalEntry::where('reference_type', 'journal_entry_reversal')->count());

        // فترة مغلقة: لا حركة ولا رصيد
        $this->period->update(['status' => 'Closed']);
        $this->actingAs($this->accountant());
        $count = StockMovement::count();
        $this->post('/inventory/warehouses/movements', [
            'type' => 'in', 'item_id' => $item->id, 'quantity' => 1, 'supplier_id' => $supplier->id, 'unit_price' => 25,
        ])->assertSessionHasErrors();
        $this->assertSame($count, StockMovement::count());
        $this->assertSame(0, (int) $item->fresh()->quantity);
    }
}
