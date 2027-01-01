<?php

namespace Tests\Feature\Inventory;

use App\Models\Client;
use App\Models\DamageRecord;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\FiscalPeriod;
use App\Models\InventoryItem;
use App\Models\Permission;
use App\Models\Project;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Finance\ReportService;
use App\Services\Inventory\MaterialReturnService;
use App\Services\Inventory\WarehouseService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class StockIssueProjectTest extends TestCase
{
    private int $tenant;

    private User $user;

    private Client $client;

    private InventoryItem $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->tenant = (int) Tenant::query()->value('id');

        // محدود النطاق: يرى فقط المشاريع التي هو عضو فيها
        $role = Role::create(['name' => 'r'.uniqid(), 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', ['work.projects.view', 'warehouses.main.view', 'warehouses.movements.view', 'warehouses.movements.create'])->pluck('id'));
        $this->user = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $this->user->syncRoles([$role->id]);
        $this->user->clearPermissionSlugsCache();
        $this->actingAs($this->user, 'web');

        $this->client = $this->client();
        $warehouse = Warehouse::create(['tenant_id' => $this->tenant, 'name' => 'رئيسي', 'code' => 'W'.uniqid(), 'is_active' => true]);
        $this->item = InventoryItem::create(['warehouse_id' => $warehouse->id, 'name' => 'جبس', 'unit' => 'م2', 'quantity' => 20]);
    }

    private function client(): Client
    {
        return Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
    }

    private function project(Client $client, bool $member = true, ?int $tenant = null): Project
    {
        $project = Project::create(['tenant_id' => $tenant ?? $this->tenant, 'code' => 'P'.uniqid(), 'name' => 'مشروع', 'client_id' => $client->id, 'status' => 'in_progress', 'start_date' => '2026-10-01']);
        if ($member) {
            $project->teamMembers()->attach($this->user->id);
        }

        return $project;
    }

    private function grant(array $slugs): void
    {
        Role::find($this->user->roles()->value('roles.id'))->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
        $this->user->clearPermissionSlugsCache();
    }

    private function issue(?int $projectId)
    {
        return $this->post(route('warehouses.movements.store'), [
            'type' => 'out', 'item_id' => $this->item->id, 'quantity' => 4, 'client_id' => $this->client->id, 'project_id' => $projectId,
        ]);
    }

    #[Test]
    public function old_project_movements_get_their_cost_center_backfilled(): void
    {
        $project = $this->project($this->client);
        $this->issue($project->id)->assertSessionHasNoErrors();
        StockMovement::query()->update(['cost_center_id' => null]);

        (require database_path('migrations/2026_12_31_210000_backfill_stock_movement_cost_centers.php'))->up();

        $this->assertSame(\App\Models\Finance\CostCenter::idForProject($project->id), StockMovement::sole()->cost_center_id);
    }

    #[Test]
    public function a_receipt_counts_for_the_project_and_project_movements_carry_its_cost_center(): void
    {
        $project = $this->project($this->client);
        $center = \App\Models\Finance\CostCenter::idForProject($project->id);

        $this->post(route('warehouses.movements.store'), ['type' => 'in', 'item_id' => $this->item->id, 'quantity' => 4, 'project_id' => $project->id])
            ->assertSessionHasNoErrors();
        $this->issue($project->id)->assertSessionHasNoErrors();

        $this->assertNotNull($center);
        $this->assertSame([[$project->id, $center], [$project->id, $center]],
            StockMovement::orderBy('id')->get()->map(fn ($m) => [$m->project_id, $m->cost_center_id])->all());
        // الاستلام لا يقيد تكلفة (ولا عكسها) على مركز المشروع
        $receipt = StockMovement::orderBy('id')->first();
        $this->assertFalse(\Illuminate\Support\Facades\DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('e.reference_type', 'stock_adjustment')->where('e.reference_id', $receipt->id)->whereNotNull('l.cost_center_id')->exists());
    }

    #[Test]
    public function project_alone_is_enough_and_missing_both_reports_an_error(): void
    {
        $data = ['type' => 'out', 'item_id' => $this->item->id, 'quantity' => 1];
        $this->post(route('warehouses.movements.store'), $data)->assertSessionHasErrors('client_id');

        $project = $this->project($this->client);
        $this->post(route('warehouses.movements.store'), $data + ['project_id' => $project->id])->assertSessionHasNoErrors();
        $this->assertSame($this->client->id, (int) StockMovement::sole()->client_id);
    }

    #[Test]
    public function issue_saves_project_and_reverse_and_return_keep_it(): void
    {
        $project = $this->project($this->client);
        $this->issue($project->id)->assertSessionHasNoErrors();
        $this->issue($project->id)->assertSessionHasNoErrors();
        [$first] = StockMovement::orderBy('id')->get()->all();
        $this->assertSame($project->id, (int) $first->project_id);

        $this->post(route('warehouses.movements.reverse', $first))->assertSessionHasNoErrors();
        $this->assertSame($project->id, (int) StockMovement::where('reference_type', 'stock_movement')->sole()->project_id);

        $service = app(MaterialReturnService::class);
        $return = $service->record($this->client->id, 'جبس', 'م2', 'returned', 2, $this->item->warehouse_id, null);
        $service->update($return, 'returned', 1, $this->item->warehouse_id, null);
        $moves = StockMovement::where('reference_type', $return::class)->get();
        $this->assertCount(3, $moves);
        $this->assertSame([$project->id], $moves->pluck('project_id')->map(fn ($id) => (int) $id)->unique()->values()->all());
        $this->assertSame(17, $this->item->fresh()->quantity);
    }

    #[Test]
    public function foreign_inaccessible_or_mismatched_project_is_rejected_without_moving_stock(): void
    {
        $other = Tenant::create(['name' => 'other '.uniqid(), 'slug' => 'o'.uniqid(), 'status' => 'active']);
        $bad = [
            $this->project($this->client, tenant: $other->id),
            $this->project($this->client, member: false),
            $this->project($this->client()),
        ];
        foreach ($bad as $project) {
            $this->issue($project->id)->assertSessionHasErrors('project_id');
        }
        $this->assertSame(0, StockMovement::count());
        $this->assertSame(20, $this->item->fresh()->quantity);

        $this->issue(null)->assertSessionHasNoErrors(); // اختياري
        $this->assertNull(StockMovement::sole()->project_id);
    }

    #[Test]
    public function project_page_lists_issued_materials_without_reversed_ones(): void
    {
        $project = $this->project($this->client);
        $this->issue($project->id);
        $this->issue($project->id);
        $this->post(route('warehouses.movements.reverse', StockMovement::orderBy('id')->first()));
        $return = app(MaterialReturnService::class)->record($this->client->id, 'جبس', 'م2', 'returned', 1, $this->item->warehouse_id, null);

        $url = route('work.projects.show', $project);
        $this->get($url)->assertInertia(fn ($p) => $p
            ->has('materials', 2)
            ->where('materials', fn ($rows) => collect($rows)->map(fn ($r) => [$r['item'], $r['unit'], $r['kind'], $r['quantity']])->sortBy(2)->values()->all()
                == collect([['جبس', 'م2', 'صرف', 4], ['جبس', 'م2', 'مرتجع', 1]])->sortBy(2)->values()->all()
                && ! array_key_exists('price', collect($rows)->first())));

        Role::find($this->user->roles()->value('roles.id'))->permissions()->detach(Permission::where('slug', 'warehouses.movements.view')->value('id'));
        $this->user->clearPermissionSlugsCache();
        $this->get($url)->assertInertia(fn ($p) => $p->missing('materials'));
    }

    #[Test]
    public function damage_is_charged_to_a_project_only_when_the_client_is_responsible(): void
    {
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);
        ChartOfAccount::query()->withoutGlobalScopes()->update(['tenant_id' => $this->tenant]);
        FiscalPeriod::query()->withoutGlobalScopes()->delete();
        FiscalPeriod::create(['tenant_id' => $this->tenant, 'period_name' => 'سنة', 'start_date' => now()->subYear(), 'end_date' => now()->addYear(), 'fiscal_year' => now()->year, 'period_number' => 1, 'status' => 'Open']);
        $this->item->update(['purchase_price' => 10]);
        $project = $this->project($this->client);
        $this->grant(['warehouses.damage.create', 'warehouses.damage.approve']);
        $data = ['item_id' => $this->item->id, 'quantity' => 2, 'reason' => 'damage'];
        $post = fn (array $extra) => $this->post(route('warehouses.damage.store'), $data + $extra);

        $post(['responsible' => 'client'])->assertSessionHasErrors('project_id');
        $post(['responsible' => 'client', 'project_id' => $this->project($this->client, member: false)->id])->assertSessionHasErrors('project_id');
        $this->assertSame(0, StockMovement::count());

        $post(['responsible' => 'store', 'project_id' => $project->id])->assertSessionHasNoErrors();
        $this->assertNull(StockMovement::sole()->project_id);

        $post(['responsible' => 'client', 'project_id' => $project->id])->assertSessionHasNoErrors();
        $post(['responsible' => 'client', 'project_id' => $project->id, 'requires_approval' => true])->assertSessionHasNoErrors();
        $this->post(route('warehouses.damage.approve', DamageRecord::latest('id')->first()))->assertSessionHasNoErrors();

        $charged = StockMovement::query()->issuedToProjects([$project->id])->get();
        $this->assertSame(['تالف', 'تالف'], $charged->map(fn ($m) => $m->materialRow()['kind'])->all());
        // بلا عميل على الحركة: لا تدخل في المرتجع ولا في قيد صرف العميل
        $this->assertSame([null], $charged->pluck('client_id')->unique()->all());
        // التالف على العميل يدخل تكاليف المشروع المحاسبية؛ الذي على المخزن لا
        $this->assertSame(40.0, app(ReportService::class)->projectCostTotals()->get($project->id));
    }

    #[Test]
    public function rejected_movement_is_logged(): void
    {
        Log::spy();
        $this->post(route('warehouses.movements.store'), ['type' => 'transfer', 'item_id' => $this->item->id, 'quantity' => 1, 'notes' => 'x'])
            ->assertSessionHasErrors('type');
        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($m, $c) => isset($c['errors']['type'])
            && array_keys($c) === ['errors', 'type', 'item_id', 'quantity']);
    }

    #[Test]
    public function warehouse_link_validates_the_project_and_sets_the_client(): void
    {
        $project = $this->project($this->client);
        $other = $this->client();
        $this->grant(['warehouses.main.create']);
        $data = ['name' => 'موقع', 'type' => 'site', 'project_id' => $project->id];

        $this->post(route('warehouses.store'), $data + ['client_id' => $other->id])->assertSessionHasErrors('project_id');
        $this->post(route('warehouses.store'), ['project_id' => 999999] + $data)->assertSessionHasErrors('project_id');
        $this->post(route('warehouses.store'), $data)->assertSessionHasNoErrors();

        $warehouse = Warehouse::where('name', 'موقع')->firstOrFail();
        $this->assertSame([$project->id, $this->client->id], [$warehouse->project_id, $warehouse->client_id]);
    }

    #[Test]
    public function issue_from_a_project_warehouse_defaults_to_it_and_costs_the_project(): void
    {
        // الصرف المسعَّر يرحّل قيداً: يلزم دليل الحسابات وفترة مفتوحة
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);
        ChartOfAccount::query()->withoutGlobalScopes()->update(['tenant_id' => $this->tenant]);
        FiscalPeriod::query()->withoutGlobalScopes()->delete();
        FiscalPeriod::create(['tenant_id' => $this->tenant, 'period_name' => 'سنة', 'start_date' => now()->subYear(), 'end_date' => now()->addYear(), 'fiscal_year' => now()->year, 'period_number' => 1, 'status' => 'Open']);
        $project = $this->project($this->client);
        $warehouse = Warehouse::findOrFail($this->item->warehouse_id);
        $warehouse->update(['project_id' => $project->id, 'client_id' => $this->client->id]);
        $this->item->update(['purchase_price' => 10]);

        $this->post(route('warehouses.movements.store'), ['type' => 'in', 'item_id' => $this->item->id, 'quantity' => 2])->assertSessionHasNoErrors();
        $this->post(route('warehouses.movements.store'), ['type' => 'out', 'item_id' => $this->item->id, 'quantity' => 4])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('stock_movements', ['type' => 'out', 'project_id' => $project->id, 'client_id' => $this->client->id]);
        app(MaterialReturnService::class)->record($this->client->id, 'جبس', 'م2', 'returned', 1, $warehouse->id, null);

        $this->grant(['finance.expenses.view']);
        $this->get(route('work.projects.show', $project))->assertInertia(fn ($p) => $p
            ->has('materials', 2)
            ->where('materialsCost.total', 30)
            ->where('materialsCost.unpriced', 0)
            ->has('incoming', 1)
            ->where('incoming.0.kind', 'وارد'));

        // التحويل إلى مخزن المشروع يظهر في «تنفيذ حركة»
        $source = Warehouse::create(['tenant_id' => $this->tenant, 'name' => 'مصدر', 'code' => 'W'.uniqid(), 'is_active' => true]);
        $row = InventoryItem::create(['warehouse_id' => $source->id, 'name' => 'أسمنت', 'unit' => 'طن', 'quantity' => 5]);
        app(WarehouseService::class)->transfer($row->id, $source->id, $warehouse->id, 3);
        $this->get(route('work.pm.execution', ['tab' => 'resources']))->assertInertia(fn ($p) => $p
            ->where('materials.data', fn ($rows) => collect($rows)->where('kind', 'تحويل وارد')->where('project', $project->name)->where('quantity', 3)->count() === 1
                && collect($rows)->where('item', 'أسمنت')->count() === 1));

        // الحركات المرحّلة تبقى بسعر وقت الصرف
        $this->item->update(['purchase_price' => null]);
        $this->get(route('work.projects.show', $project))->assertInertia(fn ($p) => $p->where('materialsCost.unpriced', 0)->where('materialsCost.total', 30));
    }
}

