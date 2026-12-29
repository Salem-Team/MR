<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CostCenter;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\JournalEntryLine;
use App\Models\Finance\PettyCash;
use App\Models\InventoryItem;
use App\Models\Project;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warehouse;
use App\Services\Finance\ReportService;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** تكلفة الرحلات والنثريات على المشروع، وسعر الصرف في صفحة المشروع، وتبويب التكاليف. */
class ProjectCostCenterGapsTest extends TestCase
{
    use RefreshDatabase;

    private int $tenant;

    private User $admin;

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
        $this->fundCash();
        // shortcut: وحدة الرحلات بلا مسارات في التطبيق؛ تُسجَّل هنا لاختبار المتحكم، وتُحذف عند إضافتها
        \Illuminate\Support\Facades\Route::middleware('web')->group(function () {
            \Illuminate\Support\Facades\Route::post('_t/trips', [\App\Http\Controllers\Transport\TripController::class, 'store']);
            \Illuminate\Support\Facades\Route::put('_t/trips/{trip}', [\App\Http\Controllers\Transport\TripController::class, 'update']);
            foreach (['index', 'show'] as $name) {
                \Illuminate\Support\Facades\Route::get("_t/trips-{$name}/{trip?}", fn () => '')->name("transport.trips.{$name}");
            }
        });
        app('router')->getRoutes()->refreshNameLookups();
    }

    protected function tearDown(): void
    {
        Client::$skipJourneyStart = false;
        parent::tearDown();
    }

    private function project(): Project
    {
        $client = Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل', 'phone' => '01000000000', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'email' => uniqid().'@example.com', 'status' => 'prospect']);

        return Project::create(['tenant_id' => $this->tenant, 'client_id' => $client->id, 'name' => 'مشروع', 'code' => uniqid('P'), 'start_date' => now()]);
    }

    private function total(Project $project): float
    {
        return (float) app(ReportService::class)->projectCostTotals()->get($project->id, 0);
    }

    private function tripData(?int $projectId, float $cost = 100): array
    {
        $vehicle = Vehicle::firstOrCreate(['plate_number' => 'A1'], ['name' => 'سيارة']);

        return ['vehicle_id' => $vehicle->id, 'trip_name' => 'رحلة', 'trip_date' => now()->toDateString(), 'cost' => $cost,
            'driver_type' => 'external', 'external_driver_name' => 'سائق', 'payment_method' => 'cash', 'project_id' => $projectId];
    }

    public function test_trip_cost_follows_its_project_and_is_counted_once(): void
    {
        $first = $this->project();
        $second = $this->project();

        $this->post('/_t/trips', $this->tripData(null, 40))->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->total($first));

        $this->post('/_t/trips', $this->tripData($first->id))->assertSessionHasNoErrors();
        $trip = Trip::latest('id')->first();
        $this->assertSame(100.0, $this->total($first));
        // سطر النقدية بلا مركز
        $lines = JournalEntryLine::whereHas('journalEntry', fn ($q) => $q->where('reference_type', 'trip')->where('reference_id', $trip->id))->get();
        $this->assertSame([CostCenter::idForProject($first->id), null], $lines->sortBy('line_order')->pluck('cost_center_id')->all());

        $this->put("/_t/trips/{$trip->id}", $this->tripData($second->id, 120))->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->total($first));
        $this->assertSame(120.0, $this->total($second));

        $this->put("/_t/trips/{$trip->id}", $this->tripData($second->id, 70))->assertSessionHasNoErrors();
        $this->assertSame(70.0, $this->total($second));

        $this->put("/_t/trips/{$trip->id}", $this->tripData(null, 70))->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->total($second));
    }

    public function test_petty_cash_reaches_project_cost_only_with_a_project(): void
    {
        $project = $this->project();
        foreach ([[null, 30], [$project->id, 55]] as [$projectId, $amount]) {
            $this->post(route('finance.petty-cash.store'), [
                'expense_date' => now()->toDateString(), 'description' => 'نثرية', 'amount' => $amount, 'currency' => 'EGP',
                'employee_name' => 'موظف', 'payment_method' => 'cash', 'project_id' => $projectId,
            ])->assertSessionHasNoErrors();
            $petty = PettyCash::latest('id')->first();
            $this->post(route('finance.petty-cash.approve', $petty))->assertSessionHasNoErrors();
            $this->post(route('finance.petty-cash.reimburse', $petty))->assertSessionHasNoErrors();
        }

        $this->assertSame(55.0, $this->total($project));
        $this->post(route('finance.petty-cash.store'), ['project_id' => 999999])->assertSessionHasErrors('project_id');
    }

    public function test_materials_cost_stays_at_issue_price(): void
    {
        $project = $this->project();
        $warehouse = Warehouse::create(['tenant_id' => $this->tenant, 'name' => 'مخزن', 'code' => 'W1', 'is_active' => true]);
        $item = InventoryItem::create(['name' => 'خشب', 'unit' => 'لوح', 'quantity' => 5, 'purchase_price' => 10, 'warehouse_id' => $warehouse->id]);
        $this->post(route('warehouses.movements.store'), ['item_id' => $item->id, 'type' => 'out', 'quantity' => 2, 'client_id' => $project->client_id, 'project_id' => $project->id])
            ->assertSessionHasNoErrors();
        $item->update(['purchase_price' => 99]);

        $this->get(route('work.projects.show', $project))->assertInertia(fn ($p) => $p
            ->where('materialsCost.total', 20)->where('materials.0.unit_cost', 10)->where('costs.actual', 20));
    }

    public function test_costs_tab_matches_project_totals_and_needs_permission(): void
    {
        $project = $this->project();
        Expense::create([
            'tenant_id' => $this->tenant, 'project_id' => $project->id, 'amount' => 25, 'expense_number' => 'EXP-G-1', 'description' => 'مصروف', 'category' => 'other', 'expense_date' => now(), 'status' => 'approved', 'payment_method' => 'cash',
            'created_by' => $this->admin->id, 'requested_by' => $this->admin->id,
        ]);
        $this->post('/_t/trips', $this->tripData($project->id))->assertSessionHasNoErrors();

        $this->get(route('work.projects.show', $project))->assertInertia(fn ($p) => $p
            ->where('costs.actual', 125)
            ->where('costs.sources', fn ($s) => collect($s)->sum('amount') == 125 && collect($s)->firstWhere('key', 'trips')['amount'] == 100)
            ->where('costs.lines_count', 2));
        $this->assertSame(125.0, $this->total($project));

        $viewer = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $role = \App\Models\Role::create(['name' => 'viewer', 'slug' => 'cost-viewer', 'tenant_id' => $this->tenant]);
        $role->permissions()->sync(\App\Models\Permission::where('slug', 'work.projects.view')->pluck('id'));
        $viewer->syncRoles([$role->id]);
        $project->teamMembers()->attach($viewer->id);
        $this->actingAs($viewer, 'web')->get(route('work.projects.show', $project))->assertOk()
            ->assertInertia(fn ($p) => $p->missing('costs'));
    }
}
