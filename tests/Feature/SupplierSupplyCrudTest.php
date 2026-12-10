<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientMaterial;
use App\Models\InventoryItem;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SupplierSupplyCrudTest extends TestCase
{
    private int $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->tenant = Tenant::query()->value('id');
    }

    private function user(): User
    {
        $user = User::factory()->create(['role' => 'superadmin', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $user->syncRoles([Role::where('slug', 'superadmin')->value('id')]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function order(string $status = 'requested'): SupplyOrder
    {
        $c = Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل', 'phone' => '01000000000', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'email' => uniqid().'@example.com', 'status' => 'prospect']);

        return SupplyOrder::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'number' => 'SO-'.uniqid(), 'status' => $status, 'requested_at' => now()]);
    }

    #[Test]
    public function supplier_create_update_delete_and_blocked_with_orders(): void
    {
        $u = $this->user();
        $this->actingAs($u)->post('/inventory/supply/suppliers', ['name' => 'مورد 1', 'status' => 'active'])->assertSessionHasNoErrors();
        $s = Supplier::where('name', 'مورد 1')->firstOrFail();

        $this->actingAs($u)->put("/inventory/supply/suppliers/{$s->id}", ['name' => 'مورد 2', 'status' => 'inactive', 'email' => 'a@b.com'])->assertSessionHasNoErrors();
        $this->assertSame('مورد 2', $s->fresh()->name);
        $this->actingAs($u)->post('/inventory/supply/suppliers', ['name' => ''])->assertSessionHasErrors('name');
        $this->actingAs($u)->get('/inventory/supply?tab=suppliers&s_search=مورد')->assertOk();

        $o = $this->order();
        $o->update(['supplier_id' => $s->id]);
        $this->actingAs($u)->delete("/inventory/supply/suppliers/{$s->id}")->assertSessionHasErrors('supplier');
        $this->assertNotNull($s->fresh());

        $o->update(['supplier_id' => null]);
        $this->actingAs($u)->delete("/inventory/supply/suppliers/{$s->id}")->assertSessionHasNoErrors();
        $this->assertSoftDeleted($s);
    }

    #[Test]
    public function suppliers_are_tenant_isolated(): void
    {
        $other = Tenant::create(['name' => 'آخر', 'slug' => 'o'.uniqid(), 'status' => 'active']);
        $foreign = Supplier::withoutGlobalScopes()->create(['tenant_id' => $other->id, 'name' => 'غريب', 'status' => 'active']);
        $u = $this->user();

        $this->actingAs($u)->put("/inventory/supply/suppliers/{$foreign->id}", ['name' => 'x', 'status' => 'active'])->assertNotFound();
        $this->actingAs($u)->delete("/inventory/supply/suppliers/{$foreign->id}")->assertNotFound();
        $o = $this->order();
        $this->actingAs($u)->put("/inventory/supply/orders/{$o->id}", ['supplier_id' => $foreign->id])->assertSessionHasErrors('supplier_id');
        $this->assertNull($o->fresh()->supplier_id);
    }

    #[Test]
    public function assign_supplier_only_while_open(): void
    {
        $u = $this->user();
        $s = Supplier::create(['tenant_id' => $this->tenant, 'name' => 'م', 'status' => 'active']);
        $o = $this->order('ordered');
        $this->actingAs($u)->put("/inventory/supply/orders/{$o->id}", ['supplier_id' => $s->id, 'notes' => 'ن'])->assertSessionHasNoErrors();
        $this->assertSame($s->id, $o->fresh()->supplier_id);

        $r = $this->order('received');
        $this->actingAs($u)->put("/inventory/supply/orders/{$r->id}", ['supplier_id' => $s->id])->assertSessionHasErrors('supplier_id');
    }

    #[Test]
    public function supply_index_exposes_order_stats_and_delayed_filter(): void
    {
        $u = $this->user();
        $this->order('received');
        $this->order('ordered');
        $old = $this->order('requested');
        $old->update(['requested_at' => now()->subDays(10)]);

        $response = $this->actingAs($u)->get('/inventory/supply?tab=orders')->assertOk();
        $this->assertInertiaLike($response, 'Inventory/Supply/Index', ['orderStats', 'orders']);
        $this->assertInertiaPropPathEquals($response, 'orderStats.received', 1);
        $this->assertInertiaPropPathEquals($response, 'orderStats.in_progress', 1);
        $this->assertInertiaPropPathEquals($response, 'orderStats.delayed', 1);
        $this->assertInertiaPropPathEquals($response, 'orderStats.total', 3);

        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
        $delayedResponse = $this->actingAs($u)->get('/inventory/supply?tab=orders&status=delayed', $headers)->assertOk();
        $delayed = $this->inertiaPageFromTestResponse($delayedResponse)['props']['orders']['data'];
        $this->assertCount(1, $delayed);
        $this->assertTrue($delayed[0]['is_delayed']);
        $this->assertSame($old->id, $delayed[0]['id']);
    }

    #[Test]
    public function cancel_releases_reservation_and_delete_only_cancelled(): void
    {
        $u = $this->user();
        $w = Warehouse::create(['tenant_id' => $this->tenant, 'name' => 'رئيسي', 'code' => 'W'.uniqid(), 'is_active' => true]);
        $item = InventoryItem::create(['warehouse_id' => $w->id, 'name' => 'جبس', 'unit' => 'م2', 'quantity' => 4]);
        $o = $this->order();
        ClientMaterial::create(['tenant_id' => $this->tenant, 'client_id' => $o->client_id, 'name' => 'جبس', 'quantity' => 10, 'unit' => 'م2', 'availability' => 'partial', 'available_qty' => 4, 'supply_order_id' => $o->id]);
        $this->assertSame(4, $item->fresh()->reserved_quantity);

        $this->actingAs($u)->delete("/inventory/supply/orders/{$o->id}")->assertSessionHasErrors('status');
        $this->actingAs($u)->post("/inventory/supply/orders/{$o->id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame(0, $item->fresh()->reserved_quantity);
        $this->assertSame('cancelled', $o->fresh()->status);

        $this->actingAs($u)->post("/inventory/supply/orders/{$o->id}/cancel")->assertSessionHasErrors('status');
        $this->actingAs($u)->delete("/inventory/supply/orders/{$o->id}")->assertSessionHasNoErrors();
        $this->assertNull(SupplyOrder::find($o->id));
        $this->actingAs($u)->get('/inventory/supply')->assertOk();
    }
}
