<?php

namespace Tests\Feature;

use App\Models\InventoryItem;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InventoryDistributionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    #[Test]
    public function item_is_added_per_warehouse_distributed_and_received_into_the_chosen_one(): void
    {
        $tenant = Tenant::query()->value('id');
        [$a, $b, $c] = array_map(fn ($code) => Warehouse::create(['tenant_id' => $tenant, 'name' => $code, 'code' => $code, 'is_active' => true])->id, ['A', 'B', 'C']);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'status' => 'active', 'tenant_id' => $tenant]), 'web');
        $qty = fn (int $warehouse) => (int) InventoryItem::where('name', 'جهاز')->where('warehouse_id', $warehouse)->value('quantity');

        $this->post('/inventory/items', ['name' => 'جهاز', 'category' => 'أجهزة', 'unit' => 'قطعة', 'quantity' => 15,
            'stock' => [['warehouse_id' => $a, 'quantity' => 10], ['warehouse_id' => $b, 'quantity' => 5]]])->assertSessionHasNoErrors();
        $this->assertSame([10, 5], [$qty($a), $qty($b)]);

        $item = InventoryItem::where('warehouse_id', $a)->firstOrFail();
        $url = "/inventory/items/{$item->id}/distribute";
        $this->post($url, ['rows' => [['warehouse_id' => $b, 'quantity' => 8], ['warehouse_id' => $c, 'quantity' => 8]]])->assertSessionHasErrors('rows');
        $this->assertSame([10, 5, 0], [$qty($a), $qty($b), $qty($c)]);
        $this->post($url, ['rows' => [['warehouse_id' => $b, 'quantity' => 3], ['warehouse_id' => $c, 'quantity' => 2]]])->assertSessionHasNoErrors();
        $this->assertSame([5, 8, 2], [$qty($a), $qty($b), $qty($c)]);

        // وارد على مخزن غير مخزن الصف يدخل رصيد ذلك المخزن
        $this->post('/inventory/warehouses/movements', ['type' => 'in', 'item_id' => $item->id, 'warehouse_id' => $c, 'quantity' => 4])->assertSessionHasNoErrors();
        $this->assertSame([5, 8, 6], [$qty($a), $qty($b), $qty($c)]);

        // إضافة نفس المنتج مرة أخرى تزيد رصيده ولا تنشئ صفاً مكرراً
        $this->post('/inventory/items', ['name' => 'جهاز', 'category' => 'أجهزة', 'unit' => 'قطعة', 'quantity' => 7,
            'stock' => [['warehouse_id' => $a, 'quantity' => 7]]])->assertSessionHasNoErrors();
        $this->assertSame(12, $qty($a));
        $this->assertSame(3, InventoryItem::where('name', 'جهاز')->count());
    }
}
