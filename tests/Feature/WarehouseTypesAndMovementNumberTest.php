<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\InventoryItem;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\WarehouseService;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WarehouseTypesAndMovementNumberTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function user(): User
    {
        $user = User::factory()->create(['role' => 'superadmin', 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([Role::where('slug', 'superadmin')->value('id')]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function client(string $name = 'مشروع أ'): Client
    {
        return Client::create(['name' => $name, 'email' => uniqid().'@t.local', 'status' => 'active']);
    }

    #[Test]
    public function numbers_are_unique_and_sequential_across_every_flow(): void
    {
        $u = $this->user();
        $this->actingAs($u);
        $a = Warehouse::create(['name' => 'أ']);
        $b = Warehouse::create(['name' => 'ب']);
        $item = InventoryItem::create(['name' => 'كابل', 'category' => 'ك', 'quantity' => 10, 'warehouse_id' => $a->id]);
        $svc = app(WarehouseService::class);

        $svc->addStock($item, 5);
        $svc->removeStock($item->fresh(), 2);
        $svc->transfer($item->id, $a->id, $b->id, 3);
        $svc->adjustStock($item->fresh(), 20);
        $this->actingAs($u)->post('/inventory/warehouses/movements/1/reverse')->assertSessionHasNoErrors();

        $numbers = StockMovement::orderBy('id')->pluck('number')->all();
        $year = now()->format('Y');
        $this->assertCount(6, $numbers); // in, out, transfer x2, adjust, reverse
        $expected = array_map(fn ($i) => sprintf('MV-%s-%04d', $year, $i), range(1, count($numbers)));
        $this->assertSame($expected, $numbers);
    }

    #[Test]
    public function migration_backfill_format_matches(): void
    {
        $this->actingAs($this->user());
        $w = Warehouse::create(['name' => 'أ']);
        $item = InventoryItem::create(['name' => 'س', 'category' => 'ك', 'quantity' => 1, 'warehouse_id' => $w->id]);
        $m = app(WarehouseService::class)->addStock($item, 1);
        $this->assertMatchesRegularExpression('/^MV-\d{4}-\d{4}$/', $m->number);
        $this->assertSame(0, StockMovement::withoutGlobalScopes()->whereNull('number')->count());
    }

    #[Test]
    public function issue_to_client_stores_client_id(): void
    {
        $u = $this->user();
        $this->actingAs($u);
        $w = Warehouse::create(['name' => 'أ']);
        $item = InventoryItem::create(['name' => 'كابل', 'category' => 'ك', 'quantity' => 10, 'warehouse_id' => $w->id]);
        $c = $this->client();

        $this->post('/inventory/warehouses/movements', ['type' => 'out', 'item_id' => $item->id, 'quantity' => 4, 'client_id' => $c->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($c->id, StockMovement::where('type', 'out')->first()->client_id);
        $this->get('/inventory/warehouses/movements?client_id='.$c->id)->assertOk();

        $this->post('/inventory/warehouses/movements', ['type' => 'out', 'item_id' => $item->id, 'quantity' => 1, 'client_id' => 999999])
            ->assertSessionHasErrors('client_id');
        $this->post('/inventory/warehouses/movements', ['type' => 'out', 'item_id' => $item->id, 'quantity' => 1])
            ->assertSessionHasErrors('client_id');
        $this->assertSame(6, $item->fresh()->quantity);
    }

    #[Test]
    public function warehouse_create_and_update_with_type_client_capacity(): void
    {
        $u = $this->user();
        $c = $this->client();

        $this->actingAs($u)->post('/inventory/warehouses', ['name' => 'موقع', 'type' => 'site', 'client_id' => $c->id, 'capacity' => 500])
            ->assertSessionHasNoErrors();
        $w = Warehouse::where('name', 'موقع')->firstOrFail();
        $this->assertSame(['site', $c->id, 500], [$w->type, $w->client_id, $w->capacity]);

        $this->actingAs($u)->put("/inventory/warehouses/{$w->id}", ['name' => 'موقع', 'type' => 'sub', 'client_id' => null, 'capacity' => 10])
            ->assertSessionHasNoErrors();
        $this->assertSame(['sub', null, 10], [$w->fresh()->type, $w->fresh()->client_id, $w->fresh()->capacity]);

        $this->actingAs($u)->post('/inventory/warehouses', ['name' => 'x', 'type' => 'bad'])
            ->assertSessionHasErrors(['type' => 'نوع المخزن غير صالح.']);
        $this->actingAs($u)->get('/inventory/warehouses?type=sub')->assertOk();
    }

    #[Test]
    public function tenant_isolation_for_numbers_and_clients(): void
    {
        $u = $this->user();
        $other = Tenant::create(['name' => 'o '.uniqid(), 'slug' => 'o'.uniqid()]);
        $foreign = Client::withoutGlobalScopes()->create(['name' => 'غريب', 'email' => uniqid().'@t.local', 'status' => 'active', 'tenant_id' => $other->id]);

        $this->actingAs($u)->post('/inventory/warehouses', ['name' => 'م', 'type' => 'site', 'client_id' => $foreign->id])
            ->assertSessionHasErrors('client_id');

        $this->actingAs($u);
        $w = Warehouse::create(['name' => 'ن']);
        $i = InventoryItem::create(['name' => 'ص', 'category' => 'ك', 'quantity' => 1, 'warehouse_id' => $w->id]);
        StockMovement::withoutGlobalScopes()->create(['tenant_id' => $other->id, 'warehouse_id' => $w->id, 'item_id' => $i->id, 'type' => 'in', 'quantity' => 1, 'previous_quantity' => 0, 'new_quantity' => 1, 'movement_date' => now()]);
        StockMovement::withoutGlobalScopes()->create(['tenant_id' => $u->tenant_id, 'warehouse_id' => $w->id, 'item_id' => $i->id, 'type' => 'in', 'quantity' => 1, 'previous_quantity' => 0, 'new_quantity' => 1, 'movement_date' => now()]);
        $this->assertSame(
            [sprintf('MV-%s-0001', now()->format('Y'))],
            StockMovement::withoutGlobalScopes()->whereIn('tenant_id', [$u->tenant_id])->pluck('number')->all()
        );
        $this->assertSame(sprintf('MV-%s-0001', now()->format('Y')), StockMovement::withoutGlobalScopes()->where('tenant_id', $other->id)->value('number'));
    }
}
