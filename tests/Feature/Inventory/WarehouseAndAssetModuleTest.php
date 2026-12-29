<?php

namespace Tests\Feature\Inventory;

use App\Models\Asset;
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

    private function stockedItem(): InventoryItem
    {
        $warehouse = Warehouse::create(['name' => 'مخزن 1', 'code' => 'W1', 'is_active' => true]);

        return InventoryItem::create(['name' => 'صنف', 'category' => 'فئة', 'quantity' => 8, 'warehouse_id' => $warehouse->id]);
    }

    private function createAsset(InventoryItem $item, array $data = []): Asset
    {
        $this->actingAs($this->superadmin, 'web');
        $this->post(route('assets.store'), ['inventory_item_id' => $item->id, 'condition' => 'new'] + $data)->assertSessionHasNoErrors();

        return Asset::latest('id')->firstOrFail();
    }

    #[Test]
    public function asset_takes_and_returns_stock_exactly_once(): void
    {
        $item = $this->stockedItem();

        $asset = $this->createAsset($item);
        $this->assertSame(7, $item->refresh()->quantity);

        $this->post(route('assets.assign', $asset), ['user_id' => $this->superadmin->id])->assertSessionHasNoErrors();
        $this->post(route('assets.transfer', $asset), ['user_id' => $this->superadmin->id])->assertSessionHasNoErrors();
        $this->post(route('assets.unassign', $asset))->assertSessionHasNoErrors();
        $this->assertSame(7, $item->refresh()->quantity);

        $this->delete(route('assets.destroy', $asset))->assertRedirect(route('assets.index'));
        $this->assertSame(8, $item->refresh()->quantity);
    }

    #[Test]
    public function deleting_an_asset_returns_stock_unless_written_off(): void
    {
        $item = $this->stockedItem();

        foreach ([[[], 8], [['assigned_to' => $this->superadmin->id], 8], [['status' => 'broken'], 7]] as [$data, $expected]) {
            $this->delete(route('assets.destroy', $this->createAsset($item, $data)));
            $this->assertSame($expected, $item->refresh()->quantity);
        }
    }

    #[Test]
    public function asset_status_follows_the_holder(): void
    {
        $asset = $this->createAsset($this->stockedItem(), ['status' => 'available', 'assigned_to' => $this->superadmin->id]);
        $this->assertSame('assigned', $asset->status);

        $this->put(route('assets.update', $asset), ['condition' => 'new', 'status' => 'assigned', 'assigned_to' => null])
            ->assertSessionHasNoErrors();
        $this->assertSame('available', $asset->fresh()->status);
    }

    /** @test */
    public function legacy_new_asset_url_keeps_the_selected_item(): void
    {
        $item = $this->stockedItem();
        $this->actingAs($this->superadmin, 'web');

        $this->get('/inventory/assets/create?inventory_item_id='.$item->id)
            ->assertRedirect(route('assets.create', ['inventory_item_id' => $item->id]));
        $this->get(route('assets.create', ['inventory_item_id' => $item->id]), $this->inertiaHeaders())
            ->assertJsonPath('props.selectedInventoryItem', $item->id);
    }

    #[Test]
    public function transfers_list_shows_one_row_per_transfer(): void
    {
        $item = $this->stockedItem();
        $to = Warehouse::create(['name' => 'مخزن 2', 'code' => 'W2', 'is_active' => true]);
        $this->actingAs($this->superadmin, 'web');
        app(WarehouseService::class)->transfer($item->id, $item->warehouse_id, $to->id, 3);

        $this->get(route('warehouses.transfers.index'), $this->inertiaHeaders())
            ->assertJsonCount(1, 'props.transfers.data')
            ->assertJsonPath('props.transfers.data.0.quantity', 3);
    }
}
