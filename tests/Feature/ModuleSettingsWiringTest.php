<?php

namespace Tests\Feature;

use App\Http\Requests\StoreClientRequest;
use App\Models\Client;
use App\Models\Finance\Invoice;
use App\Models\InventoryItem;
use App\Models\Leave;
use App\Models\ModuleSetting;
use App\Models\Project;
use App\Models\Warehouse;
use App\Services\Finance\InvoiceService;
use App\Services\Inventory\WarehouseService;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ModuleSettingsWiringTest extends TestCase
{
    #[Test]
    public function project_prefix_change_restarts_sequence_and_defaults_unchanged(): void
    {
        $year = (int) date('Y');
        $this->assertSame("PRJ-{$year}-0001", Project::allocateNextCode($year, null));

        ModuleSetting::set('projects.project_prefix', 'FILE-');
        $this->assertSame("FILE-{$year}-0001", Project::allocateNextCode($year, null));
    }

    #[Test]
    public function accounting_defaults_apply_to_new_invoices(): void
    {
        $year = date('Y');
        $service = app(InvoiceService::class);
        $this->assertSame("INV-{$year}-0001", $service->generateInvoiceNumber());
        $this->assertSame($service->generateInvoiceNumber(), Invoice::generateInvoiceNumber());

        ModuleSetting::set('accounting.default_currency', 'USD');
        ModuleSetting::set('accounting.default_tax_rate', 14);
        ModuleSetting::set('accounting.invoice_prefix', 'BILL-');

        $invoice = $service->createInvoice(['client_name' => 'x', 'items' => []]);
        $this->assertSame('USD', $invoice->currency);
        $this->assertEquals(14, $invoice->tax_rate);
        $this->assertSame("BILL-{$year}-0001", $invoice->invoice_number);
    }

    #[Test]
    public function negative_stock_is_blocked_unless_allowed(): void
    {
        $warehouse = Warehouse::create(['name' => 'مخزن', 'code' => 'WX', 'is_active' => true]);
        $item = InventoryItem::create(['name' => 'صنف', 'category' => 'فئة', 'quantity' => 2, 'warehouse_id' => $warehouse->id]);
        $service = app(WarehouseService::class);

        try {
            $service->removeStock($item, 5, $warehouse->id);
            $this->fail('Expected insufficient stock exception');
        } catch (\InvalidArgumentException) {
            $this->assertSame(2, $item->fresh()->quantity);
        }

        ModuleSetting::set('inventory.allow_negative_stock', true);
        $service->removeStock($item->fresh(), 5, $warehouse->id);
        $this->assertSame(-3, $item->fresh()->quantity);
    }

    #[Test]
    public function unique_phone_rule_follows_setting(): void
    {
        Client::create(['name' => 'ع', 'email' => 'a@example.com', 'phone' => '0100000000', 'status' => 'active']);
        $rules = fn () => ['phone' => (new StoreClientRequest)->rules()['phone']];

        $this->assertFalse(Validator::make(['phone' => '0100000000'], $rules())->fails());

        ModuleSetting::set('crm.unique_phone', true);
        $v = Validator::make(['phone' => '0100000000'], $rules());
        $this->assertTrue($v->fails());
        $this->assertFalse(Validator::make(['phone' => '0111111111'], $rules())->fails());
    }

    #[Test]
    public function weekend_days_setting_changes_leave_working_days(): void
    {
        // 2026-12-06 is a Sunday: Sun..Sat = 7 days
        $leave = (new Leave)->forceFill(['start_date' => '2026-12-06', 'end_date' => '2026-12-12']);
        $this->assertSame(5, $leave->calculateWorkingDays());

        ModuleSetting::set('hr.weekend_days', ['fri']);
        $this->assertSame(6, $leave->calculateWorkingDays());
    }
}
