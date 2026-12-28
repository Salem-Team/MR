<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\ClientMaterial;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CostCenter;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\JournalEntryLine;
use App\Models\InventoryItem;
use App\Models\Project;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Finance\InventoryPostingService;
use App\Services\Finance\ReportService;
use App\Services\Inventory\WarehouseService;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** موردون ومخزون: استلام، مرتجع، دفعة، صرف لمشروع، وأعمار الذمم الدائنة من القيود الفعلية. */
class SupplierInventoryPostingTest extends TestCase
{
    private int $tenant;

    private User $admin;

    private Warehouse $wh;

    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);
        $this->fundCash();
        Cache::forget('app_permission_slugs');
        $this->tenant = Tenant::query()->value('id');
        ChartOfAccount::query()->withoutGlobalScopes()->update(['tenant_id' => $this->tenant]);
        $this->admin = User::factory()->create(['role' => 'superadmin', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $this->admin->syncRoles([Role::where('slug', 'superadmin')->value('id')]);
        $this->actingAs($this->admin, 'web');
        FiscalPeriod::query()->withoutGlobalScopes()->delete();
        FiscalPeriod::create([
            'tenant_id' => $this->tenant, 'period_name' => 'سنة', 'start_date' => now()->subYear(),
            'end_date' => now()->endOfYear()->addYear(), 'fiscal_year' => now()->year, 'period_number' => 1, 'status' => 'Open',
        ]);
        $this->wh = Warehouse::create(['tenant_id' => $this->tenant, 'name' => 'رئيسي', 'code' => 'W'.uniqid(), 'is_active' => true]);
    }

    #[Test]
    public function migration_adds_missing_payable_account_once(): void
    {
        ChartOfAccount::query()->withoutGlobalScopes()->where('account_code', '2100')->forceDelete();
        $migration = require database_path('migrations/2026_12_24_200000_ensure_supplier_payable_account.php');
        $migration->up();
        $migration->up();

        $this->assertSame(1, ChartOfAccount::query()->withoutGlobalScopes()->where('account_code', '2100')->count());
    }

    private function balance(string $code, ?int $supplier = null): float
    {
        $lines = JournalEntryLine::where('account_id', ChartOfAccount::where('account_code', $code)->value('id'))
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))
            ->when($supplier, fn ($q) => $q->where('supplier_id', $supplier))->get();

        return (float) ($lines->sum('debit_amount') - $lines->sum('credit_amount'));
    }

    private function client(): Client
    {
        return Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل', 'phone' => '01000000000', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
    }

    private function supplier(string $name = 'مورد أ'): Supplier
    {
        return Supplier::create(['tenant_id' => $this->tenant, 'name' => $name, 'status' => 'active']);
    }

    private function item(float $price = 50): InventoryItem
    {
        return InventoryItem::create(['warehouse_id' => $this->wh->id, 'name' => 'جبس', 'unit' => 'م2', 'quantity' => 0, 'purchase_price' => $price]);
    }

    private function order(Supplier $s, int $qty = 10): SupplyOrder
    {
        $c = $this->client();
        $o = SupplyOrder::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'supplier_id' => $s->id, 'number' => 'SO-'.uniqid(), 'status' => 'ordered', 'requested_at' => now()]);
        ClientMaterial::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'name' => 'جبس', 'quantity' => $qty, 'unit' => 'م2', 'availability' => 'unavailable', 'available_qty' => 0, 'supply_order_id' => $o->id]);

        return $o;
    }

    private function receive(Supplier $s, int $qty = 10, $at = null): SupplyOrder
    {
        $o = $this->order($s, $qty);
        $o->update(['status' => 'received', 'received_at' => $at ?? now()]);

        return $o;
    }

    #[Test]
    public function receipt_fills_an_item_that_has_no_unit_instead_of_duplicating_it(): void
    {
        $item = InventoryItem::create(['warehouse_id' => $this->wh->id, 'name' => 'جبس', 'quantity' => 5, 'purchase_price' => 50]);
        $this->receive($this->supplier());

        $this->assertSame(1, InventoryItem::where('name', 'جبس')->count());
        $this->assertSame(15, (int) $item->fresh()->quantity);
        $this->assertSame('م2', $item->fresh()->unit);
    }

    #[Test]
    public function an_item_without_a_unit_counts_as_available_for_any_unit(): void
    {
        InventoryItem::create(['warehouse_id' => $this->wh->id, 'name' => 'جبس', 'quantity' => 5]);

        $this->assertSame(5.0, app(\App\Contracts\StockAvailability::class)->availableQty('جبس', 'م2', $this->tenant));
    }

    #[Test]
    public function receipt_posts_inventory_and_supplier_payable_once(): void
    {
        $this->item(50);
        $s = $this->supplier();
        $o = $this->receive($s, 10);
        $o->update(['status' => 'received']); // لا تغيير حالة فعلي
        app(\App\Services\Inventory\SupplyOrderReceiving::class)->receive($o->fresh());

        $this->assertSame(500.0, $this->balance('1400'));
        $this->assertSame(-500.0, $this->balance('2100', $s->id));
        $this->assertSame(1, \App\Models\Finance\JournalEntry::where('reference_type', SupplyOrder::class)->count());
    }

    #[Test]
    public function receipt_fails_loudly_and_rolls_back_when_payable_account_missing(): void
    {
        $this->item(50);
        ChartOfAccount::where('account_code', '2100')->delete();
        try {
            $o = $this->order($this->supplier(), 10);
            \Illuminate\Support\Facades\DB::transaction(fn () => $o->update(['status' => 'received', 'received_at' => now()])); // كما يفعل WorkflowQueueController::move
            $this->fail('expected exception');
        } catch (\Exception $e) {
            $this->assertStringContainsString('الموردين', $e->getMessage());
        }
        $this->assertSame('ordered', SupplyOrder::first()->status);
        $this->assertSame(0, \App\Models\StockMovement::where('reference_type', SupplyOrder::class)->count());
    }

    #[Test]
    public function supplier_return_reverses_proportionally_and_is_capped(): void
    {
        $this->item(50);
        $s = $this->supplier();
        $o = $this->receive($s, 10);
        $svc = app(InventoryPostingService::class);

        $svc->returnToSupplier($o, 0.4);
        $this->assertSame(300.0, $this->balance('1400'));
        $this->assertSame(-300.0, $this->balance('2100', $s->id));

        $this->expectExceptionMessage('قيمة المرتجع أكبر من المتبقي');
        $svc->returnToSupplier($o, 0.7);
    }

    #[Test]
    public function payment_reduces_payable_edit_and_delete_reverse(): void
    {
        $this->item(50);
        $s = $this->supplier();
        $this->receive($s, 10);

        $p = $s->payments()->create(['tenant_id' => $this->tenant, 'amount' => 200, 'payment_date' => now(), 'payment_method' => 'cash']);
        $this->assertSame(-300.0, $this->balance('2100', $s->id));
        $this->assertSame(-200.0, $this->balance('1100'));

        $p->update(['amount' => 250]);
        $p->update(['notes' => 'x']); // لا تغيير مالي
        $this->assertSame(-250.0, $this->balance('2100', $s->id));

        $p->delete();
        $this->assertSame(-500.0, $this->balance('2100', $s->id));
        $this->assertSame(0.0, $this->balance('1100'));
    }

    #[Test]
    public function issue_to_project_posts_cost_with_project_cost_center_and_reversal_cancels(): void
    {
        $item = $this->item(50);
        app(WarehouseService::class)->addStock($item, 10, $this->wh->id);
        $client = $this->client();
        $project = Project::create(['tenant_id' => $this->tenant, 'client_id' => $client->id, 'name' => 'مشروع', 'code' => 'PRJ-S-1', 'start_date' => now()]);
        $center = CostCenter::idForProject($project->id);
        $this->assertNotNull($center);

        $movement = app(WarehouseService::class)->removeStock($item->fresh(), 4, $this->wh->id, '', $client->id);
        $this->assertSame(200.0, $this->balance('5400'));
        $this->assertSame(-200.0, $this->balance('1400'));
        $this->assertSame($center, (int) JournalEntryLine::where('account_id', ChartOfAccount::where('account_code', '5400')->value('id'))->value('cost_center_id'));

        app(InventoryPostingService::class)->reverseIssue($movement);
        $this->assertSame(0.0, $this->balance('5400'));
    }

    #[Test]
    public function issue_without_project_has_no_cost_center(): void
    {
        $item = $this->item(50);
        app(WarehouseService::class)->addStock($item, 10, $this->wh->id);
        app(WarehouseService::class)->removeStock($item->fresh(), 2, $this->wh->id, '', $this->client()->id);

        $this->assertSame(100.0, $this->balance('5400'));
        $this->assertNull(JournalEntryLine::where('account_id', ChartOfAccount::where('account_code', '5400')->value('id'))->value('cost_center_id'));
    }

    #[Test]
    public function aging_shows_outstanding_per_supplier_and_bucket(): void
    {
        $this->item(10);
        $a = $this->supplier('مورد أ');
        $b = $this->supplier('مورد ب');
        $this->receive($a, 10, now()->subDays(70)); // 100 قديم
        $this->receive($a, 20, now()->subDays(5));  // 200 حالي
        $this->receive($b, 30, now()->subDays(40)); // 300 بين 31 و60
        $a->payments()->create(['tenant_id' => $this->tenant, 'amount' => 150, 'payment_date' => now(), 'payment_method' => 'cash']); // يسدد الأقدم أولاً: 100 ثم 50

        $report = app(ReportService::class)->getAccountsPayableAging(now());
        $this->assertSame(150.0, (float) $report['totals']['current']);
        $this->assertSame(300.0, (float) $report['totals']['31_60']);
        $this->assertSame(0.0, (float) $report['totals']['61_90']);
        $this->assertSame(0.0, (float) $report['totals']['over_90']);
        $this->assertSame(450.0, (float) $report['grand_total']);

        $balances = app(InventoryPostingService::class)->supplierBalances();
        $this->assertSame(150.0, $balances[$a->id]);
        $this->assertSame(300.0, $balances[$b->id]);
    }
}
