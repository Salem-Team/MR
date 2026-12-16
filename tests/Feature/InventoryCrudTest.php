<?php

namespace Tests\Feature;

use App\Models\InventoryItem;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InventoryCrudTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function user(string $attrRole = 'superadmin'): User
    {
        $user = User::factory()->create(['role' => $attrRole, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([Role::where('slug', 'superadmin')->value('id')]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function item(array $a = []): InventoryItem
    {
        return InventoryItem::create($a + ['name' => 'كابل', 'category' => 'كهرباء', 'quantity' => 10, 'purchase_price' => 50]);
    }

    #[Test]
    public function out_movement_exceeding_stock_returns_validation_error(): void
    {
        $item = $this->item(['quantity' => 2]);
        $this->actingAs($this->user())
            ->post('/inventory/warehouses/movements', ['type' => 'out', 'item_id' => $item->id, 'quantity' => 5, 'client_id' => \App\Models\Client::create(['name' => 'عميل', 'phone' => '0100'])->id])
            ->assertSessionHasErrors('quantity');
    }

    #[Test]
    public function adjust_stock_writes_movements(): void
    {
        $u = $this->user();
        $item = $this->item();
        $url = "/inventory/items/{$item->id}/adjust-stock";

        $this->actingAs($u)->post($url, ['mode' => 'add', 'quantity' => 5, 'reason' => 'توريد'])->assertSessionHasNoErrors();
        $this->actingAs($u)->post($url, ['mode' => 'remove', 'quantity' => 3, 'reason' => 'صرف'])->assertSessionHasNoErrors();
        $this->actingAs($u)->post($url, ['mode' => 'set', 'quantity' => 20, 'reason' => 'جرد'])->assertSessionHasNoErrors();

        $this->assertSame(20, $item->fresh()->quantity);
        $this->assertSame(3, StockMovement::where('item_id', $item->id)->count());
        $this->actingAs($u)->post($url, ['mode' => 'remove', 'quantity' => 999, 'reason' => 'x'])->assertSessionHasErrors('quantity');
    }

    #[Test]
    public function warehouse_delete_blocked_while_it_holds_stock(): void
    {
        $u = $this->user();
        $w = Warehouse::create(['name' => 'رئيسي', 'is_active' => true]);
        $this->item(['warehouse_id' => $w->id]);

        $this->actingAs($u)->delete("/inventory/warehouses/{$w->id}")->assertSessionHasErrors('error');
        $this->assertNotNull($w->fresh());
    }

    #[Test]
    public function movement_can_be_reversed_once(): void
    {
        $u = $this->user();
        $item = $this->item();
        $this->actingAs($u)->post("/inventory/items/{$item->id}/adjust-stock", ['mode' => 'add', 'quantity' => 5, 'reason' => 'توريد']);
        $m = StockMovement::where('item_id', $item->id)->firstOrFail();

        $this->actingAs($u)->post("/inventory/warehouses/movements/{$m->id}/reverse")->assertSessionHasNoErrors();
        $this->assertSame(10, $item->fresh()->quantity);
        $this->assertStringContainsString("#{$m->id}", StockMovement::latest('id')->first()->notes);

        $this->actingAs($u)->post("/inventory/warehouses/movements/{$m->id}/reverse")->assertSessionHasErrors('error');
        $this->assertSame(10, $item->fresh()->quantity);
    }

    #[Test]
    public function money_blind_user_gets_no_price_and_cannot_send_one(): void
    {
        $item = $this->item();
        $blind = $this->user('sales');

        $this->actingAs($blind)->get("/inventory/items/{$item->id}", ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test'])
            ->assertOk()->assertJsonMissingPath('props.item.purchase_price');
        $this->actingAs($blind)->put("/inventory/items/{$item->id}", ['name' => 'a', 'category' => 'b', 'quantity' => 10, 'purchase_price' => 1])
            ->assertSessionHasErrors('purchase_price');
        $this->assertEquals(50, $item->fresh()->purchase_price);

        $this->actingAs($this->user())->get("/inventory/items/{$item->id}", ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test'])
            ->assertJsonPath('props.item.purchase_price', fn ($p) => (float) $p === 50.0);
    }
}
