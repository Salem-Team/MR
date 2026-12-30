<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientMaterial;
use App\Models\InventoryItem;
use App\Models\ModuleSetting;
use App\Models\SupplyOrder;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\DamageRecordService;
use App\Services\Inventory\WarehouseService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** كل حالة توفر معروضة يجب أن تطابق المخزون الفعلي بعد أي تغيير. */
class StockAvailabilityStatusTest extends TestCase
{
    private int $tenant;

    private Warehouse $wh;

    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->tenant = Tenant::query()->value('id');
        $this->wh = $this->warehouse();
    }

    private function warehouse(): Warehouse
    {
        return Warehouse::create(['tenant_id' => $this->tenant, 'name' => 'م'.uniqid(), 'code' => 'W'.uniqid(), 'is_active' => true]);
    }

    private function item(int $qty = 10): InventoryItem
    {
        return InventoryItem::create(['warehouse_id' => $this->wh->id, 'name' => 'جبس', 'category' => 'خامات', 'unit' => 'م2', 'quantity' => $qty]);
    }

    private function client(): Client
    {
        return Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل', 'phone' => '01000000000', 'email' => uniqid().'@e.com', 'status' => 'prospect']);
    }

    private function line(float $qty, ?Client $c = null, array $extra = []): ClientMaterial
    {
        $c ??= $this->client();
        $free = max(0, InventoryItem::where('name', 'جبس')->get()->sum('free_quantity'));
        $got = min($qty, $free);

        return ClientMaterial::create($extra + ['tenant_id' => $this->tenant, 'client_id' => $c->id, 'name' => 'جبس', 'unit' => 'م2', 'quantity' => $qty,
            'availability' => $got <= 0 ? 'unavailable' : ($got >= $qty ? 'available' : 'partial'), 'available_qty' => $got]);
    }

    private function assertLine(ClientMaterial $m, string $status, int $reserved): void
    {
        $m = ClientMaterial::withoutGlobalScopes()->findOrFail($m->id);
        $this->assertSame([$status, $reserved, (float) $reserved], [$m->availability, (int) $m->reserved_qty, (float) $m->available_qty]);
    }

    #[Test]
    public function stock_out_downgrades_newest_line_first(): void
    {
        $item = $this->item(10);
        $a = $this->line(6);
        $b = $this->line(4);

        app(WarehouseService::class)->removeStock($item, 7);

        $this->assertLine($a, 'partial', 3);
        $this->assertLine($b, 'unavailable', 0);
        $this->assertSame(3, $item->fresh()->reserved_quantity);
    }

    #[Test]
    public function free_stock_out_leaves_lines_alone(): void
    {
        $item = $this->item(10);
        $a = $this->line(6);

        app(WarehouseService::class)->removeStock($item, 4);

        $this->assertLine($a, 'available', 6);
    }

    #[Test]
    public function transfer_moves_reservation_with_the_unit(): void
    {
        $item = $this->item(10);
        $a = $this->line(8);
        $to = $this->warehouse();

        app(WarehouseService::class)->transfer($item->id, $this->wh->id, $to->id, 5);

        $dest = InventoryItem::where('warehouse_id', $to->id)->firstOrFail();
        $this->assertSame('م2', $dest->unit);
        $this->assertLine($a, 'available', 8);
        $this->assertSame([5, 3], [$item->fresh()->reserved_quantity, $dest->reserved_quantity]);
    }

    #[Test]
    public function damage_and_item_delete_downgrade_lines(): void
    {
        $item = $this->item(10);
        $a = $this->line(10);

        app(DamageRecordService::class)->recordDamage($item, 4, 'damage');
        $this->assertLine($a, 'partial', 6);

        // صنف له رصيد/حركات لا يُحذف، فيبقى حجز السطر
        $this->assertThrows(fn () => $item->fresh()->delete(), \Illuminate\Validation\ValidationException::class);
        $this->assertLine($a, 'partial', 6);
    }

    #[Test]
    public function renaming_item_releases_its_reservation(): void
    {
        $item = $this->item(10);
        $a = $this->line(10);

        $item->fresh()->update(['name' => 'أسمنت']);

        $this->assertLine($a, 'unavailable', 0);
        $this->assertSame(0, $item->fresh()->reserved_quantity);
    }

    #[Test]
    public function client_delete_releases_and_restore_reclaims_only_what_is_free(): void
    {
        $item = $this->item(10);
        $c = $this->client();
        $a = $this->line(8, $c);

        $c->delete();
        $this->assertSame(0, $item->fresh()->reserved_quantity);

        $b = $this->line(5);
        $c->restore();

        $this->assertLine($b, 'available', 5);
        $this->assertLine($a, 'partial', 5);
    }

    #[Test]
    public function cancelled_supply_order_does_not_leave_line_claiming_stock(): void
    {
        $this->item(4);
        $c = $this->client();
        $o = SupplyOrder::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'number' => 'SO-1', 'status' => 'requested', 'requested_at' => now()]);
        $a = $this->line(10, $c, ['supply_order_id' => $o->id]);

        $o->update(['status' => 'cancelled']);

        $this->assertLine($a, 'unavailable', 0);
    }

    #[Test]
    public function re_entering_a_shortage_keeps_its_own_reservation(): void
    {
        $item = $this->item(4);
        $c = $this->client();
        \App\Models\ClientAssignment::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'stage' => 'materials', 'assigned_at' => now()]);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $admin->syncRoles([\App\Models\Role::where('slug', 'admin')->value('id')]);
        $input = ['client_id' => $c->id, 'name' => 'جبس', 'unit' => 'م2', 'quantity' => 10, 'available_qty' => 0];

        $this->actingAs($admin)->post('/technical-office/shortages', $input)->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/technical-office/shortages', $input)->assertSessionHasNoErrors();

        $this->assertLine(ClientMaterial::firstOrFail(), 'partial', 4);
        $this->assertSame(4, $item->fresh()->reserved_quantity);
    }

    #[Test]
    public function item_status_and_low_stock_use_quantity_minus_reserved(): void
    {
        ModuleSetting::set('inventory.low_stock_threshold', 3);
        $item = $this->item(10);
        $this->line(8);

        $this->assertTrue($item->fresh()->is_low_stock);
        $this->assertSame(1, InventoryItem::lowStock()->count());

        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $admin->syncRoles([\App\Models\Role::where('slug', 'admin')->value('id')]);
        $status = fn (string $filter = '') => $this->actingAs($admin)->get('/inventory/items?stock_status='.$filter)->viewData('page')['props'];

        $this->assertSame('partial', $status()['inventoryItems']['data'][0]['stock_status']);
        $this->assertSame(0, $status('available')['inventoryItems']['total']);

        $this->line(2);
        $props = $status('unavailable');
        $this->assertSame('unavailable', $props['inventoryItems']['data'][0]['stock_status']);
        $this->assertSame([0, 0, 1], [$props['inventoryStats']['available'], $props['inventoryStats']['partial'], $props['inventoryStats']['out_of_stock']]);
    }
}
