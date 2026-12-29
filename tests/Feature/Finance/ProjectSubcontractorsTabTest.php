<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\ProgressClaim;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Finance\FinanceDocumentService;
use App\Services\Finance\ReportService;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** تبويب مقاولي الباطن: مستخلصاتهم فقط، والمدفوع على المشروع فقط، والتكلفة مطابقة لتبويب التكاليف. */
class ProjectSubcontractorsTabTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Client::$skipJourneyStart = false;
        parent::tearDown();
    }

    public function test_tab_lists_subcontractor_claims_with_linked_payments_and_ledger_cost(): void
    {
        Client::$skipJourneyStart = true;
        $this->seed([RolesAndPermissionsSeeder::class, ChartOfAccountsSeeder::class]);
        \Illuminate\Support\Facades\Cache::forget('app_permission_slugs');
        $tenant = (int) \App\Models\Tenant::query()->value('id');
        ChartOfAccount::query()->withoutGlobalScopes()->update(['tenant_id' => $tenant]);
        $admin = User::factory()->create(['role' => 'superadmin', 'status' => 'active', 'tenant_id' => $tenant]);
        $admin->syncRoles([\App\Models\Role::where('slug', 'superadmin')->value('id')]);
        $this->actingAs($admin, 'web');
        FiscalPeriod::query()->withoutGlobalScopes()->delete();
        FiscalPeriod::create([
            'tenant_id' => $tenant, 'period_name' => 'سنة', 'start_date' => now()->subYear(),
            'end_date' => now()->endOfYear()->addYear(), 'fiscal_year' => now()->year, 'period_number' => 1, 'status' => 'Open',
        ]);

        $client = Client::create(['tenant_id' => $tenant, 'name' => 'عميل', 'phone' => '01000000000', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'email' => 'c@example.com', 'status' => 'prospect']);
        $project = Project::create(['tenant_id' => $tenant, 'client_id' => $client->id, 'name' => 'مشروع', 'code' => 'P-1', 'start_date' => now()]);
        $sub = Supplier::create(['tenant_id' => $tenant, 'name' => 'مقاول', 'kind' => 'subcontractor']);

        $claim = fn (array $extra = []) => ProgressClaim::create($extra + [
            'tenant_id' => $tenant, 'direction' => 'subcontractor', 'project_id' => $project->id, 'supplier_id' => $sub->id, 'claim_date' => now()->toDateString(),
            'items' => [['description' => 'أعمال', 'quantity' => 10, 'unit_price' => 100]],
            'retention_percent' => 5, 'tax_percent' => 14, 'withholding_percent' => 0, 'advance_deduction' => 0, 'other_deductions' => 50,
        ]);
        $approved = $claim(['status' => 'submitted']);
        app(FinanceDocumentService::class)->approveClaim($approved, $admin->id);
        $claim();
        $claim(['direction' => 'client', 'supplier_id' => null, 'client_id' => $client->id]);

        $pay = fn (float $amount, ?int $projectId) => SupplierPayment::create([
            'tenant_id' => $tenant, 'supplier_id' => $sub->id, 'amount' => $amount, 'payment_date' => now()->toDateString(),
            'payment_method' => 'cash', 'project_id' => $projectId,
        ]);
        $this->fundCash();
        $pay(400, $project->id);
        $pay(70, null);

        $ledger = collect(app(ReportService::class)->projectCostBreakdown($project->id)['sources'])->firstWhere('key', 'claims')['amount'];
        $this->assertEquals(950, $ledger);

        $this->get(route('work.projects.show', $project))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('subcontractors.rows', 1)
            ->has('subcontractors.rows.0.claims', 2)
            ->where('subcontractors.totals.gross', 1000)
            ->where('subcontractors.totals.due', 1040)
            ->where('subcontractors.totals.paid', 400)
            ->where('subcontractors.totals.remaining', 640)
            ->where('subcontractors.totals.unlinked_paid', 70)
            ->where('subcontractors.totals.pending', 1000)
            ->where('subcontractors.totals.cost', 950));

        // أرقام التكلفة في قائمة المشاريع ورأس صفحة المشروع
        \App\Models\ProjectBoq::create(['tenant_id' => $tenant, 'project_id' => $project->id, 'number' => 'BOQ-1', 'issued_at' => now(), 'items' => [], 'total' => 0, 'estimated_cost' => 500, 'frozen_at' => now()]);
        $this->get(route('work.projects.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where("costs.{$project->id}.estimate", 500)
            ->where("costs.{$project->id}.actual", 950)
            ->where("costs.{$project->id}.remaining", -450));
        $this->get(route('work.projects.show', $project))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('costs.center.code', 'P-1')
            ->where('costs.remaining', -450)
            ->where('costs.spend_pct', 190));

        $viewer = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $tenant]);
        $role = \App\Models\Role::create(['name' => 'مشاهد', 'slug' => 'viewer-only', 'tenant_id' => $tenant]);
        $role->permissions()->sync(\App\Models\Permission::where('slug', 'work.projects.view')->pluck('id'));
        $viewer->syncRoles([$role->id]);
        $project->teamMembers()->attach($viewer->id, ['role' => 'member']);
        $this->actingAs($viewer, 'web')->get(route('work.projects.show', $project))
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->missing('subcontractors')->missing('costs'));
        $this->get(route('work.projects.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('costs', null));
    }
}
