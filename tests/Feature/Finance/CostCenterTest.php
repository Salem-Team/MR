<?php

namespace Tests\Feature\Finance;

use App\Models\Custody;
use App\Models\CustodyExpense;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CostCenter;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\JournalEntryLine;
use App\Models\Project;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Finance\JournalEntryService;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CostCenterTest extends TestCase
{
    private int $tenant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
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
            'tenant_id' => $this->tenant, 'period_name' => 'الحالية', 'start_date' => now()->startOfMonth(),
            'end_date' => now()->endOfMonth(), 'fiscal_year' => now()->year, 'period_number' => now()->month, 'status' => 'Open',
        ]);
    }

    private function project(string $name = 'برج النيل'): Project
    {
        return Project::create(['tenant_id' => $this->tenant, 'name' => $name, 'code' => 'PRJ-T-1', 'start_date' => now()]);
    }

    private function general(string $code = 'ADM'): CostCenter
    {
        return CostCenter::create(['code' => $code, 'name' => 'الإدارة '.$code]);
    }

    /** @return array<int, int|null> */
    private function lineCenters(string $referenceType, int $id): array
    {
        return JournalEntry::where('reference_type', $referenceType)->where('reference_id', $id)
            ->firstOrFail()->lines->pluck('cost_center_id')->all();
    }

    #[Test]
    public function project_gets_a_cost_center_that_follows_its_name(): void
    {
        $project = $this->project();
        $center = CostCenter::where('project_id', $project->id)->firstOrFail();
        $this->assertSame('برج النيل', $center->name);
        $this->assertSame($this->tenant, (int) $center->tenant_id);

        $project->update(['name' => 'برج النيل 2']);
        $this->assertSame('برج النيل 2', $center->fresh()->name);
        $this->assertSame(1, CostCenter::where('project_id', $project->id)->count());
    }

    #[Test]
    public function approved_expense_and_issued_invoice_carry_the_project_center_and_reversal_keeps_it(): void
    {
        $project = $this->project();
        $center = CostCenter::idForProject($project->id);

        $expense = Expense::create([
            'tenant_id' => $this->tenant, 'category' => 'operating', 'description' => 'أسمنت', 'amount' => 300,
            'currency' => 'EGP', 'expense_date' => now(), 'status' => 'pending', 'project_id' => $project->id,
            'payment_method' => 'cash', 'created_by' => $this->admin->id,
        ]);
        $expense->update(['status' => 'approved']);
        $this->assertSame([$center, $center], $this->lineCenters('expense', $expense->id));

        $invoice = Invoice::create([
            'tenant_id' => $this->tenant, 'client_name' => 'ع', 'items' => [], 'subtotal' => 1000, 'total' => 1000,
            'invoice_date' => now(), 'due_date' => now()->addWeek(), 'status' => 'draft', 'project_id' => $project->id,
            'created_by' => $this->admin->id,
        ]);
        $invoice->update(['status' => 'sent']);
        $this->assertSame([$center, $center], $this->lineCenters('invoice', $invoice->id));

        $reversal = JournalEntry::where('reference_type', 'expense')->firstOrFail()->reverse($this->admin->id);
        $this->assertSame([$center, $center], $reversal->lines()->pluck('cost_center_id')->all());

        $this->get('/finance/reports/cost-centers?center='.$center)->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Finance/Reports/CostCenters', false)
                ->where('rows.0.revenue', fn ($v) => (float) $v === 1000.0)
                // القيد العكسي يلغي المصروف إن رُحّل، وإلا يبقى الأصل
                ->has('rows', 1)
                ->has('details'));
    }

    #[Test]
    public function custody_settlement_splits_expenses_by_center(): void
    {
        $own = $this->general('A');
        $other = $this->general('B');
        $custody = Custody::create([
            'tenant_id' => $this->tenant, 'employee_id' => $this->admin->id, 'amount' => 500,
            'status' => Custody::STATUS_APPROVED, 'given_at' => now(), 'created_by' => $this->admin->id,
            'cost_center_id' => $own->id,
        ]);
        foreach ([[120, null], [80, $other->id]] as [$amount, $centerId]) {
            CustodyExpense::create([
                'custody_id' => $custody->id, 'type' => 'expenses', 'expense_category' => 'other', 'amount' => $amount,
                'description' => 'بند', 'expense_date' => now(), 'created_by' => $this->admin->id, 'cost_center_id' => $centerId,
            ]);
        }
        $custody->updateTotalExpenses();

        $entry = app(JournalEntryService::class)->createCustodySettlementEntry($custody->fresh());
        $lines = $entry->lines()->orderBy('line_order')->get();

        $this->assertSame(
            [[$own->id, 120.0, 0.0], [$other->id, 80.0, 0.0], [$own->id, 0.0, 200.0]],
            $lines->map(fn ($l) => [$l->cost_center_id, (float) $l->debit_amount, (float) $l->credit_amount])->all()
        );
    }

    #[Test]
    public function manual_entry_report_totals_and_used_center_cannot_be_deleted(): void
    {
        $center = $this->general();
        $expense = ChartOfAccount::where('account_code', '5200')->value('id');
        $cash = ChartOfAccount::where('account_code', '1100')->value('id');

        $this->post('/finance/journal-entries', [
            'entry_date' => now()->toDateString(), 'description' => 'يدوي', 'narration' => null,
            'lines' => [
                ['account_id' => $expense, 'debit_amount' => 70, 'credit_amount' => 0, 'cost_center_id' => $center->id],
                ['account_id' => $expense, 'debit_amount' => 30, 'credit_amount' => 0, 'cost_center_id' => null],
                ['account_id' => $cash, 'debit_amount' => 0, 'credit_amount' => 100],
            ],
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, JournalEntryLine::where('cost_center_id', $center->id)->count());
        app(JournalEntryService::class)->postEntry(JournalEntry::latest('id')->firstOrFail(), $this->admin->id);

        $this->get('/finance/reports/cost-centers')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Finance/Reports/CostCenters', false)
                ->has('rows', 2)
                ->where('rows', fn ($rows) => collect($rows)->mapWithKeys(fn ($r) => [$r['key'] => (float) $r['expense']])->all()
                    == [(string) $center->id => 70.0, 'none' => 30.0]));

        $this->delete("/finance/cost-centers/{$center->id}")->assertSessionHasErrors('error');
        $this->assertDatabaseHas('cost_centers', ['id' => $center->id]);

        $unused = $this->general('X');
        $this->delete("/finance/cost-centers/{$unused->id}")->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('cost_centers', ['id' => $unused->id]);
    }

    #[Test]
    public function general_center_is_managed_from_the_page(): void
    {
        $this->get('/finance/cost-centers')->assertOk();
        $this->post('/finance/cost-centers', ['code' => 'ADM', 'name' => 'الإدارة', 'is_active' => true])->assertSessionHasNoErrors();
        $center = CostCenter::where('code', 'ADM')->firstOrFail();

        $this->put("/finance/cost-centers/{$center->id}", ['code' => 'ADM', 'name' => 'الإدارة العامة', 'is_active' => false])
            ->assertSessionHasNoErrors();
        $this->assertFalse($center->fresh()->is_active);
        $this->assertFalse(CostCenter::options()->contains('id', $center->id));
    }
}
