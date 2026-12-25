<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientMaterial;
use App\Models\ClientMaterialReturn;
use App\Models\InventoryItem;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\SupplyOrder;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\MaterialReturnService;
use App\Services\Inventory\WarehouseService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MaterialReturnTest extends TestCase
{
    private int $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->tenant = Tenant::query()->value('id');
    }

    private function wh(): Warehouse
    {
        return Warehouse::create(['tenant_id' => $this->tenant, 'name' => 'رئيسي', 'code' => 'W'.uniqid(), 'is_active' => true]);
    }

    private function item(Warehouse $w, int $qty): InventoryItem
    {
        return InventoryItem::create(['warehouse_id' => $w->id, 'name' => 'جبس', 'unit' => 'م2', 'quantity' => $qty]);
    }

    private function material(float $qty, float $available, int $delivered = 0, array $extra = []): ClientMaterial
    {
        $c = Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
        $m = ClientMaterial::create($extra + ['tenant_id' => $this->tenant, 'client_id' => $c->id, 'name' => 'جبس', 'unit' => 'م2', 'quantity' => $qty, 'available_qty' => $available, 'availability' => $available >= $qty ? 'available' : ($available > 0 ? 'partial' : 'unavailable')]);
        if ($delivered) {
            $this->dispense(InventoryItem::where('name', 'جبس')->firstOrFail(), $delivered, $c->id);
        }

        return $m->fresh();
    }

    private function dispense(InventoryItem $item, int $qty, int $clientId): StockMovement
    {
        return app(WarehouseService::class)->removeStock($item->fresh(), $qty, $item->warehouse_id, '', $clientId);
    }

    private function record(ClientMaterial $m, string $type, int $qty, ?int $warehouseId): ClientMaterialReturn
    {
        return $this->service()->record($m->client_id, $m->name, $m->unit, $type, $qty, $warehouseId, null);
    }

    private function service(): MaterialReturnService
    {
        return app(MaterialReturnService::class);
    }

    #[Test]
    public function returned_adds_stock_and_reduces_request(): void
    {
        $w = $this->wh();
        $item = $this->item($w, 10);
        $m = $this->material(10, 10, 6);
        $this->assertSame(4, (int) $m->reserved_qty);

        $r = $this->record($m, 'returned', 4, $w->id);

        $m->refresh();
        $this->assertSame(8, $item->fresh()->quantity);
        $this->assertEquals([6, 6, 2, 4], [(float) $m->quantity, (float) $m->available_qty, (int) $m->delivered_qty, (int) $m->reserved_qty]);
        $move = StockMovement::where('reference_type', ClientMaterialReturn::class)->where('reference_id', $r->id)->firstOrFail();
        $this->assertSame(StockMovement::TYPE_IN, $move->type);
    }

    #[Test]
    public function external_releases_reservation_and_shrinks_shortage(): void
    {
        $item = $this->item($this->wh(), 7);
        $m = $this->material(10, 7);

        $this->record($m, 'external', 5, null);

        $m->refresh();
        $this->assertEquals([5, 5, 'available'], [(float) $m->quantity, (int) $m->reserved_qty, $m->availability]);
        $this->assertEquals(0, $m->missingQty());
        $this->assertSame(5, $item->fresh()->reserved_quantity);
        $this->assertSame(0, StockMovement::count());
    }

    #[Test]
    public function external_updates_open_supply_order_and_edit_restores_it(): void
    {
        $m = $this->material(10, 0);
        $o = SupplyOrder::create(['tenant_id' => $this->tenant, 'client_id' => $m->client_id, 'number' => 'SO-'.uniqid(), 'status' => 'ordered', 'requested_at' => now()]);
        $m->update(['supply_order_id' => $o->id]);

        $r = $this->record($m, 'external', 4, null);
        $this->assertEquals(6, $m->fresh()->ordered_qty);

        $this->service()->update($r, 'external', 10, null, null);
        $this->assertNull($m->fresh()->supply_order_id);

        $this->service()->update($r->fresh(), 'external', 3, null, 'تصحيح');
        $this->assertSame($o->id, $m->fresh()->supply_order_id);
        $this->assertEquals([7, 7], [(float) $m->fresh()->quantity, (float) $m->fresh()->ordered_qty]);
    }

    #[Test]
    public function editing_a_return_reverses_stock_first(): void
    {
        $w = $this->wh();
        $item = $this->item($w, 6);
        $m = $this->material(10, 10, 6);
        $r = $this->record($m, 'returned', 4, $w->id);

        $this->service()->update($r, 'returned', 1, $w->id, null);

        $m->refresh();
        $this->assertSame(1, $item->fresh()->quantity);
        $this->assertEquals([9, 5], [(float) $m->quantity, (int) $m->delivered_qty]);
        $this->assertSame(1, $r->fresh()->quantity);
    }

    #[Test]
    public function invalid_requests_change_nothing(): void
    {
        $w = $this->wh();
        $empty = $this->wh();
        $item = $this->item($w, 10);
        $m = $this->material(10, 10, 6);
        $before = $m->fresh()->getAttributes();

        foreach ([['returned', 7, $w->id], ['external', 5, null], ['returned', 2, $empty->id]] as [$type, $qty, $wh]) {
            try {
                $this->record($m, $type, $qty, $wh);
                $this->fail("$type $qty");
            } catch (ValidationException) {
            }
        }

        $this->assertSame(0, ClientMaterialReturn::count());
        $this->assertSame(4, $item->fresh()->quantity);
        $this->assertEquals($before, $m->fresh()->getAttributes());
    }

    #[Test]
    public function returns_are_capped_by_what_left_the_warehouse(): void
    {
        $w = $this->wh();
        $item = $this->item($w, 20);
        $m = $this->material(5, 5);
        $this->dispense($item, 8, $m->client_id); // 3 زيادة عن الطلب
        $paint = InventoryItem::create(['warehouse_id' => $w->id, 'name' => 'دهان', 'unit' => 'علبة', 'quantity' => 4]);
        $this->dispense($paint, 2, $m->client_id); // مش في طلب العميل أصلاً

        $this->service()->record($m->client_id, 'دهان', 'علبة', 'returned', 2, $w->id, null);
        $this->record($m, 'returned', 7, $w->id);
        $this->assertSame([19, 4], [$item->fresh()->quantity, $paint->fresh()->quantity]);
        $this->assertEquals([0, 0], [(float) $m->fresh()->quantity, (int) $m->fresh()->delivered_qty]);

        $this->expectException(ValidationException::class);
        $this->record($m, 'returned', 2, $w->id);
    }

    #[Test]
    public function a_dispense_cannot_be_reversed_after_it_was_returned(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $admin->syncRoles([Role::where('slug', 'admin')->value('id')]);
        $admin->clearPermissionSlugsCache();
        $w = $this->wh();
        $item = $this->item($w, 10);
        $m = $this->material(10, 10);
        $out = $this->dispense($item, 6, $m->client_id);
        $this->record($m, 'returned', 4, $w->id);

        $this->actingAs($admin, 'web')->post("/inventory/warehouses/movements/{$out->id}/reverse")->assertSessionHasErrors('error');
        $this->assertSame(8, $item->fresh()->quantity);
    }

    #[Test]
    public function routes_require_permission_and_own_tenant(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        $m = $this->material(10, 0);
        $payload = ['client_id' => $m->client_id, 'name' => $m->name, 'unit' => $m->unit, 'type' => 'external', 'quantity' => 2];

        $none = User::factory()->create(['status' => 'active', 'tenant_id' => $this->tenant]);
        $this->actingAs($none, 'web')->getJson('/inventory/returns')->assertForbidden();
        $this->actingAs($none, 'web')->postJson('/inventory/returns', $payload)->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $admin->syncRoles([Role::where('slug', 'admin')->value('id')]);
        $admin->clearPermissionSlugsCache();
        $this->actingAs($admin, 'web')->post('/inventory/returns', $payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, ClientMaterialReturn::count());
        $this->actingAs($admin, 'web')
            ->get('/inventory/returns', ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonPath('component', 'Inventory/Returns')
            ->assertJsonPath('props.returns.0.quantity', 2)
            ->assertJsonPath('props.products.0.client_id', $m->client_id);

        // المخزن الممسوح لا يظهر ولا يُقبل
        $gone = $this->wh();
        $gone->delete();
        $listed = $this->actingAs($admin, 'web')
            ->get('/inventory/returns', ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'X-Requested-With' => 'XMLHttpRequest'])
            ->json('props.warehouses.*.id');
        $this->assertNotContains($gone->id, $listed);
        $this->actingAs($admin, 'web')->postJson('/inventory/returns', ['type' => 'returned', 'warehouse_id' => $gone->id] + $payload)->assertJsonValidationErrors('warehouse_id');

        Client::withoutGlobalScopes()->whereKey($m->client_id)->update(['tenant_id' => Tenant::create(['name' => 'آخر', 'slug' => 'o'.uniqid()])->id]);
        $this->actingAs($admin, 'web')->postJson('/inventory/returns', $payload)->assertJsonValidationErrors('client_id');
    }
}
