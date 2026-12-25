<?php

namespace Tests\Feature\Inventory;

use App\Models\Asset;
use App\Models\SupplyOrder;
use App\Models\Project;
use App\Models\ClientMaterialReturn;
use App\Models\Client;
use App\Models\AssetDepreciation;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\JournalEntry;
use App\Models\InventoryItem;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StockCount;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Finance\AssetDepreciationService;
use App\Services\Inventory\WarehouseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FixedAssetsAndStockCountTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->user = $this->userWith(['assets.main.view', 'assets.main.depreciate', 'warehouses.count.view', 'warehouses.count.create', 'warehouses.count.approve', 'warehouses.reports.view', 'work.projects.view', 'workflow.materials.view', 'workflow.materials.add', 'warehouses.supply_orders.view', 'warehouses.supply_orders.edit']);
        $this->actingAs($this->user);
        FiscalPeriod::create([
            'tenant_id' => $this->user->tenant_id, 'period_name' => 'FY', 'start_date' => now()->subYears(2)->startOfYear(),
            'end_date' => now()->addYear()->endOfYear(), 'status' => 'Open', 'fiscal_year' => now()->year, 'period_number' => 1,
        ]);
    }

    private function userWith(array $permissions): User
    {
        $role = Role::create(['name' => 'r'.uniqid(), 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', $permissions)->pluck('id'));
        $user = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function asset(array $attrs = []): Asset
    {
        $item = InventoryItem::create(['name' => 'مولد', 'type' => 'asset', 'category' => 'معدات', 'quantity' => 1, 'unit' => 'قطعة']);

        return Asset::create($attrs + [
            'inventory_item_id' => $item->id, 'asset_tag' => 'AST-'.uniqid(), 'status' => 'available', 'condition' => 'new',
            'purchase_price' => 1300, 'scrap_value' => 100, 'depreciation_method' => 'straight_line',
            'useful_life_months' => 12, 'depreciation_start_date' => now()->subMonths(14)->startOfMonth(),
        ]);
    }

    public function test_depreciation_posts_a_balanced_entry_once_per_period(): void
    {
        $asset = $this->asset();
        $period = now()->subMonth()->format('Y-m');

        $this->post('/assets/depreciate', ['period' => $period])->assertSessionHasNoErrors()->assertRedirect();
        $this->post('/assets/depreciate', ['period' => $period])->assertRedirect();

        $this->assertSame(1, AssetDepreciation::count());
        $this->assertSame('100.00', $asset->depreciations()->first()->amount);
        $entry = JournalEntry::with('lines.account')->sole();
        $this->assertSame('posted', strtolower((string) $entry->status));
        $lines = $entry->lines->sortBy('line_order')->values();
        $this->assertSame(['5500', '1590'], $lines->map(fn ($l) => $l->account->account_code)->all());
        $this->assertEquals(100, $lines[0]->debit_amount);
        $this->assertEquals(100, $lines[1]->credit_amount);
    }

    public function test_declining_balance_and_additions_stop_exactly_at_scrap(): void
    {
        $asset = $this->asset(['depreciation_method' => 'declining_balance', 'useful_life_months' => 4, 'purchase_price' => 1000]);
        $this->post("/assets/{$asset->id}/additions", ['added_on' => now()->subMonths(13)->toDateString(), 'amount' => 200, 'description' => 'محرك'])
            ->assertSessionHasNoErrors();
        $service = app(AssetDepreciationService::class);
        foreach (range(12, 1) as $back) {
            $service->run(now()->startOfMonth()->subMonths($back)->format('Y-m'));
        }

        $amounts = $asset->depreciations()->orderBy('period')->pluck('amount')->map(fn ($a) => (float) $a)->all();
        $this->assertEquals([600, 300, 150, 50], $amounts);
    }

    public function test_asset_place_is_saved_validated_and_filtered(): void
    {
        $asset = $this->asset();
        $this->asset();
        $this->actingAs(User::factory()->create(['role' => 'superadmin', 'status' => 'active', 'tenant_id' => $this->user->tenant_id]));
        $data = ['condition' => 'good', 'status' => 'available'];

        $this->put("/assets/{$asset->id}", $data + ['place' => 'moon'])->assertSessionHasErrors('place');
        $this->put("/assets/{$asset->id}", $data + ['place' => 'site'])->assertSessionHasNoErrors();
        $this->assertSame('site', $asset->fresh()->place);
        $this->get('/assets?place=site')->assertOk()->assertInertia(fn ($page) => $page->has('assets.data', 1));
    }

    public function test_depreciation_needs_the_permission(): void
    {
        $this->actingAs($this->userWith(['assets.main.view']));

        $this->postJson('/assets/depreciate', ['period' => now()->format('Y-m')])->assertForbidden();
    }

    public function test_stock_count_approval_adjusts_stock_and_posts_variance(): void
    {
        $warehouse = Warehouse::create(['tenant_id' => $this->user->tenant_id, 'name' => 'الرئيسي', 'code' => 'W1', 'is_active' => true]);
        $item = InventoryItem::create([
            'name' => 'أسمنت', 'type' => 'material', 'category' => 'مواد', 'unit' => 'شيكارة', 'quantity' => 10,
            'purchase_price' => 50, 'warehouse_id' => $warehouse->id, 'tenant_id' => $this->user->tenant_id,
        ]);

        $this->post('/inventory/counts', ['warehouse_id' => $warehouse->id, 'count_date' => now()->toDateString()])->assertSessionHasNoErrors();
        $count = StockCount::sole();
        $line = $count->lines()->sole();

        $this->post("/inventory/counts/{$count->id}/approve")->assertSessionHasErrors('count');
        $this->put("/inventory/counts/{$count->id}", ['lines' => [['id' => $line->id, 'counted_qty' => 7]]])->assertSessionHasNoErrors();
        $this->post("/inventory/counts/{$count->id}/approve")->assertSessionHasNoErrors();
        $this->post("/inventory/counts/{$count->id}/approve")->assertSessionHasErrors('count');

        $this->assertEquals(7, $item->fresh()->quantity);
        $movement = StockMovement::where('reference_type', StockCount::class)->sole();
        $this->assertSame(StockMovement::TYPE_ADJUSTMENT, $movement->type);
        $lines = JournalEntry::with('lines.account')->sole()->lines->sortBy('line_order')->values();
        $this->assertSame(['5600', '1400'], $lines->map(fn ($l) => $l->account->account_code)->all());
        $this->assertEquals(150, $lines[0]->debit_amount);
    }

    public function test_purchase_and_return_are_traceable_by_project(): void
    {
        Client::$skipJourneyStart = true;
        $tid = $this->user->tenant_id;
        $client = Client::create(['tenant_id' => $tid, 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
        [$first, $second] = collect([1, 2])->map(fn ($n) => Project::create([
            'tenant_id' => $tid, 'code' => 'P'.$n.uniqid(), 'name' => "مشروع {$n}", 'client_id' => $client->id, 'status' => 'in_progress', 'project_manager_id' => $this->user->id, 'start_date' => now(),
        ]))->all();
        $other = Client::create(['tenant_id' => $tid, 'name' => 'آخر', 'email' => uniqid().'@example.com', 'status' => 'prospect']);

        $order = SupplyOrder::create(['tenant_id' => $tid, 'client_id' => $other->id, 'number' => 'SO-1', 'status' => 'received', 'requested_at' => now()]);
        $this->put("/inventory/supply/orders/{$order->id}", ['project_id' => $first->id])->assertSessionHasErrors('project_id');
        $order = SupplyOrder::create(['tenant_id' => $tid, 'client_id' => $client->id, 'number' => 'SO-2', 'status' => 'received', 'requested_at' => now()]);
        $warehouse = Warehouse::create(['tenant_id' => $tid, 'name' => 'الرئيسي', 'code' => 'W2', 'is_active' => true]);
        $item = InventoryItem::create(['name' => 'جبس', 'unit' => 'م2', 'quantity' => 0, 'warehouse_id' => $warehouse->id, 'tenant_id' => $tid]);
        $movement = app(WarehouseService::class)->addStock($item, 5, $warehouse->id, 'استلام');
        $movement->forceFill(['reference_type' => SupplyOrder::class, 'reference_id' => $order->id])->save();

        $this->put("/inventory/supply/orders/{$order->id}", ['project_id' => $second->id])->assertSessionHasNoErrors();
        $this->assertSame($second->id, (int) $movement->fresh()->project_id);

        app(WarehouseService::class)->removeStock($item->fresh(), 3, $warehouse->id, 'صرف', $client->id);
        $data = ['client_id' => $client->id, 'name' => 'جبس', 'unit' => 'م2', 'type' => 'returned', 'quantity' => 1, 'warehouse_id' => $warehouse->id];
        $this->post('/inventory/returns', $data + ['project_id' => $first->id])->assertSessionHasNoErrors();
        $return = ClientMaterialReturn::sole();
        $this->assertSame($first->id, (int) $return->project_id);
        $this->assertSame($first->id, (int) StockMovement::where('reference_type', ClientMaterialReturn::class)->sole()->project_id);

        $this->get('/inventory/reports?report=projects&project_id='.$first->id)->assertOk()
            ->assertInertia(fn ($page) => $page->has('rows.data', 1)->where('rows.data.0.type', 'مرتجع'));
    }
}
