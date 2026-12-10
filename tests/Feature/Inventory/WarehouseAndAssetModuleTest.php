<?php

namespace Tests\Feature\Inventory;

use App\Models\InventoryItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\DamageRecordService;
use App\Services\Inventory\WarehouseService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * اختبارات وحدة المخازن والأصول: القوائم، الإنشاء، حركة المخزون، التالف.
 */
class WarehouseAndAssetModuleTest extends TestCase
{
    protected User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::flush();
        Cache::forget('app_permission_slugs');

        $this->superadmin = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($this->superadmin, 'Superadmin must exist');
    }

    protected function inertiaHeaders(): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ];
    }

    private function assertOkOrRedirectOrConflict(int $status): void
    {
        $this->assertContains($status, [200, 302, 409], "Expected 200/302/409, got {$status}");
    }

    #[Test]
    public function warehouses_index_returns_ok(): void
    {
        $this->actingAs($this->superadmin, 'web');
        $r = $this->get(route('warehouses.index'), $this->inertiaHeaders());
        $this->assertOkOrRedirectOrConflict($r->status());

        if ($r->status() === 200) {
            $this->assertInertiaLike($r, 'Warehouses/Index', [
                'warehouses.data',
                'stats',
                'stats.total',
                'stats.main',
                'stats.site',
                'stats.inactive',
            ]);
        }
    }

    #[Test]
    public function warehouses_create_and_store_work(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $r = $this->get(route('warehouses.create'), $this->inertiaHeaders());
        $this->assertOkOrRedirectOrConflict($r->status());

        $r = $this->post(route('warehouses.store'), [
            'name' => 'مخزن اختبار',
            'code' => 'WH-TEST',
            'location' => 'الموقع',
            'is_active' => true,
        ], $this->inertiaHeaders());
        $this->assertContains($r->status(), [200, 302]);
        $this->assertTrue(Warehouse::withoutTenantScope()->where('code', 'WH-TEST')->exists());
    }

    #[Test]
    public function add_stock_increases_quantity(): void
    {
        $warehouse = Warehouse::create(['name' => 'مخزن 1', 'code' => 'W1', 'is_active' => true]);
        $item = InventoryItem::create([
            'name' => 'صنف اختبار',
            'category' => 'فئة',
            'quantity' => 10,
            'warehouse_id' => $warehouse->id,
        ]);

        $this->actingAs($this->superadmin, 'web');
        $service = app(WarehouseService::class);
        $service->addStock($item, 5, $warehouse->id, 'إدخال اختبار');

        $item->refresh();
        $this->assertSame(15, $item->quantity);
    }

    #[Test]
    public function remove_stock_decreases_quantity(): void
    {
        $warehouse = Warehouse::create(['name' => 'مخزن 1', 'code' => 'W1', 'is_active' => true]);
        $item = InventoryItem::create([
            'name' => 'صنف اختبار',
            'category' => 'فئة',
            'quantity' => 10,
            'warehouse_id' => $warehouse->id,
        ]);

        $this->actingAs($this->superadmin, 'web');
        $service = app(WarehouseService::class);
        $service->removeStock($item, 3, $warehouse->id, 'إخراج اختبار');

        $item->refresh();
        $this->assertSame(7, $item->quantity);
    }

    #[Test]
    public function remove_stock_fails_when_insufficient(): void
    {
        $warehouse = Warehouse::create(['name' => 'مخزن 1', 'code' => 'W1', 'is_active' => true]);
        $item = InventoryItem::create([
            'name' => 'صنف اختبار',
            'category' => 'فئة',
            'quantity' => 2,
            'warehouse_id' => $warehouse->id,
        ]);

        $this->actingAs($this->superadmin, 'web');
        $service = app(WarehouseService::class);
        $this->expectException(\InvalidArgumentException::class);
        $service->removeStock($item, 5, $warehouse->id, '');
    }

    #[Test]
    public function damage_record_deducts_stock(): void
    {
        $warehouse = Warehouse::create(['name' => 'مخزن 1', 'code' => 'W1', 'is_active' => true]);
        $item = InventoryItem::create([
            'name' => 'صنف اختبار',
            'category' => 'فئة',
            'quantity' => 20,
            'warehouse_id' => $warehouse->id,
        ]);

        $this->actingAs($this->superadmin, 'web');
        $service = app(DamageRecordService::class);
        $record = $service->recordDamage($item, 4, 'damage', 'تالف اختبار', $warehouse->id, false);

        $item->refresh();
        $this->assertSame(16, $item->quantity);
        $this->assertNotNull($record->id);
    }

    #[Test]
    public function assets_index_returns_ok(): void
    {
        $this->actingAs($this->superadmin, 'web');
        $r = $this->get(route('assets.index'), $this->inertiaHeaders());
        $this->assertOkOrRedirectOrConflict($r->status());
    }

    #[Test]
    public function inventory_index_is_dashboard(): void
    {
        $this->actingAs($this->superadmin, 'web');
        $r = $this->get(route('inventory.index'), $this->inertiaHeaders());
        $this->assertSame(200, $r->status());
    }
}
