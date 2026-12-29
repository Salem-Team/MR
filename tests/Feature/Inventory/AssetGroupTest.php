<?php

namespace Tests\Feature\Inventory;

use App\Models\Asset;
use App\Models\InventoryItem;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AssetGroupTest extends TestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::flush();
        $this->admin = User::where('email', 'superadmin@admin.com')->firstOrFail();
    }

    #[Test]
    public function asset_items_require_a_known_group_and_non_assets_store_none(): void
    {
        $data = ['name' => 'شنيور بوش', 'category' => 'شنيور', 'quantity' => 1, 'is_asset' => true];
        $this->actingAs($this->admin)->post('/inventory/items', $data)->assertSessionHasErrors('asset_group');
        $this->post('/inventory/items', $data + ['asset_group' => 'boats'])->assertSessionHasErrors('asset_group');
        $this->post('/inventory/items', $data + ['asset_group' => 'power_tools'])->assertSessionHasNoErrors();
        $item = InventoryItem::where('name', 'شنيور بوش')->firstOrFail();
        $this->assertSame('power_tools', $item->asset_group);

        $this->put("/inventory/items/{$item->id}", ['is_asset' => false, 'asset_group' => 'power_tools'] + $data)->assertSessionHasNoErrors();
        $this->assertNull($item->fresh()->asset_group);
        $this->put("/inventory/items/{$item->id}", $data)->assertSessionHasErrors('asset_group');
    }

    #[Test]
    public function both_lists_filter_by_group_subtype_and_employee_name(): void
    {
        $this->admin->update(['name' => 'سعيد المستلم']);
        $make = function (string $tag, ?string $group, string $category, ?int $holder = null) {
            $item = InventoryItem::create(['name' => $tag, 'category' => $category, 'asset_group' => $group, 'quantity' => 1]);
            Asset::create(['inventory_item_id' => $item->id, 'asset_tag' => $tag, 'status' => $holder ? 'assigned' : 'available', 'assigned_to' => $holder]);
        };
        $make('CAR-1', 'vehicles', 'ملاكي', $this->admin->id);
        $make('CAR-2', 'vehicles', 'نقل');
        $make('DRL-1', 'power_tools', 'شنيور');
        $make('OLD-1', null, 'قديم');

        $props = fn (string $url) => $this->actingAs($this->admin)->get($url)->assertOk()->viewData('page')['props'];
        $tags = fn (array $assets) => collect($assets['data'])->pluck('asset_tag')->sort()->values()->all();

        $p = $props('/assets?group=vehicles');
        $this->assertSame(['CAR-1', 'CAR-2'], $tags($p['assets']));
        $counts = collect($p['groupTabs'])->pluck('count', 'key');
        $this->assertSame([4, 2, 1, 1], [$counts['all'], $counts['vehicles'], $counts['power_tools'], $counts['none']]);
        $this->assertSame(['CAR-2'], $tags($props('/assets?group=vehicles&category='.urlencode('نقل'))['assets']));
        $this->assertSame(['OLD-1'], $tags($props('/assets?group=none')['assets']));
        $this->assertSame(['CAR-1'], $tags($props('/assets?search='.urlencode('سعيد'))['assets']));

        // روابط تبويب الأصول القديم
        $this->actingAs($this->admin)->get('/inventory/items?tab=assets&asset_group=vehicles')
            ->assertRedirect(route('assets.index', ['group' => 'vehicles']));
    }

    #[Test]
    public function create_and_edit_write_the_custody_log(): void
    {
        $item = InventoryItem::create(['name' => 'لابتوب', 'category' => 'أجهزة', 'quantity' => 1, 'is_asset' => true, 'asset_group' => 'power_tools']);
        $other = User::where('id', '!=', $this->admin->id)->firstOrFail();
        $data = ['inventory_item_id' => $item->id, 'asset_tag' => 'LOG-1', 'status' => 'assigned', 'condition' => 'good'];

        $this->actingAs($this->admin)->post('/assets', $data + ['assigned_to' => $this->admin->id])->assertSessionHasNoErrors();
        $asset = Asset::where('asset_tag', 'LOG-1')->firstOrFail();
        foreach ([$this->admin->id, $other->id, null] as $to) {
            $this->put("/assets/{$asset->id}", $data + ['assigned_to' => $to])->assertSessionHasNoErrors();
        }

        $this->assertSame(
            [['assigned', $this->admin->id], ['transferred', $other->id], ['returned', $other->id]],
            $asset->custodyLogs()->reorder('id')->get()->map(fn ($l) => [$l->action, (int) $l->user_id])->all(),
        );
    }
}
