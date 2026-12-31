<?php

namespace Tests\Feature\Inventory;

use App\Models\Asset;
use App\Models\DamageRecord;
use App\Models\InventoryItem;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\DamageRecordService;
use App\Services\Inventory\WarehouseService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InventoryStockSafetyTest extends TestCase
{
    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::flush();
        $admin = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $this->actingAs($admin, 'web');
        $this->warehouse = Warehouse::create(['name' => 'مخزن أ', 'code' => 'WA', 'is_active' => true]);
    }

    private function item(array $a = []): InventoryItem
    {
        return InventoryItem::create($a + ['name' => 'صنف', 'category' => 'فئة', 'quantity' => 5, 'warehouse_id' => $this->warehouse->id]);
    }

    #[Test]
    public function a_stale_item_cannot_remove_more_than_is_left(): void
    {
        $item = $this->item();
        $stale = InventoryItem::find($item->id);
        app(WarehouseService::class)->removeStock($item, 4);

        try {
            app(WarehouseService::class)->removeStock($stale, 4);
            $this->fail('expected insufficient stock');
        } catch (\InvalidArgumentException) {
        }
        $this->assertSame(1, $item->refresh()->quantity);
    }

    #[Test]
    public function a_damage_record_is_approved_once(): void
    {
        $item = $this->item();
        $service = app(DamageRecordService::class);
        $record = $service->recordDamage($item, 2, 'damage', requiresApproval: true);
        $stale = DamageRecord::find($record->id);
        $service->approve($record);

        try {
            $service->approve($stale);
            $this->fail('expected already approved');
        } catch (\InvalidArgumentException) {
        }
        $this->assertSame(3, $item->refresh()->quantity);
    }

    #[Test]
    public function damage_is_deducted_from_the_recorded_warehouse(): void
    {
        $other = Warehouse::create(['name' => 'مخزن ب', 'code' => 'WB', 'is_active' => true]);
        $a = $this->item();
        $b = $this->item(['warehouse_id' => $other->id]);

        $record = app(DamageRecordService::class)->recordDamage($b, 2, 'damage', warehouseId: $this->warehouse->id);

        $this->assertSame([3, 5], [$a->refresh()->quantity, $b->refresh()->quantity]);
        $this->assertSame($a->id, $record->item_id);
    }

    #[Test]
    public function asset_register_and_delete_are_recorded_as_movements(): void
    {
        $item = $this->item();
        $this->post(route('assets.store'), ['inventory_item_id' => $item->id, 'condition' => 'good'])->assertSessionHasNoErrors();
        $this->assertSame(4, $item->refresh()->quantity);

        $this->delete(route('assets.destroy', Asset::latest('id')->first()));

        $this->assertSame(5, $item->refresh()->quantity);
        $this->assertSame([-1, 1], StockMovement::where('item_id', $item->id)->orderBy('id')->pluck('quantity')->all());
    }

    #[Test]
    public function a_broken_asset_stays_broken_and_does_not_return_to_stock(): void
    {
        $item = $this->item();
        $this->post(route('assets.store'), ['inventory_item_id' => $item->id, 'condition' => 'damaged', 'status' => 'broken']);
        $asset = Asset::latest('id')->firstOrFail();

        $asset->assignTo(auth()->id());
        $asset->unassign();
        $this->assertSame('broken', $asset->refresh()->status);

        $this->delete(route('assets.destroy', $asset));
        $this->assertSame(4, $item->refresh()->quantity);
    }
}
