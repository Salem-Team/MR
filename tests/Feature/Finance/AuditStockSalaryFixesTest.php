<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\ClientMaterial;
use App\Models\Custody;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CostCenter;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\JournalEntryLine;
use App\Models\InventoryItem;
use App\Models\Project;
use App\Models\Salary;
use App\Models\SalaryAdvanceRequest;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Finance\JournalEntryService;
use App\Services\Finance\ReportService;
use App\Services\Inventory\DamageRecordService;
use App\Services\Inventory\SupplyOrderReceiving;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** انحدارات تدقيق السلف والمخزون ودفعات الموردين وتكلفة المشروع. */
class AuditStockSalaryFixesTest extends TestCase
{
    use RefreshDatabase;

    private int $tenant;

    private User $admin;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->seed([RolesAndPermissionsSeeder::class, ChartOfAccountsSeeder::class]);
        \Illuminate\Support\Facades\Cache::forget('app_permission_slugs');
        $this->tenant = (int) \App\Models\Tenant::query()->value('id');
        ChartOfAccount::query()->withoutGlobalScopes()->update(['tenant_id' => $this->tenant]);
        $this->admin = User::factory()->create(['role' => 'superadmin', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $this->admin->syncRoles([\App\Models\Role::where('slug', 'superadmin')->value('id')]);
        $this->actingAs($this->admin, 'web');
        FiscalPeriod::query()->withoutGlobalScopes()->delete();
        FiscalPeriod::create([
            'tenant_id' => $this->tenant, 'period_name' => 'سنة', 'start_date' => now()->subYear(),
            'end_date' => now()->endOfYear()->addYear(), 'fiscal_year' => now()->year, 'period_number' => 1, 'status' => 'Open',
        ]);
        $this->warehouse = Warehouse::create(['tenant_id' => $this->tenant, 'name' => 'المخزن الرئيسي', 'code' => 'W'.uniqid(), 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Client::$skipJourneyStart = false;
        parent::tearDown();
    }

    /** رصيد الحساب (مدين − دائن) من القيود المرحّلة. */
    private function balance(string $code): float
    {
        return round((float) JournalEntryLine::query()
            ->whereIn('account_id', ChartOfAccount::where('account_code', 'like', $code.'%')->pluck('id'))
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))
            ->sum(\DB::raw('debit_amount - credit_amount')), 2);
    }

    private function client(): Client
    {
        return Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل', 'phone' => '01000000000', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
    }

    private function project(Client $client): Project
    {
        return Project::create(['tenant_id' => $this->tenant, 'client_id' => $client->id, 'name' => 'مشروع', 'code' => uniqid('P'), 'start_date' => now()]);
    }

    private function item(float $price = 10, int $qty = 0): InventoryItem
    {
        return InventoryItem::create(['name' => 'خشب', 'unit' => 'لوح', 'quantity' => $qty, 'purchase_price' => $price, 'warehouse_id' => $this->warehouse->id]);
    }

    private function supplier(): Supplier
    {
        return Supplier::create(['name' => 'مورد', 'tenant_id' => $this->tenant]);
    }

    public function test_paying_salary_repays_advance_once_and_clears_1300(): void
    {
        $user = User::factory()->create(['tenant_id' => $this->tenant]);
        $advance = SalaryAdvanceRequest::create([
            'user_id' => $user->id, 'amount' => 500, 'monthly_deduction' => 500, 'remaining_balance' => 500,
            'status' => 'disbursed', 'reason' => 'سلفة', 'repayment_type' => 'installments', 'installment_months' => 1,
        ]);
        $salary = Salary::create([
            'user_id' => $user->id, 'year' => (int) now()->year, 'month' => (int) now()->month, 'status' => 'approved',
            'base_salary' => 500, 'net_salary' => 0, 'breakdown' => [['key' => 'deduction_advance', 'value' => 500, 'type' => 'deduction']],
        ]);
        // صافي صفر: الراتب كله يقفل السلفة بلا سطر نقدية
        \DB::table('salaries')->where('id', $salary->id)->update(['net_salary' => 0, 'deductions' => 0]);

        $this->post(route('hr.salaries.mark-as-paid', $salary->id), ['payment_method' => 'cash'])->assertSessionHasNoErrors();

        $this->assertEquals(0, $advance->fresh()->remaining_balance);
        $this->assertSame('repaid', $advance->fresh()->status);
        $this->assertEquals(-500, $this->balance('1300'));
        $this->assertEquals(500, $this->balance('5100'));
        $entry = JournalEntry::where('reference_type', 'salary')->where('reference_id', $salary->id)->sole();
        $this->assertCount(2, $entry->lines);
    }

    public function test_supplier_payment_above_due_is_rejected(): void
    {
        $supplier = $this->supplier();
        $this->post(route('finance.supplier-payments.store', $supplier), [
            'amount' => 100, 'payment_date' => now()->toDateString(), 'payment_method' => 'cash',
        ])->assertSessionHasErrors('amount');
        $this->assertSame(0, $supplier->payments()->count());
    }

    public function test_project_cost_counts_cost_center_only_expense_and_matches_profitability(): void
    {
        $this->fundCash();
        $project = $this->project($this->client());
        $center = CostCenter::idForProject($project->id);
        foreach ([['project_id' => $project->id, 'amount' => 100], ['cost_center_id' => $center, 'amount' => 50], ['project_id' => $project->id, 'cost_center_id' => $center, 'amount' => 25]] as $i => $row) {
            Expense::create($row + [
                'tenant_id' => $this->tenant, 'expense_number' => "EXP-T-{$i}", 'title' => 'مصروف', 'description' => 'مصروف', 'category' => 'other',
                'expense_date' => now(), 'status' => 'approved', 'payment_method' => 'cash', 'created_by' => $this->admin->id, 'requested_by' => $this->admin->id,
            ]);
        }

        $reports = app(ReportService::class);
        $this->assertEquals(175, $reports->projectCostTotals()->get($project->id));
        $row = collect($reports->getProjectProfitability(null, now()->startOfYear(), now()->endOfYear(), $project->id)['projects'])->first();
        $this->assertEquals(175, $row['direct_expenses']);
    }

    public function test_issue_to_second_project_of_a_client_gets_its_cost_center(): void
    {
        $client = $this->client();
        $this->project($client);
        $second = $this->project($client);
        $item = $this->item(10, 5);

        $this->post(route('warehouses.movements.store'), ['item_id' => $item->id, 'type' => 'out', 'quantity' => 2, 'client_id' => $client->id, 'project_id' => $second->id])
            ->assertSessionHasNoErrors();

        $line = JournalEntryLine::whereHas('journalEntry', fn ($q) => $q->where('reference_type', 'stock_issue'))->where('debit_amount', '>', 0)->sole();
        $this->assertSame(CostCenter::idForProject($second->id), (int) $line->cost_center_id);
    }

    public function test_custody_expense_with_project_gets_cost_center(): void
    {
        $this->fundCash();
        $project = $this->project($this->client());
        $custody = Custody::create([
            'employee_id' => $this->admin->id, 'amount' => 1000, 'status' => Custody::STATUS_APPROVED,
            'given_at' => now(), 'created_by' => $this->admin->id,
        ]);
        $journal = app(JournalEntryService::class);
        $journal->postEntry($journal->createFromCustody($custody->fresh()), $this->admin->id);

        $this->post(route('custodies.add-expense', $custody), [
            'type' => 'expenses', 'expense_category' => 'other', 'amount' => 30, 'description' => 'نقل',
            'expense_date' => now()->toDateString(), 'payment_method' => 'cash', 'project_id' => $project->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame(CostCenter::idForProject($project->id), (int) $custody->expenses()->sole()->cost_center_id);
    }

    public function test_damage_and_stock_adjust_post_journal_entries(): void
    {
        $item = $this->item(10, 10);
        app(DamageRecordService::class)->recordDamage($item, 2, \App\Models\DamageRecord::REASON_DAMAGE);
        $this->assertEquals(20, $this->balance('5600'));
        $this->assertEquals(-20, $this->balance('1400'));

        $this->post(route('inventory.items.adjust-stock', $item), ['mode' => 'add', 'quantity' => 3, 'reason' => 'زيادة'])->assertSessionHasNoErrors();
        $this->assertEquals(-10, $this->balance('5600'));
        $this->assertEquals(10, $this->balance('1400'));
    }

    public function test_manual_receipt_updates_weighted_average_cost(): void
    {
        $item = $this->item(10, 10);
        $this->post(route('warehouses.movements.store'), ['item_id' => $item->id, 'type' => 'in', 'quantity' => 10, 'supplier_id' => $this->supplier()->id, 'unit_price' => 20])
            ->assertSessionHasNoErrors();
        $this->assertEquals(15, $item->fresh()->purchase_price);
    }

    public function test_fractional_supply_quantity_is_rejected_not_rounded_up(): void
    {
        $client = $this->client();
        $order = SupplyOrder::create(['client_id' => $client->id, 'number' => 'PO-1', 'supplier_id' => $this->supplier()->id, 'status' => 'ordered', 'requested_by' => $this->admin->id, 'requested_at' => now()]);
        ClientMaterial::create(['client_id' => $client->id, 'supply_order_id' => $order->id, 'name' => 'خشب', 'quantity' => 10.4, 'unit' => 'لوح', 'availability' => 'unavailable', 'available_qty' => 0]);

        try {
            app(SupplyOrderReceiving::class)->receive($order);
            $this->fail('expected validation error');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
        $this->assertSame(0, InventoryItem::where('name', 'خشب')->sum('quantity') + 0);
    }

    public function test_approved_supplier_expense_without_payment_method_saves(): void
    {
        $expense = Expense::create([
            'tenant_id' => $this->tenant, 'expense_number' => 'EXP-T-9', 'title' => 'توريد', 'description' => 'توريد', 'category' => 'other', 'amount' => 40,
            'expense_date' => now(), 'status' => 'approved', 'payment_method' => null, 'supplier_id' => $this->supplier()->id,
            'created_by' => $this->admin->id, 'requested_by' => $this->admin->id,
        ]);
        $this->assertSame('cash', $expense->fresh()->payment_method);
    }
}
