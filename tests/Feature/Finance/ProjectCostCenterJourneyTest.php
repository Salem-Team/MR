<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\Contract;
use App\Models\Custody;
use App\Models\CustodyExpense;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CostCenter;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\JournalEntryLine;
use App\Models\Finance\PettyCash;
use App\Models\Finance\ProgressClaim;
use App\Models\InventoryItem;
use App\Models\Project;
use App\Models\ProjectBoq;
use App\Models\Salary;
use App\Models\Supplier;
use App\Models\Timesheet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Finance\JournalEntryService;
use App\Services\Finance\ReportService;
use App\Services\Inventory\DamageRecordService;
use App\Services\Work\ProjectFromContractService;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** مشروع واحد يمر على كل الموديولات: الحصر والتسعير ثم المخزون والحسابات والموارد البشرية، وكل مبلغ في مركز تكلفته. */
class ProjectCostCenterJourneyTest extends TestCase
{
    use RefreshDatabase;

    private int $tenant;

    private User $admin;

    private Client $client;

    private InventoryItem $item;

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
            'end_date' => now()->addYear(), 'fiscal_year' => now()->year, 'period_number' => 1, 'status' => 'Open',
        ]);
        $this->fundCash();
        $this->client = Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل', 'email' => 'j@example.com', 'status' => 'active']);
        $warehouse = Warehouse::create(['tenant_id' => $this->tenant, 'name' => 'مخزن', 'code' => 'W1', 'is_active' => true]);
        $this->item = InventoryItem::create(['name' => 'خشب', 'unit' => 'لوح', 'quantity' => 50, 'purchase_price' => 10, 'warehouse_id' => $warehouse->id]);
    }

    private function boq(float $price = 100): void
    {
        $boq = $this->client->boq()->create(['tenant_id' => $this->tenant, 'number' => 'BOQ-1', 'issued_at' => now(), 'status' => 'issued', 'admin_pct' => 0, 'vat_pct' => 0, 'discount' => 0]);
        $boq->items()->create(['group_no' => 1, 'group_name' => 'هدم', 'description' => 'هدم', 'unit' => 'م2', 'qty' => 20, 'unit_price' => $price, 'sort' => 0]);
    }

    private function openProject(string $number = 'C-1'): Project
    {
        $contract = Contract::create([
            'tenant_id' => $this->tenant, 'contract_number' => $number, 'subject' => 'عقد', 'title' => 'تشطيب', 'client_id' => $this->client->id,
            'party_type' => 'client', 'party_id' => $this->client->id, 'type' => 'service', 'value' => 2500, 'currency' => 'EGP', 'status' => 'active', 'execution_type' => 'cost_plus',
        ]);

        return app(ProjectFromContractService::class)->create($contract, $this->admin->id);
    }

    private function issue(int $qty, ?int $projectId = null): void
    {
        $this->post(route('warehouses.movements.store'), ['item_id' => $this->item->id, 'type' => 'out', 'quantity' => $qty, 'client_id' => $this->client->id, 'project_id' => $projectId])
            ->assertSessionHasNoErrors();
    }

    public function test_every_module_lands_on_the_project_center_against_the_priced_boq(): void
    {
        $this->boq();
        // خامة صُرفت وفاتورة صدرت للعميل قبل فتح المشروع
        $this->issue(1);
        $early = Invoice::create(['tenant_id' => $this->tenant, 'client_id' => $this->client->id, 'client_name' => 'عميل', 'invoice_number' => 'INV-E', 'subtotal' => 300, 'total' => 300, 'currency' => 'EGP', 'status' => 'sent', 'invoice_date' => now()]);
        $journal = app(JournalEntryService::class);
        if (! JournalEntry::where('reference_type', 'invoice')->where('reference_id', $early->id)->exists()) {
            $journal->postEntry($journal->createFromInvoice($early), $this->admin->id);
        }

        $project = $this->openProject();
        $center = CostCenter::idForProject($project->id);
        $this->assertEquals(2000, ProjectBoq::where('project_id', $project->id)->sole()->total);

        // المخزون: صرف وتالف
        $this->issue(2, $project->id);
        app(DamageRecordService::class)->recordDamage($this->item->fresh(), 1, \App\Models\DamageRecord::REASON_DAMAGE, null, $this->item->warehouse_id, false, $project->id);

        // الحسابات
        Expense::create(['tenant_id' => $this->tenant, 'project_id' => $project->id, 'amount' => 100, 'expense_number' => 'E-1', 'description' => 'مصروف', 'category' => 'other', 'expense_date' => now(), 'status' => 'approved', 'payment_method' => 'cash', 'created_by' => $this->admin->id, 'requested_by' => $this->admin->id]);
        $this->post(route('finance.petty-cash.store'), ['expense_date' => now()->toDateString(), 'description' => 'نثرية', 'amount' => 50, 'currency' => 'EGP', 'employee_name' => 'موظف', 'payment_method' => 'cash', 'project_id' => $project->id])->assertSessionHasNoErrors();
        $petty = PettyCash::sole();
        $this->post(route('finance.petty-cash.approve', $petty))->assertSessionHasNoErrors();
        $this->post(route('finance.petty-cash.reimburse', $petty))->assertSessionHasNoErrors();

        $custody = Custody::create(['employee_id' => $this->admin->id, 'amount' => 500, 'status' => Custody::STATUS_APPROVED, 'given_at' => now(), 'created_by' => $this->admin->id]);
        $journal->postEntry($journal->createFromCustody($custody->fresh()), $this->admin->id);
        $this->post(route('custodies.add-expense', $custody), ['type' => 'expenses', 'expense_category' => 'other', 'amount' => 70, 'description' => 'بند', 'expense_date' => now()->toDateString(), 'payment_method' => 'cash', 'cost_center_id' => $center])->assertSessionHasNoErrors();
        $this->post(route('custodies.expenses.approve', [$custody, CustodyExpense::sole()]))->assertSessionHasNoErrors();

        $contractor = Supplier::create(['tenant_id' => $this->tenant, 'name' => 'مقاول', 'kind' => 'subcontractor']);
        $this->post(route('finance.supplier-invoices.store'), ['supplier_id' => $contractor->id, 'invoice_number' => 'A1', 'invoice_date' => now()->toDateString(), 'due_date' => now()->toDateString(), 'project_id' => $project->id,
            'account_id' => ChartOfAccount::where('account_code', '5200')->value('id'), 'subtotal' => 200, 'tax_amount' => 28])->assertSessionHasNoErrors();
        $this->post(route('finance.subcontractor-claims.store'), ['project_id' => $project->id, 'supplier_id' => $contractor->id, 'claim_date' => now()->toDateString(), 'due_date' => now()->toDateString(),
            'items' => [['description' => 'بياض', 'unit' => 'م2', 'contract_quantity' => 100, 'previous_quantity' => 0, 'quantity' => 4, 'unit_price' => 100]],
            'retention_percent' => 5, 'tax_percent' => 14, 'withholding_percent' => 1, 'advance_deduction' => 0, 'other_deductions' => 0])->assertSessionHasNoErrors();
        $claim = ProgressClaim::sole();
        $this->post(route('finance.progress-claims.submit', $claim))->assertSessionHasNoErrors();
        $this->post(route('finance.progress-claims.approve', $claim))->assertSessionHasNoErrors();

        // الموارد البشرية: 4 ساعات على المشروع من ساعات الشهر القياسية، بسعر ساعة 75
        $worker = User::factory()->create(['status' => 'active', 'tenant_id' => $this->tenant]);
        foreach ([$project->id, null] as $id) {
            Timesheet::create(['tenant_id' => $this->tenant, 'user_id' => $worker->id, 'project_id' => $id, 'date' => now()->toDateString(), 'start_time' => '08:00', 'hours' => 4, 'status' => 'approved']);
        }
        Salary::create(['tenant_id' => $this->tenant, 'user_id' => $worker->id, 'year' => now()->year, 'month' => now()->month, 'base_salary' => 75 * 8 * collect(\Carbon\CarbonPeriod::create(now()->startOfMonth(), now()->endOfMonth()))->reject(fn ($d) => $d->isFriday() || $d->isSaturday())->count(), 'status' => 'paid', 'payment_date' => now(), 'processed_by' => $this->admin->id]);

        $expected = ['expenses' => 100, 'materials' => 40, 'supplier_invoices' => 200, 'claims' => 400, 'salaries' => 300, 'petty_cash' => 50, 'custody' => 70, 'trips' => 0, 'manual' => 0];
        $actual = array_sum($expected);
        $this->get(route('work.projects.show', $project))->assertInertia(fn ($p) => $p
            ->where('costs.sources', fn ($s) => collect($s)->pluck('amount', 'key')->map(fn ($v) => (int) $v)->sortKeys()->all() === collect($expected)->sortKeys()->all())
            ->where('costs.actual', $actual)->where('costs.boq', 2000)->where('costs.boq_remaining', 2000 - $actual));

        // نفس الرقم في دفتر المركز، وإيراد ما قبل المشروع عليه
        $ledger = fn (string $type) => (float) JournalEntryLine::where('cost_center_id', $center)->whereHas('account', fn ($q) => $q->where('account_type', $type))
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))->selectRaw('SUM(debit_amount - credit_amount) as t')->value('t');
        $this->assertEquals($actual, $ledger('expenses'));
        $this->assertEquals(-300, $ledger('revenue'));
    }

    public function test_earlier_client_costs_are_never_guessed_when_a_second_project_opens(): void
    {
        $first = $this->openProject();
        $this->boq();
        $second = $this->openProject('C-2');
        // العميل بمشروعين: لا المقايسة تُنسب تلقائياً ولا الصرف بلا مشروع
        $this->issue(1);

        $this->assertSame(0, ProjectBoq::count());
        $totals = app(ReportService::class)->projectCostTotals();
        $this->assertEquals([0, 0], [$totals->get($first->id, 0), $totals->get($second->id, 0)]);
    }

    public function test_an_unpriced_survey_is_not_frozen_and_a_reversed_issue_stays_off_the_project(): void
    {
        $this->boq(0);
        $this->issue(3);
        $entry = JournalEntry::where('reference_type', 'stock_issue')->sole();
        app(JournalEntryService::class)->reversePosted($entry, $this->admin->id);

        $project = $this->openProject();

        $this->assertSame(0, ProjectBoq::count());
        $this->assertEquals(0, app(ReportService::class)->projectCostTotals()->get($project->id, 0));
    }
}
