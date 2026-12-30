<?php

namespace Tests\Feature;

use App\Contracts\StockAvailability;
use App\Models\Client;
use App\Models\ClientMaterial;
use App\Models\InventoryItem;
use App\Models\StockMovement;
use App\Models\SupplyOrder;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Services\Inventory\ReservationService;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SupplyOrderStockTest extends TestCase
{
    private int $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->tenant = Tenant::query()->value('id');
        $this->actingAs(\App\Models\User::factory()->create(['tenant_id' => $this->tenant]), 'web'); // منشئ قيد الاستلام
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class); // الاستلام بسعر يرحّل قيد المخزون
        \App\Models\Finance\ChartOfAccount::query()->withoutGlobalScopes()->update(["tenant_id" => Tenant::query()->value("id")]);
        \App\Models\Finance\FiscalPeriod::create(["tenant_id" => Tenant::query()->value("id"), "period_name" => now()->format("Y-m"), "start_date" => now()->startOfMonth(), "end_date" => now()->endOfMonth(), "fiscal_year" => now()->year, "period_number" => now()->month, "status" => "Open"]);
    }

    private function wh(): Warehouse
    {
        return Warehouse::create(['tenant_id' => $this->tenant, 'name' => 'رئيسي', 'code' => 'W'.uniqid(), 'is_active' => true]);
    }

    private function client(): Client
    {
        return Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل', 'phone' => '01000000000', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
    }

    private function order(Client $c, string $name = 'جبس', float $qty = 10): SupplyOrder
    {
        $o = SupplyOrder::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'number' => 'SO-'.uniqid(), 'status' => 'ordered', 'requested_at' => now()]);
        $m = ClientMaterial::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'name' => $name, 'quantity' => $qty, 'unit' => 'م2', 'availability' => 'unavailable', 'available_qty' => 0, 'supply_order_id' => $o->id]);
        $o->update(['supplier_id' => \App\Models\Supplier::create(['tenant_id' => $this->tenant, 'name' => 'مورد'])->id]);
        $o->unitCosts = [$m->id => 10];

        return $o;
    }

    #[Test]
    public function receiving_adds_stock_once_and_clears_shortage(): void
    {
        $w = $this->wh();
        $c = $this->client();
        $o = $this->order($c);

        $o->update(['status' => 'received']);
        $o->update(['status' => 'received', 'received_at' => now()]); // مرة ثانية
        app(\App\Services\Inventory\SupplyOrderReceiving::class)->receive($o->fresh()); // استدعاء مباشر ثانٍ

        $item = InventoryItem::where('warehouse_id', $w->id)->firstOrFail();
        $this->assertSame(10, $item->quantity);
        $this->assertSame(1, StockMovement::where('reference_type', SupplyOrder::class)->where('reference_id', $o->id)->count());
        $m = ClientMaterial::first();
        $this->assertSame('available', $m->availability);
        $this->assertSame(10, (int) $m->reserved_qty);
        $this->assertSame(10, $item->fresh()->reserved_quantity);
    }

    #[Test]
    public function receiving_without_warehouse_fails_and_rolls_back(): void
    {
        $o = $this->order($this->client());

        try {
            $o->update(['status' => 'received']);
            $this->fail('expected validation error');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
    }

    #[Test]
    public function availability_reads_real_stock_normalized(): void
    {
        $w = $this->wh();
        $stock = app(StockAvailability::class);
        $this->assertNull($stock->availableQty('جبس', 'م2', $this->tenant));

        InventoryItem::create(['warehouse_id' => $w->id, 'name' => 'Gypsum  Board', 'unit' => 'م2', 'quantity' => 8, 'reserved_quantity' => 3]);
        $this->assertSame(5.0, $stock->availableQty(' gypsum board ', 'م2', $this->tenant));
        $this->assertNull($stock->availableQty('gypsum board', 'قطعة', $this->tenant));
    }

    #[Test]
    public function reservation_prevents_double_claiming(): void
    {
        $w = $this->wh();
        $c = $this->client();
        InventoryItem::create(['warehouse_id' => $w->id, 'name' => 'جبس', 'unit' => 'م2', 'quantity' => 10]);

        $a = ClientMaterial::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'name' => 'جبس', 'quantity' => 8, 'unit' => 'م2', 'availability' => 'available', 'available_qty' => 8]);
        $this->assertSame(2.0, app(StockAvailability::class)->availableQty('جبس', 'م2', $this->tenant));
        $this->assertSame(8, (int) $a->reserved_qty);

        // حجز أكبر من المتاح لا يتجاوزه ولا ينزل بالمتاح تحت الصفر
        $this->assertSame(2, app(ReservationService::class)->reserve('جبس', 'م2', $this->tenant, 5));
        $this->assertSame(0.0, app(StockAvailability::class)->availableQty('جبس', 'م2', $this->tenant));
    }

    #[Test]
    public function order_receives_only_the_shortage(): void
    {
        $w = $this->wh();
        $c = $this->client();
        $item = InventoryItem::create(['warehouse_id' => $w->id, 'name' => 'جبس', 'unit' => 'م2', 'quantity' => 100]);
        $o = SupplyOrder::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'number' => 'SO-S', 'status' => 'ordered', 'requested_at' => now()]);
        $m = ClientMaterial::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'name' => 'جبس', 'quantity' => 150, 'unit' => 'م2', 'availability' => 'partial', 'available_qty' => 100, 'supply_order_id' => $o->id]);
        $this->assertSame(50.0, $m->fresh()->orderQty());

        $o->unitCosts = [$m->id => 10];
        $o->update(['status' => 'received', 'supplier_id' => \App\Models\Supplier::create(['tenant_id' => $this->tenant, 'name' => 'مورد'])->id]);

        $this->assertSame(150, $item->fresh()->quantity);
        $this->assertSame(150, $item->fresh()->reserved_quantity);
        $this->assertSame('available', $m->fresh()->availability);
        $this->assertSame(50.0, $m->fresh()->orderQty()); // أمر التوريد يحتفظ بكميته بعد الاستلام
    }

    #[Test]
    public function cancelling_order_releases_reservation(): void
    {
        $w = $this->wh();
        $c = $this->client();
        $item = InventoryItem::create(['warehouse_id' => $w->id, 'name' => 'جبس', 'unit' => 'م2', 'quantity' => 4]);
        $o = SupplyOrder::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'number' => 'SO-X', 'status' => 'requested', 'requested_at' => now()]);
        $m = ClientMaterial::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'name' => 'جبس', 'quantity' => 10, 'unit' => 'م2', 'availability' => 'partial', 'available_qty' => 4, 'supply_order_id' => $o->id]);
        $this->assertSame(4, $item->fresh()->reserved_quantity);

        $o->update(['status' => 'cancelled']);

        $this->assertSame(0, $item->fresh()->reserved_quantity);
        $this->assertSame(0, (int) $m->fresh()->reserved_qty);

        $m->fresh()->delete(); // الحذف يحرر أيضاً (لا حجز متبقٍ ولا سالب)
        $this->assertSame(0, $item->fresh()->reserved_quantity);
    }

    #[Test]
    public function dispensing_to_the_client_consumes_the_reservation_and_reversal_restores_it(): void
    {
        $this->wh();
        $c = $this->client();
        $this->order($c)->update(['status' => 'received']);
        $item = InventoryItem::firstOrFail();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $user = \App\Models\User::factory()->create(['role' => 'superadmin', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $user->syncRoles([\App\Models\Role::where('slug', 'superadmin')->value('id')]);
        $user->clearPermissionSlugsCache();

        $movement = app(\App\Services\Inventory\WarehouseService::class)->removeStock($item, 4, null, '', $c->id);

        $this->assertSame([6, 6], [$item->fresh()->quantity, $item->fresh()->reserved_quantity]);
        $m = ClientMaterial::firstOrFail();
        $this->assertSame([6, 4], [(int) $m->reserved_qty, (int) $m->delivered_qty]);

        // إعادة حفظ الخامة لا تعيد حجز المسلَّم ولا تحوله لنقص.
        $this->actingAs($user)->patch(route('technical-office.materials.update', [$c, $m]), ['name' => $m->name, 'unit' => $m->unit, 'quantity' => 10])->assertSessionHasNoErrors();
        $m->refresh();
        $this->assertSame(['available', 6, 4], [$m->availability, (int) $m->reserved_qty, (int) $m->delivered_qty]);
        $this->assertSame(6, $item->fresh()->reserved_quantity);

        $this->actingAs($user)->post(route('warehouses.movements.reverse', $movement))->assertSessionHasNoErrors();

        $this->assertSame([10, 10], [$item->fresh()->quantity, $item->fresh()->reserved_quantity]);
        $m->refresh();
        $this->assertSame([10, 0], [(int) $m->reserved_qty, (int) $m->delivered_qty]);
    }
}
