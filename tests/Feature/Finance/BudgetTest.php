<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\Finance\Budget;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CostCenter;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Invoice;
use App\Models\Permission;
use App\Models\Project;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Finance\AutoEntryService;
use App\Services\Finance\JournalEntryService;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BudgetTest extends TestCase
{
    private int $tenant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);
        Cache::forget('app_permission_slugs');
        $this->tenant = Tenant::query()->value('id');
        ChartOfAccount::query()->withoutGlobalScopes()->update(['tenant_id' => $this->tenant]);
        $this->admin = User::factory()->create(['role' => 'superadmin', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $this->admin->syncRoles([Role::where('slug', 'superadmin')->value('id')]);
        $this->actingAs($this->admin, 'web');
        FiscalPeriod::query()->withoutGlobalScopes()->delete();
        FiscalPeriod::create([
            'tenant_id' => $this->tenant, 'period_name' => 'السنة', 'start_date' => now()->startOfYear(),
            'end_date' => now()->endOfYear(), 'fiscal_year' => now()->year, 'period_number' => 1, 'status' => 'Open',
        ]);
    }

    private function account(string $code): int
    {
        return ChartOfAccount::where('account_code', $code)->value('id');
    }

    private function entry(string $debit, string $credit, float $amount, ?int $center = null, ?string $ref = null, ?\DateTimeInterface $date = null): \App\Models\Finance\JournalEntry
    {
        $service = app(JournalEntryService::class);
        $entry = $service->createEntry(
            ['entry_date' => $date ?? now(), 'description' => 'قيد', 'status' => 'draft', 'created_by' => $this->admin->id, 'reference_type' => $ref, 'reference_id' => $ref ? 1 : null],
            [
                ['account_id' => $this->account($debit), 'debit_amount' => $amount, 'credit_amount' => 0, 'line_order' => 1],
                ['account_id' => $this->account($credit), 'debit_amount' => 0, 'credit_amount' => $amount, 'line_order' => 2],
            ],
            $center,
        );
        $service->postEntry($entry, $this->admin->id);

        return $entry;
    }

    private function budget(array $data): Budget
    {
        return Budget::create($data + ['year' => now()->year, 'amount' => 1000]);
    }

    #[Test]
    public function actuals_come_from_posted_entries_for_each_budget_type(): void
    {
        $project = Project::create(['tenant_id' => $this->tenant, 'name' => 'برج', 'code' => 'PRJ-B-1', 'start_date' => now()]);
        $center = CostCenter::idForProject($project->id);

        $this->entry('5200', '1100', 300, $center);
        $this->entry('5200', '1100', 50);
        $this->entry('5100', '1100', 400);
        $this->entry('1100', '4100', 900, $center);
        $this->entry('1400', '2100', 700);
        $this->entry('5400', '1400', 120, $center, 'stock_issue');
        $reversed = $this->entry('5200', '1100', 80, $center);
        app(JournalEntryService::class)->reversePosted($reversed, $this->admin->id);

        $this->assertSame(420.0, $this->budget(['type' => 'project', 'project_id' => $project->id])->actual());
        $this->assertSame(300.0, $this->budget(['type' => 'project', 'project_id' => $project->id, 'account_id' => $this->account('5200')])->actual());
        $this->assertSame(350.0, $this->budget(['type' => 'expense', 'account_id' => $this->account('5200')])->actual());
        $this->assertSame(400.0, $this->budget(['type' => 'salaries'])->actual());
        $this->assertSame(900.0, $this->budget(['type' => 'sales'])->actual());
        $this->assertSame(700.0, $this->budget(['type' => 'stores'])->actual());

        $quarter = (int) ceil(now()->month / 3);
        $this->assertSame(400.0, $this->budget(['type' => 'salaries', 'quarter' => $quarter])->actual());
        $this->assertSame(0.0, $this->budget(['type' => 'salaries', 'quarter' => $quarter % 4 + 1])->actual());
    }

    #[Test]
    public function budget_is_saved_validated_and_compared_with_variance_reason(): void
    {
        $this->entry('5200', '1100', 1200);
        $data = ['type' => 'expense', 'year' => now()->year, 'quarter' => null, 'account_id' => $this->account('5200'), 'amount' => 1000];

        $this->post('/finance/budgets', ['type' => 'project', 'year' => now()->year, 'amount' => 5])->assertSessionHasErrors('project_id');
        $this->post('/finance/budgets', $data)->assertSessionHasNoErrors();
        $this->post('/finance/budgets', $data)->assertSessionHasErrors('amount');
        $id = Budget::query()->value('id');
        $this->put("/finance/budgets/{$id}", $data + ['variance_reason' => 'ارتفاع الأسعار'])->assertSessionHasNoErrors();

        $this->get('/finance/budgets')->assertOk()->assertInertia(fn (Assert $page) => $page->where('can.approve', true)
            ->component('Finance/Budgets/Index', false)
            ->where('rows.0.actual', 1200)
            ->where('rows.0.variance', 200)
            ->where('rows.0.adverse', true)
            ->where('rows.0.variance_reason', 'ارتفاع الأسعار'));
        $this->get("/finance/budgets/{$id}/edit")->assertOk();
        $this->delete("/finance/budgets/{$id}")->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('budgets', ['id' => $id]);
    }

    #[Test]
    public function drill_down_lines_add_up_to_the_actual(): void
    {
        $this->entry('5200', '1100', 300);
        $reversed = $this->entry('5200', '1100', 80);
        app(JournalEntryService::class)->reversePosted($reversed, $this->admin->id);
        $budget = $this->budget(['type' => 'expense', 'account_id' => $this->account('5200')]);

        $this->assertSame($budget->actual(), round((float) $budget->actualLines()->sum('net'), 2));
        $this->get("/finance/budgets/{$budget->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Finance/Budgets/Show', false)
            ->has('lines', 3)
            ->where('budget.actual', 300)
            ->where('lines.0.account', fn ($v) => str_starts_with($v, '5200')));
        $this->get('/finance/budgets/export?format=xlsx&year='.now()->year)->assertOk()->assertDownload('budgets_'.now()->year.'.xlsx');
    }

    #[Test]
    public function approval_is_permission_gated_and_dropped_when_the_amount_changes(): void
    {
        $budget = $this->budget(['type' => 'expense', 'account_id' => $this->account('5200')]);
        $this->assertSame('draft', $budget->fresh()->status);

        $this->post("/finance/budgets/{$budget->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame(['approved', $this->admin->id], [$budget->fresh()->status, (int) $budget->fresh()->approved_by]);

        $budget->fresh()->update(['variance_reason' => 'شرح']);
        $this->assertSame('approved', $budget->fresh()->status);
        $budget->fresh()->update(['amount' => 2000]);
        $this->assertSame(['draft', null], [$budget->fresh()->status, $budget->fresh()->approved_by]);

        $plain = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $this->actingAs($plain, 'web')->postJson("/finance/budgets/{$budget->id}/approve")->assertForbidden();
    }

    #[Test]
    public function revenue_report_filters_by_date_project_and_client(): void
    {
        $client = Client::create(['tenant_id' => $this->tenant, 'name' => 'شركة النيل', 'phone' => '01000000001']);
        $project = Project::create(['tenant_id' => $this->tenant, 'name' => 'برج', 'code' => 'PRJ-B-2', 'client_id' => $client->id, 'start_date' => now()]);
        $invoice = Invoice::create([
            'tenant_id' => $this->tenant, 'invoice_number' => 'INV-B-1', 'client_id' => $client->id, 'client_name' => 'شركة النيل',
            'project_id' => $project->id, 'items' => [], 'subtotal' => 500, 'total' => 500, 'status' => 'sent',
            'invoice_date' => now(), 'due_date' => now(), 'created_by' => $this->admin->id,
        ]);
        app(AutoEntryService::class)->createEntryFromInvoice($invoice);
        $this->entry('1100', '4100', 70);

        $total = fn (string $query, float $expected) => $this->get('/finance/reports/revenue'.$query)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Finance/Reports/Revenue', false)
                ->where('total', fn ($v) => (float) $v === $expected));

        $total('', 570);
        $total("?client_id={$client->id}", 500);
        $total("?project_id={$project->id}", 500);
        $total('?start_date=2001-01-01&end_date=2001-12-31', 0);
    }

    #[Test]
    public function pages_require_permission_and_reject_money_blind_users(): void
    {
        $plain = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $this->actingAs($plain, 'web');

        $this->getJson('/finance/budgets')->assertForbidden();
        $this->postJson('/finance/budgets', [])->assertForbidden();
        $this->getJson('/finance/reports/revenue')->assertForbidden();

        $blind = Role::create(['name' => 'blind', 'slug' => 'blind-budget', 'tenant_id' => $this->tenant]);
        $blind->permissions()->sync(Permission::withoutGlobalScopes()
            ->whereIn('slug', ['finance.budgets.view', 'finance.reports.view', 'finance.figures.hidden'])->pluck('id'));
        $plain->syncRoles([$blind->id]);
        Cache::flush();
        $this->actingAs($plain->fresh(), 'web');

        $this->getJson('/finance/budgets')->assertForbidden();
        $this->getJson('/finance/reports/revenue')->assertForbidden();
    }
}
