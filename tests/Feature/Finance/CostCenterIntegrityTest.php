<?php

namespace Tests\Feature\Finance;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Custody;
use App\Models\CustodyExpense;
use App\Models\Finance\Budget;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CostCenter;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\JournalEntryLine;
use App\Models\InventoryItem;
use App\Models\Project;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Finance\InventoryPostingService;
use App\Services\Finance\JournalEntryService;
use App\Services\Work\ProjectFromContractService;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** تكلفة المشروع تُحسب مرة واحدة على مركزه، ولا تخرج من الدفاتر إلا من مصدرها. */
class CostCenterIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private int $tenant;

    private User $admin;

    private Client $client;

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
        $this->client = Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل', 'email' => 'i@example.com', 'status' => 'active']);
    }

    private function openProject(string $number = 'C-1'): Project
    {
        $contract = Contract::create([
            'tenant_id' => $this->tenant, 'contract_number' => $number, 'subject' => 'عقد', 'title' => "تشطيب $number", 'client_id' => $this->client->id,
            'party_type' => 'client', 'party_id' => $this->client->id, 'type' => 'service', 'value' => 2500, 'currency' => 'EGP', 'status' => 'active', 'execution_type' => 'cost_plus',
        ]);

        return app(ProjectFromContractService::class)->create($contract, $this->admin->id);
    }

    private function account(string $code): int
    {
        return (int) ChartOfAccount::where('account_code', $code)->value('id');
    }

    private function expense(array $data = []): Expense
    {
        return Expense::create($data + [
            'tenant_id' => $this->tenant, 'amount' => 100, 'expense_number' => uniqid('E-'), 'description' => 'مصروف', 'category' => 'other',
            'expense_date' => now(), 'status' => 'approved', 'payment_method' => 'cash', 'created_by' => $this->admin->id, 'requested_by' => $this->admin->id,
        ]);
    }

    private function entry(string $type, int $id): JournalEntry
    {
        return app(JournalEntryService::class)->liveEntries($type, $id)->sole();
    }

    public function test_project_expense_is_forced_on_the_project_center_and_refuses_accounts_without_centers(): void
    {
        $project = $this->openProject();
        $other = CostCenter::create(['tenant_id' => $this->tenant, 'code' => 'G1', 'name' => 'إدارة', 'is_active' => true]);
        $expense = $this->expense(['project_id' => $project->id, 'cost_center_id' => $other->id]);
        $this->assertSame(CostCenter::idForProject($project->id), (int) $expense->cost_center_id);

        ChartOfAccount::whereKey($this->account('5200'))->update(['cost_center_policy' => 'not_accepted']);
        $payload = ['category' => 'other', 'description' => 'مصروف', 'amount' => 10, 'currency' => 'EGP', 'expense_date' => now()->toDateString(),
            'status' => 'draft', 'account_id' => $this->account('5200'), 'project_id' => $project->id];
        $this->post(route('finance.expenses.store'), $payload)->assertSessionHasErrors('account_id');
        $this->post(route('finance.expenses.store'), ['project_id' => null] + $payload)->assertSessionHasNoErrors();
    }

    public function test_auto_entry_of_an_active_document_cannot_be_reversed_from_the_journal(): void
    {
        $expense = $this->expense();
        $entry = $this->entry('expense', $expense->id);

        $this->post(route('finance.journal-entries.reverse', $entry), ['reason' => 'خطأ'])->assertSessionHasErrors('reverse');
        $this->assertSame(0, JournalEntry::where('reference_type', 'journal_entry_reversal')->count());
    }

    public function test_adjustment_keeps_the_movement_center(): void
    {
        $center = CostCenter::create(['tenant_id' => $this->tenant, 'code' => 'G1', 'name' => 'إدارة', 'is_active' => true]);
        $warehouse = Warehouse::create(['tenant_id' => $this->tenant, 'name' => 'مخزن', 'code' => 'W1', 'is_active' => true]);
        $item = InventoryItem::create(['name' => 'خشب', 'unit' => 'لوح', 'quantity' => 50, 'purchase_price' => 10, 'warehouse_id' => $warehouse->id]);
        $movement = (new StockMovement)->forceFill(['id' => 999, 'tenant_id' => $this->tenant, 'quantity' => -2, 'cost_center_id' => $center->id]);

        app(InventoryPostingService::class)->postAdjustment($movement, $item);

        $line = JournalEntryLine::where('journal_entry_id', $this->entry('stock_adjustment', 999)->id)->where('account_id', $this->account('5600'))->sole();
        $this->assertSame($center->id, (int) $line->cost_center_id);
    }

    public function test_collection_needs_a_project_when_the_client_has_more_than_one(): void
    {
        $first = $this->openProject('C-1');
        $this->openProject('C-2');
        $payment = ['client_id' => $this->client->id, 'client_name' => 'عميل', 'amount' => 100, 'currency' => 'EGP', 'payment_method' => 'cash',
            'payment_date' => now()->toDateString(), 'status' => 'completed'];

        $this->post(route('finance.payments.store'), $payment)->assertSessionHasErrors('cost_center_id');
        $this->post(route('finance.payments.store'), ['is_advance' => true] + $payment)->assertSessionHasNoErrors();
        $this->post(route('finance.payments.store'), ['cost_center_id' => CostCenter::idForProject($first->id)] + $payment)->assertSessionHasNoErrors();
    }

    public function test_approved_custody_expense_is_voided_from_the_custody(): void
    {
        $journal = app(JournalEntryService::class);
        $custody = Custody::create(['employee_id' => $this->admin->id, 'amount' => 500, 'status' => Custody::STATUS_APPROVED, 'given_at' => now(), 'created_by' => $this->admin->id]);
        $journal->postEntry($journal->createFromCustody($custody->fresh()), $this->admin->id);
        $this->post(route('custodies.add-expense', $custody), ['type' => 'expenses', 'expense_category' => 'other', 'amount' => 70, 'description' => 'بند', 'expense_date' => now()->toDateString(), 'payment_method' => 'cash'])->assertSessionHasNoErrors();
        $row = CustodyExpense::sole();
        $this->post(route('custodies.expenses.approve', [$custody, $row]))->assertSessionHasNoErrors();
        $this->assertEquals(70, $custody->fresh()->total_expenses);
        $entry = $this->entry(CustodyExpense::class, $row->id);
        $this->post(route('finance.journal-entries.reverse', $entry), ['reason' => 'خطأ'])->assertSessionHasErrors('reverse');

        $this->post(route('custodies.expenses.void', [$custody, $row]))->assertSessionHasNoErrors();

        $this->assertSame(['rejected', null], [$row->fresh()->status, $row->fresh()->journal_entry_id]);
        $this->assertEquals(0, $custody->fresh()->total_expenses);
        $this->assertCount(0, $journal->liveEntries(CustodyExpense::class, $row->id));
    }

    public function test_edit_reverses_on_the_original_date_and_cancel_reverses_today(): void
    {
        $date = now()->subMonths(2)->toDateString();
        $expense = $this->expense(['expense_date' => $date]);

        $expense->update(['amount' => 120]);
        $reversal = JournalEntry::where('reference_type', 'journal_entry_reversal')->sole();
        $this->assertSame($date, $reversal->entry_date->toDateString());

        $expense->update(['status' => 'rejected']);
        $latest = JournalEntry::where('reference_type', 'journal_entry_reversal')->orderByDesc('id')->first();
        $this->assertSame(now()->toDateString(), $latest->entry_date->toDateString());
    }

    public function test_changing_the_project_of_a_sent_invoice_moves_its_entry(): void
    {
        $first = $this->openProject('C-1');
        $second = $this->openProject('C-2');
        $invoice = Invoice::create(['tenant_id' => $this->tenant, 'client_id' => $this->client->id, 'client_name' => 'عميل', 'invoice_number' => 'INV-1', 'project_id' => $first->id,
            'subtotal' => 300, 'total' => 300, 'currency' => 'EGP', 'status' => 'sent', 'invoice_date' => now()]);
        $revenue = fn () => JournalEntryLine::where('journal_entry_id', $this->entry('invoice', $invoice->id)->id)->where('credit_amount', '>', 0)->value('cost_center_id');
        $this->assertEquals(CostCenter::idForProject($first->id), $revenue());

        $invoice->update(['project_id' => $second->id]);

        $this->assertEquals(CostCenter::idForProject($second->id), $revenue());

        $invoice->update(['cost_center_id' => CostCenter::idForProject($first->id)]);
        $this->get(route('finance.invoices.edit', $invoice))->assertInertia(fn ($page) => $page->where('invoice.cost_center_id', CostCenter::idForProject($first->id)));

        $note = \App\Models\Finance\CreditNote::create(['tenant_id' => $this->tenant, 'invoice_id' => $invoice->id, 'client_id' => $this->client->id, 'client_name' => 'عميل', 'invoice_number' => $invoice->invoice_number, 'credit_note_number' => 'CN-1',
            'amount' => 50, 'reason' => 'خصم', 'issue_date' => now(), 'status' => 'draft', 'created_by' => $this->admin->id]);
        $entry = app(JournalEntryService::class)->createFromCreditNote($note);
        $this->assertEquals(CostCenter::idForProject($first->id), $entry->lines()->where('debit_amount', '>', 0)->value('cost_center_id'));
    }

    public function test_a_settled_custody_shows_nothing_remaining(): void
    {
        $custody = Custody::create(['employee_id' => $this->admin->id, 'amount' => 500, 'status' => Custody::STATUS_APPROVED, 'given_at' => now(), 'created_by' => $this->admin->id]);
        $this->assertEquals(500, $custody->fresh()->remaining_amount);
        $custody->update(['status' => Custody::STATUS_SETTLED]);
        $this->assertEquals(0, $custody->fresh()->remaining_amount);
        $this->get(route('custodies.reports.employee-file.show', $this->admin))->assertInertia(fn ($page) => $page->where('summary.total_remaining', 0));
    }

    public function test_budgets_follow_the_branch(): void
    {
        $branches = collect([1, 2])->map(fn ($n) => Branch::create(['tenant_id' => $this->tenant, 'name' => "فرع $n", 'code' => "B$n", 'is_active' => true]));
        $budgets = $branches->map(function (Branch $branch, int $i) {
            $project = Project::create(['tenant_id' => $this->tenant, 'name' => "مشروع $i", 'code' => "PB-$i", 'start_date' => now(), 'client_id' => $this->client->id, 'branch_id' => $branch->id]);

            return Budget::create(['tenant_id' => $this->tenant, 'type' => 'project', 'year' => now()->year, 'project_id' => $project->id, 'amount' => 1000]);
        });
        Budget::create(['tenant_id' => $this->tenant, 'type' => 'stores', 'year' => now()->year, 'amount' => 1000]);

        $this->get(route('finance.budgets.index'))->assertOk()->assertInertia(fn ($page) => $page->has('rows', 3));
        $this->get(route('finance.budgets.index', ['branch_id' => $branches[0]->id]))->assertOk()->assertInertia(fn ($page) => $page->has('rows', 2));

        $locked = User::createTrusted([
            'name' => 'محاسب', 'email' => 'b@test.local', 'password' => bcrypt('x'), 'role' => 'employee', 'status' => 'active',
            'tenant_id' => $this->tenant, 'email_verified_at' => now(), 'permissions' => ['finance.dashboard.view', 'finance.budgets.view'],
        ]);
        $locked->update(['branch_id' => $branches[0]->id]);
        $this->actingAs($locked->fresh(), 'web');

        $this->get(route('finance.budgets.index'))->assertOk()->assertInertia(fn ($page) => $page->has('rows', 1)->where('rows.0.id', $budgets[0]->id));
        $this->get(route('finance.budgets.show', $budgets[1]))->assertNotFound();
    }
}
