<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Client;
use App\Models\ClientMaterialReturn;
use App\Models\InventoryItem;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InventoryReportsTest extends TestCase
{
    private int $tid;

    private Warehouse $wh;

    private InventoryItem $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        $this->tid = Tenant::query()->value('id');
        $this->wh = Warehouse::create(['tenant_id' => $this->tid, 'name' => 'رئيسي', 'code' => 'W1', 'type' => 'main']);
        $this->item = InventoryItem::create(['warehouse_id' => $this->wh->id, 'name' => '=cmd|calc', 'quantity' => 3, 'reserved_quantity' => 1, 'unit' => 'م', 'purchase_price' => 10]);
    }

    private function user(string $role = 'superadmin'): User
    {
        $u = User::factory()->create(['role' => $role, 'status' => 'active', 'tenant_id' => $this->tid]);
        $u->syncRoles([Role::where('slug', 'superadmin')->value('id')]);
        $u->clearPermissionSlugsCache();

        return $u;
    }

    private function props(User $u, string $qs): array
    {
        return $this->actingAs($u)->get('/inventory/reports?'.$qs)->assertOk()->viewData('page')['props'];
    }

    #[Test]
    public function period_limits_hub_movements(): void
    {
        $u = $this->user();
        foreach (['2026-01-15', '2026-03-15'] as $date) {
            StockMovement::create(['tenant_id' => $this->tid, 'warehouse_id' => $this->wh->id, 'item_id' => $this->item->id, 'type' => 'in', 'quantity' => 1, 'previous_quantity' => 2, 'new_quantity' => 3, 'movement_date' => $date]);
        }

        $p = $this->props($u, 'from=2026-01-01&to=2026-01-31');
        $this->assertSame(1, $p['stats']['moves_30d']);
        $this->assertCount(1, $p['dash']['latest']);
        $this->assertSame('2026-01-31', end($p['dash']['months'])['to']);
        $this->actingAs($u)->get('/inventory/reports?from=abc')->assertSessionHasErrors('from');
    }

    #[Test]
    public function all_six_reports_return_data(): void
    {
        $u = $this->user();
        $client = Client::create(['tenant_id' => $this->tid, 'name' => 'عميل', 'email' => 'a@b.test', 'status' => 'prospect']);
        $sup = Supplier::create(['tenant_id' => $this->tid, 'name' => 'مورد']);
        SupplyOrder::create(['tenant_id' => $this->tid, 'client_id' => $client->id, 'supplier_id' => $sup->id, 'number' => 'SO-1', 'status' => 'requested', 'requested_at' => now()]);
        StockMovement::create(['tenant_id' => $this->tid, 'warehouse_id' => $this->wh->id, 'item_id' => $this->item->id, 'client_id' => $client->id, 'type' => 'out', 'quantity' => -2, 'previous_quantity' => 5, 'new_quantity' => 3, 'movement_date' => now()]);
        // صرف معكوس لا يُحسب استهلاكاً، ولا حركة العكس نفسها.
        $undone = StockMovement::create(['tenant_id' => $this->tid, 'warehouse_id' => $this->wh->id, 'item_id' => $this->item->id, 'client_id' => $client->id, 'type' => 'out', 'quantity' => -7, 'previous_quantity' => 10, 'new_quantity' => 3, 'movement_date' => now()]);
        StockMovement::create(['tenant_id' => $this->tid, 'warehouse_id' => $this->wh->id, 'item_id' => $this->item->id, 'type' => 'in', 'quantity' => 7, 'previous_quantity' => 3, 'new_quantity' => 10, 'reference_type' => 'stock_movement', 'reference_id' => $undone->id, 'movement_date' => now()]);
        Asset::create(['inventory_item_id' => $this->item->id, 'asset_tag' => 'A1', 'status' => 'assigned', 'assigned_to' => $u->id, 'assigned_at' => now()]);

        $this->assertSame(1, $this->props($u, 'report=balances')['rows']['total']);
        $this->assertSame(3, $this->props($u, "report=movement&item_id={$this->item->id}")['rows']['total']);
        $this->assertSame(1, $this->props($u, 'report=supply&status=requested')['rows']['total']);
        $this->assertSame(2, $this->props($u, 'report=consumption')['rows']['data'][0]['total_qty']);
        $this->assertSame(1, $this->props($u, "report=assets&assigned_to={$u->id}")['rows']['total']);
        $short = $this->props($u, 'report=shortage'); // available=2 > 0 and no threshold → not short
        $this->assertSame(0, $short['rows']['total']);
        $this->item->update(['quantity' => 1]);
        $this->assertSame(0, $this->props($u, 'report=shortage')['rows']['data'][0]['available']);
    }

    #[Test]
    public function returns_appear_in_report_and_dashboard(): void
    {
        $u = $this->user();
        $client = Client::create(['tenant_id' => $this->tid, 'name' => 'عميل', 'email' => 'r@b.test', 'status' => 'prospect']);
        $base = ['tenant_id' => $this->tid, 'client_id' => $client->id, 'name' => 'خشب', 'unit' => 'م'];
        ClientMaterialReturn::create($base + ['type' => 'returned', 'quantity' => 4, 'warehouse_id' => $this->wh->id]);
        ClientMaterialReturn::create($base + ['type' => 'external', 'quantity' => 9]);

        $this->assertSame(2, $this->props($u, 'report=returns')['rows']['total']);
        $this->assertSame(4, $this->props($u, 'report=returns&status=returned')['rows']['data'][0]['quantity']);

        $dash = $this->actingAs($u)->get('/inventory')->assertOk()->viewData('page')['props'];
        $this->assertSame(2, $dash['kpis']['returns']);
        $this->assertSame(4, $dash['kpis']['returned_qty']);
        $this->assertCount(2, $dash['recentReturns']);
    }

    #[Test]
    public function deleted_item_keeps_its_name_in_recent_movements(): void
    {
        $u = $this->user();
        StockMovement::create(['tenant_id' => $this->tid, 'warehouse_id' => $this->wh->id, 'item_id' => $this->item->id, 'type' => 'out', 'quantity' => -1, 'previous_quantity' => 4, 'new_quantity' => 3, 'movement_date' => now()]);
        $this->item->deleteQuietly(); // بيانات قديمة: الحذف العادي مرفوض الآن
        $this->wh->delete();

        $dash = $this->actingAs($u)->get('/inventory')->assertOk()->viewData('page')['props'];
        $this->assertSame('=cmd|calc', $dash['recentMovements'][0]['item']);
        $this->assertSame($this->wh->name, $dash['recentMovements'][0]['warehouse']);
    }

    #[Test]
    public function hub_mode_without_report_query(): void
    {
        $props = $this->actingAs($this->user())->get('/inventory/reports')->assertOk()->viewData('page')['props'];
        $this->assertSame('hub', $props['mode']);
        $this->assertNull($props['report']);
        $this->assertSame(0, $props['rows']['total']);
        $this->assertArrayHasKey('balances', $props['reports']);
    }

    #[Test]
    public function other_tenant_data_is_hidden(): void
    {
        $other = Tenant::create(['name' => 'other', 'slug' => 'o'.uniqid()]);
        $w = Warehouse::create(['tenant_id' => $other->id, 'name' => 'غريب', 'code' => 'X1', 'type' => 'main']);
        InventoryItem::create(['warehouse_id' => $w->id, 'name' => 'غريب', 'quantity' => 9]);
        $rows = $this->props($this->user(), 'report=balances')['rows']['data'];
        $this->assertSame([$this->item->id], array_column($rows, 'id'));
    }

    #[Test]
    public function money_blind_gets_no_value(): void
    {
        $blind = $this->user('sales');
        $this->assertArrayNotHasKey('value', $this->props($blind, 'report=balances')['rows']['data'][0]);
        $csv = $this->actingAs($blind)->get('/inventory/reports/export?report=balances')->assertOk()->getContent();
        $this->assertStringNotContainsString('القيمة', $csv);
        $this->assertArrayHasKey('value', $this->props($this->user(), 'report=balances')['rows']['data'][0]);
    }

    #[Test]
    public function csv_has_bom_and_neutralizes_formulas(): void
    {
        $csv = $this->actingAs($this->user())->get('/inventory/reports/export?report=balances')->assertOk()->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=cmd|calc", $csv);
    }

    #[Test]
    public function item_forms_get_categories_as_a_list_even_with_blank_ones(): void
    {
        $u = $this->user();
        InventoryItem::create(['warehouse_id' => $this->wh->id, 'name' => 'بلا فئة', 'quantity' => 1]);
        InventoryItem::create(['warehouse_id' => $this->wh->id, 'name' => 'بفئة', 'category' => 'سباكة', 'quantity' => 1]);

        foreach (['/inventory/items/create', "/inventory/items/{$this->item->id}/edit"] as $url) {
            $categories = $this->actingAs($u)->get($url)->assertOk()->viewData('page')['props']['categories'];
            $this->assertTrue(array_is_list($categories), $url);
        }
    }

    #[Test]
    public function custody_changes_are_logged_and_item_asset_flag_and_cost_center_are_saved(): void
    {
        $u = $this->user();
        $asset = Asset::create(['inventory_item_id' => $this->item->id, 'asset_tag' => 'A9', 'status' => 'available']);
        $asset->assignTo($u->id, 'تسليم أول');
        $asset->transferTo($u->id, 'نقل');
        $asset->unassign('رجوع');
        $this->assertSame(['returned', 'transferred', 'assigned'], $asset->custodyLogs()->pluck('action')->all());

        $logs = $this->actingAs($u)->get("/assets/{$asset->id}")->assertOk()->viewData('page')['props']['custody_logs'];
        $this->assertCount(3, $logs);

        $this->actingAs($u)->put("/inventory/items/{$this->item->id}", ['name' => 'س', 'category' => 'ك', 'quantity' => 3, 'is_asset' => true, 'asset_group' => 'office'])->assertSessionHasNoErrors();
        $this->assertTrue((bool) $this->item->fresh()->is_asset);

        $client = \App\Models\Client::create(['name' => 'عميل', 'phone' => '0100']);
        $issue = fn () => $this->actingAs($u)->post('/inventory/warehouses/movements', ['type' => 'out', 'item_id' => $this->item->id, 'quantity' => 1, 'cost_center' => ' مشروع أ ', 'client_id' => $client->id]);
        $issue()->assertSessionHasErrors('quantity'); // دليل الحسابات ناقص: رسالة لا 500 ولا حركة
        $this->assertSame(0, StockMovement::where('type', 'out')->count());
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);
        \App\Models\Finance\FiscalPeriod::create(['tenant_id' => $this->tid, 'period_name' => (string) now()->year, 'start_date' => now()->startOfYear(), 'end_date' => now()->endOfYear(), 'fiscal_year' => now()->year, 'period_number' => 1, 'status' => 'Open']);
        $issue()->assertSessionHasNoErrors();
        $this->assertSame('مشروع أ', StockMovement::latest('id')->first()->cost_center);
    }

    #[Test]
    public function review_report_nets_returns_and_ignores_transfers_and_reversals(): void
    {
        $u = $this->user();
        $client = Client::create(['tenant_id' => $this->tid, 'name' => 'عميل', 'email' => 'v@b.test', 'status' => 'prospect']);
        $project = \App\Models\Project::create(['tenant_id' => $this->tid, 'name' => 'فيلا', 'code' => 'P-1', 'client_id' => $client->id, 'status' => 'planning', 'start_date' => now()]);
        $move = fn (string $type, int $qty, ?int $projectId = null, ?string $refType = null, ?int $refId = null) => StockMovement::create([
            'tenant_id' => $this->tid, 'warehouse_id' => $this->wh->id, 'item_id' => $this->item->id, 'project_id' => $projectId,
            'type' => $type, 'quantity' => $qty, 'previous_quantity' => 0, 'new_quantity' => 0,
            'reference_type' => $refType, 'reference_id' => $refId, 'movement_date' => now(),
        ]);
        $move('in', 10, $project->id, SupplyOrder::class, 1);
        $move('out', -14, $project->id); // 4 من المخزون العام
        $move('in', 3, $project->id, ClientMaterialReturn::class, 1);
        $move('out', -1, $project->id, ClientMaterialReturn::class, 1); // تعديل المرتجع إلى 2
        $move('transfer', -5);
        $move('transfer', 5);
        $undone = $move('out', -7, $project->id);
        $move('in', 7, $project->id, 'stock_movement', $undone->id);
        $move('adjustment', -2);

        $row = $this->props($u, 'report=review')['rows']['data'][0];
        $this->assertSame([10, 16, 2, 3], [$row['received'], $row['issued'], $row['returned'], $row['balance']]);

        foreach (['by_project=1', "project_id={$project->id}"] as $qs) {
            $rows = $this->props($u, "report=review&{$qs}")['rows'];
            $this->assertSame(1, $rows['total']);
            $row = $rows['data'][0];
            $this->assertSame(['فيلا', 10, 14, 2, -2], [$row['project'], $row['received'], $row['issued'], $row['returned'], $row['remaining']]);
        }
        $this->actingAs($u)->get('/inventory/reports/export?report=review&by_project=1')->assertOk();
    }
}
