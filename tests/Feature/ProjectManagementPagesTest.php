<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Finance\Expense;
use App\Models\InventoryItem;
use App\Models\Permission;
use App\Models\Project;
use App\Models\ProjectAttachment;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\Task;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Work\ProjectFromContractService;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProjectManagementPagesTest extends TestCase
{
    private const ALL = [
        'work.projects.view', 'work.contracts.view', 'work.tasks.view', 'finance.expenses.view',
        'assets.main.view', 'warehouses.movements.view', 'warehouses.suppliers.view',
    ];

    /** كل صفحة وتبويب، مع المكوّن المتوقع. */
    private const PAGES = [
        ['work.pm.overview', [], 'Overview'],
        ['work.pm.projects', ['tab' => 'phases'], 'Board'],
        ['work.pm.projects', ['tab' => 'gantt'], 'Board'],
        ['work.pm.execution', ['tab' => 'tasks'], 'Execution'],
        ['work.pm.execution', ['tab' => 'resources'], 'Execution'],
        ['work.pm.execution', ['tab' => 'partners'], 'Execution'],
        ['work.pm.costs', ['tab' => 'costs'], 'Costs'],
        ['work.pm.costs', ['tab' => 'contracts'], 'Costs'],
        ['work.pm.costs', ['tab' => 'documents'], 'Costs'],
        ['work.pm.reports', [], 'Reports'],
    ];

    private const CONTRACT_VALUE = 2300000;

    private const PLAIN_BUDGET = 987654;

    private const EXPENSE = 54321;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        // حفظ المصروف المعتمد يتطلب فترة محاسبية مفتوحة
        \App\Models\Finance\FiscalPeriod::create([
            'period_name' => 'FY', 'start_date' => now()->subYear(), 'end_date' => now()->addYear(),
            'fiscal_year' => (int) now()->year, 'period_number' => 1, 'status' => 'Open',
        ]);
    }

    private function userWith(array $slugs, string $column = 'manager'): User
    {
        $role = Role::create(['name' => 'r'.uniqid(), 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
        $user = User::factory()->create(['role' => $column, 'status' => 'active', 'tenant_id' => (int) Tenant::query()->value('id')]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();
        $this->actingAs($user, 'web');

        return $user;
    }

    /** مشروع من عقد + مشروع عادي، ولكلٍّ مهمة ومصروف ومستند، مع أصل وحركة خامة وأمر توريد. */
    private function data(User $holder): array
    {
        $tenant = (int) $holder->tenant_id;
        $client = Client::create(['name' => 'عميل '.uniqid(), 'email' => uniqid().'@example.com', 'status' => 'active']);
        $contract = Contract::create([
            'tenant_id' => $tenant, 'contract_number' => 'CNT-PM-'.uniqid(), 'subject' => 'عقد تنفيذ', 'title' => 'مشروع العقد',
            'client_id' => $client->id, 'party_type' => 'client', 'party_id' => $client->id, 'type' => 'service',
            'value' => self::CONTRACT_VALUE, 'currency' => 'EGP', 'start_date' => '2026-10-01', 'end_date' => '2026-11-01',
            'status' => 'active', 'execution_type' => 'lump_sum',
        ]);
        $linked = app(ProjectFromContractService::class)->create($contract, null);
        $plain = Project::create([
            'tenant_id' => $tenant, 'code' => 'PM-PLAIN', 'name' => 'مشروع عادي', 'client_id' => $client->id,
            'status' => 'in_progress', 'start_date' => '2026-10-01', 'budget' => ['total' => self::PLAIN_BUDGET],
        ]);
        $plain->teamMembers()->attach($holder->id);

        foreach ([$linked, $plain] as $project) {
            Task::create(['project_id' => $project->id, 'name' => 'مهمة '.$project->id, 'priority' => 'medium', 'status' => 'completed', 'completed_at' => now(), 'assigned_to' => $holder->id, 'created_by' => $holder->id]);
            Expense::create(['tenant_id' => $tenant, 'project_id' => $project->id, 'expense_number' => 'EXP-'.$project->id, 'category' => 'General', 'description' => 'مصروف', 'amount' => self::EXPENSE, 'currency' => 'EGP', 'expense_date' => now(), 'status' => 'approved', 'created_by' => $holder->id]);
            ProjectAttachment::create(['project_id' => $project->id, 'filename' => 'a.pdf', 'original_filename' => 'مستند.pdf', 'file_path' => 'x/a.pdf', 'disk' => 'local', 'file_size' => 10, 'mime_type' => 'application/pdf', 'uploaded_by' => $holder->id]);
        }

        $warehouse = Warehouse::create(['name' => 'مخزن '.uniqid()]);
        $item = InventoryItem::create(['warehouse_id' => $warehouse->id, 'name' => 'جبس', 'unit' => 'م2', 'quantity' => 50]);
        Asset::create(['inventory_item_id' => $item->id, 'asset_tag' => 'TAG-1', 'status' => 'assigned', 'condition' => 'good', 'assigned_to' => $holder->id, 'assigned_at' => now()]);
        StockMovement::create(['number' => 'MV-1', 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'item_id' => $item->id, 'type' => 'out', 'quantity' => 3, 'previous_quantity' => 50, 'new_quantity' => 47, 'movement_date' => now(), 'created_by' => $holder->id]);
        $supplier = Supplier::create(['name' => 'مورد', 'status' => 'active']);
        SupplyOrder::create(['tenant_id' => $tenant, 'client_id' => $client->id, 'supplier_id' => $supplier->id, 'number' => 'S-1', 'requested_at' => now()]);

        return [$linked, $plain];
    }

    /** @return array<string, mixed> */
    private function props(string $route, array $query, string $component): array
    {
        $response = $this->get(route($route, $query), [
            'X-Inertia' => 'true', 'X-Inertia-Version' => 'test',
            'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest',
        ])->assertOk();
        $page = $this->inertiaPageFromTestResponse($response);
        $this->assertSame("Work/ProjectManagement/{$component}", $page['component']);

        return $page['props'];
    }

    /** خصائص الصفحة وحدها، بلا الخصائص المشتركة. */
    private function own(array $props): string
    {
        return json_encode(array_intersect_key($props, array_flip([
            'kpis', 'statusCounts', 'performance', 'monthly', 'lateProjects', 'projects', 'tasks', 'assets', 'materials',
            'suppliers', 'rows', 'contracts', 'documents', 'progress', 'costs', 'taskStatus', 'resources', 'projectOptions',
        ])), JSON_UNESCAPED_UNICODE);
    }

    #[Test]
    public function reports_period_keeps_only_projects_active_in_it(): void
    {
        [$linked] = $this->data($this->userWith(self::ALL));
        $count = fn (array $q) => count($this->props('work.pm.reports', $q, 'Reports')['progress']);

        $all = $count([]);
        $this->assertSame(0, $count(['to' => '2000-01-01']));
        $linked->update(['status' => 'completed', 'start_date' => '2026-01-01', 'end_date' => '2026-02-01']);
        $this->assertSame($all - 1, $count(['from' => '2026-03-01']));
    }

    #[Test]
    public function every_page_and_tab_shows_data_to_an_authorized_user(): void
    {
        [$linked, $plain] = $this->data($this->userWith(self::ALL));
        $props = [];
        foreach (self::PAGES as [$route, $query, $component]) {
            $key = $component.'.'.($query['tab'] ?? '');
            $props[$key] = $this->props($route, $query, $component);
            if (isset($query['tab'])) {
                $this->assertSame($query['tab'], $props[$key]['tab']);
            }
        }

        $this->assertSame(2, $props['Overview.']['kpis']['total']);
        $this->assertSame(2, $props['Overview.']['performance']['tasks_completed']);
        $this->assertCount(2, $props['Board.phases']['projects']['data']);
        $this->assertArrayHasKey('phases', $props['Board.phases']['projects']['data'][0]);
        $this->assertCount(2, $props['Board.gantt']['projects']);
        $this->assertCount(2, $props['Execution.tasks']['tasks']['data']);
        $this->assertCount(1, $props['Execution.resources']['assets']['data']);
        $this->assertCount(1, $props['Execution.resources']['materials']['data']);
        $this->assertCount(1, $props['Execution.partners']['suppliers']['data']);
        $rows = collect($props['Costs.costs']['rows']['data'])->keyBy('id');
        $this->assertEquals(self::CONTRACT_VALUE, $rows[$linked->id]['contract']);
        $this->assertEquals(self::PLAIN_BUDGET, $rows[$plain->id]['contract']);
        $this->assertArrayNotHasKey('estimate', $rows[$linked->id]); // بلا صلاحية المقايسة
        $this->assertEquals(self::EXPENSE, $rows[$plain->id]['actual']);
        $this->assertEquals(self::CONTRACT_VALUE, $props['Costs.contracts']['contracts']['data'][0]['value']);
        $this->assertCount(2, $props['Costs.documents']['documents']['data']);

        $this->assertCount(2, $props['Reports.']['progress']);
        $this->assertCount(2, $props['Reports.']['costs']);
        $this->assertSame(2, $props['Reports.']['taskStatus']['completed']);
    }

    #[Test]
    public function documents_tab_lists_client_documents_only_with_client_access(): void
    {
        $user = $this->userWith([...self::ALL, 'clients.view', 'leads.view']);
        [, $plain] = $this->data($user);
        \App\Models\ClientDocument::create(['tenant_id' => $plain->tenant_id, 'client_id' => $plain->client_id, 'name' => 'رخصة', 'filename' => 'l.pdf', 'original_filename' => 'l.pdf', 'file_path' => 'c/l.pdf', 'file_size' => 10, 'mime_type' => 'application/pdf', 'uploaded_by' => $user->id]);
        $sources = fn () => array_column($this->props('work.pm.costs', ['tab' => 'documents'], 'Costs')['documents']['data'], 'source');

        $this->assertCount(1, array_keys($sources(), 'client'));

        $user->roles()->first()->permissions()->detach(Permission::whereIn('slug', ['clients.view', 'leads.view'])->pluck('id'));
        $user->clearPermissionSlugsCache();
        $this->assertNotContains('client', $sources());
    }

    #[Test]
    public function planned_cost_is_the_latest_frozen_estimate_and_gated_by_boq_view(): void
    {
        [$linked, $plain] = $this->data($this->userWith([...self::ALL, 'clients.boq.view']));
        foreach ([111111, 40000] as $estimate) {
            $linked->boqs()->create(['tenant_id' => $linked->tenant_id, 'number' => 'B', 'items' => [], 'total' => 1, 'estimated_cost' => $estimate, 'frozen_at' => now()]);
        }

        foreach ([['work.pm.costs', 'Costs', 'rows'], ['work.pm.reports', 'Reports', 'costs']] as [$route, $component, $key]) {
            $prop = $this->props($route, [], $component)[$key];
            $rows = collect($prop['data'] ?? $prop)->keyBy('id');
            $this->assertEquals(40000, $rows[$linked->id]['estimate']);
            $this->assertEquals(40000 - self::EXPENSE, $rows[$linked->id]['remaining']);
            $this->assertNull($rows[$plain->id]['estimate']); // لا بديل صامت من الميزانية
            $this->assertNull($rows[$plain->id]['remaining']);
            $this->assertNull($rows[$plain->id]['spend_pct']);
        }

        foreach ([self::ALL, [...self::ALL, 'clients.boq.view', 'finance.figures.hidden'], array_values(array_diff([...self::ALL, 'clients.boq.view'], ['work.contracts.view']))] as $slugs) {
            $this->userWith($slugs);
            foreach (self::PAGES as [$route, $query, $component]) {
                $this->assertStringNotContainsString('40000', $this->own($this->props($route, $query, $component)), "$route ".json_encode($query));
            }
        }
    }

    #[Test]
    public function materials_are_listed_by_project_and_old_rows_marked_unassigned(): void
    {
        $user = $this->userWith(self::ALL, 'employee');
        [$linked, $plain] = $this->data($user); // حركة قديمة بلا مشروع على عميل المشروعين
        $old = StockMovement::firstOrFail();
        $attrs = $old->only(['warehouse_id', 'item_id', 'client_id', 'type', 'quantity', 'previous_quantity', 'new_quantity']) + ['movement_date' => now()];
        StockMovement::create(['number' => 'MV-2', 'project_id' => $plain->id] + $attrs);
        StockMovement::create(['number' => 'MV-3', 'project_id' => $linked->id] + $attrs); // مشروع غير مرئي

        $materials = collect($this->props('work.pm.execution', ['tab' => 'resources'], 'Execution')['materials']['data']);
        $this->assertEqualsCanonicalizing([null, $plain->name], $materials->pluck('project')->all());
    }

    #[Test]
    public function pages_are_denied_without_projects_view(): void
    {
        $this->userWith(array_values(array_diff(self::ALL, ['work.projects.view'])));

        foreach (self::PAGES as [$route, $query]) {
            $this->getJson(route($route, $query))->assertForbidden();
        }
    }

    #[Test]
    public function restricted_user_sees_only_their_projects(): void
    {
        $user = $this->userWith(self::ALL, 'employee');
        [$linked, $plain] = $this->data($user); // عضو في المشروع العادي فقط

        foreach (self::PAGES as [$route, $query, $component]) {
            $json = $this->own($this->props($route, $query, $component));
            $this->assertStringNotContainsString($linked->name, $json, "$route ".json_encode($query));
            $this->assertStringNotContainsString((string) self::CONTRACT_VALUE, $json, "$route ".json_encode($query));
        }
        $this->assertSame(1, $this->props('work.pm.overview', [], 'Overview')['kpis']['total']);
        $this->assertSame([$plain->id], array_column($this->props('work.pm.costs', [], 'Costs')['rows']['data'], 'id'));
        // طلب مشروع غير مرئي صراحةً لا يكشفه
        $this->assertSame([], $this->props('work.pm.costs', ['project_id' => $linked->id], 'Costs')['rows']['data']);
        $this->assertSame([], $this->props('work.pm.execution', ['tab' => 'tasks', 'project_id' => $linked->id], 'Execution')['tasks']['data']);
        $this->assertSame([], $this->props('work.pm.reports', ['project_id' => $linked->id], 'Reports')['progress']);
    }

    #[Test]
    public function contract_amounts_are_hidden_without_contracts_view(): void
    {
        [$linked] = $this->data($this->userWith(array_values(array_diff(self::ALL, ['work.contracts.view']))));

        foreach (self::PAGES as [$route, $query, $component]) {
            $this->assertStringNotContainsString((string) self::CONTRACT_VALUE, json_encode($this->props($route, $query, $component)), "$route ".json_encode($query));
        }
        $costs = $this->props('work.pm.costs', ['tab' => 'contracts'], 'Costs');
        $this->assertNotContains('contracts', $costs['tabs']);
        $this->assertArrayNotHasKey('contracts', $costs);
        $this->assertNull(collect($costs['rows']['data'])->firstWhere('id', $linked->id)['contract']);
        $this->assertNull(collect($this->props('work.pm.reports', [], 'Reports')['costs'])->firstWhere('id', $linked->id)['contract']);
    }

    #[Test]
    public function money_blind_user_gets_no_amounts(): void
    {
        $this->data($this->userWith([...self::ALL, 'finance.figures.hidden']));
        $this->assertTrue(auth()->user()->isMoneyBlind());

        foreach (self::PAGES as [$route, $query, $component]) {
            $json = json_encode($this->props($route, $query, $component));
            foreach ([self::CONTRACT_VALUE, self::PLAIN_BUDGET, self::EXPENSE] as $amount) {
                $this->assertStringNotContainsString((string) $amount, $json, "$route ".json_encode($query));
            }
        }
        $this->assertSame(['documents'], $this->props('work.pm.costs', ['tab' => 'costs'], 'Costs')['tabs']);
        $this->assertNull($this->props('work.pm.reports', [], 'Reports')['costs']);
    }

    /** طلب «تحديد الكل» الكسول. */
    private function allIds(string $route, array $query, string $component): array
    {
        return $this->get(route($route, $query), [
            'X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'X-Requested-With' => 'XMLHttpRequest',
            'X-Inertia-Partial-Component' => $component, 'X-Inertia-Partial-Data' => 'all_ids',
        ])->assertOk()->json('props.all_ids');
    }

    #[Test]
    public function lists_are_paginated_and_select_all_stays_within_visible_projects(): void
    {
        $user = $this->userWith(self::ALL, 'employee');
        [, $plain] = $this->data($user);
        Task::create(['project_id' => $plain->id, 'name' => 'ثانية', 'priority' => 'low', 'status' => 'todo', 'created_by' => $user->id]);

        $props = $this->props('work.pm.execution', ['tab' => 'tasks', 'per_page' => 1, 'page' => 2], 'Execution');
        $this->assertCount(1, $props['tasks']['data']);
        $this->assertSame(2, $props['tasks']['total']);
        $this->assertSame(['completed' => 1, 'todo' => 1], array_map('intval', $props['taskCounts']));
        $this->assertArrayNotHasKey('all_ids', $this->props('work.pm.execution', ['tab' => 'resources'], 'Execution'));
        $this->assertCount(1, $this->allIds('work.pm.execution', ['tab' => 'resources'], 'Work/ProjectManagement/Execution'));
        $this->assertSame([$plain->id], $this->allIds('work.projects.index', [], 'Work/Projects/Index'));
    }

    #[Test]
    public function add_buttons_and_their_data_follow_permissions(): void
    {
        $this->data($this->userWith(self::ALL));
        $this->assertArrayNotHasKey('taskProjects', $this->props('work.pm.execution', ['tab' => 'tasks'], 'Execution'));
        $resources = $this->props('work.pm.execution', ['tab' => 'resources'], 'Execution');
        $this->assertArrayNotHasKey('issueForm', $resources);
        $this->assertArrayNotHasKey('assignForm', $resources);
        $this->assertFalse($this->props('work.pm.costs', ['tab' => 'costs'], 'Costs')['canCreateExpense']);
        $this->assertFalse($this->props('work.pm.costs', ['tab' => 'documents'], 'Costs')['canUpload']);

        $this->userWith([...self::ALL, 'work.tasks.create', 'warehouses.movements.create', 'assets.main.assign', 'finance.expenses.create', 'work.projects.edit', 'finance.dashboard.view', 'warehouses.main.view']);
        $this->assertNotEmpty($this->props('work.pm.execution', ['tab' => 'tasks'], 'Execution')['taskProjects']);
        $resources = $this->props('work.pm.execution', ['tab' => 'resources'], 'Execution');
        $this->assertNotEmpty($resources['issueForm']['items']);
        $this->assertArrayHasKey('holders', $resources['assignForm']);
        $this->assertTrue($this->props('work.pm.costs', ['tab' => 'costs'], 'Costs')['canCreateExpense']);
        $this->assertTrue($this->props('work.pm.costs', ['tab' => 'documents'], 'Costs')['canUpload']);
    }

    #[Test]
    public function dialog_saves_stay_on_the_page(): void
    {
        $user = $this->userWith([...self::ALL, 'work.tasks.create', 'warehouses.movements.create', 'finance.expenses.create', 'finance.dashboard.view', 'warehouses.main.view']);
        [, $plain] = $this->data($user);
        $from = route('work.pm.execution', ['tab' => 'tasks']);

        foreach ([
            ['work.tasks.store', ['name' => 'جديدة', 'project_id' => $plain->id, 'priority' => 'medium', 'status' => 'todo']],
            ['finance.expenses.store', ['project_id' => $plain->id, 'category' => 'other', 'description' => 'x', 'amount' => 5, 'currency' => 'EGP', 'expense_date' => '2026-12-01', 'status' => 'draft']],
            ['warehouses.movements.store', ['type' => 'out', 'project_id' => $plain->id, 'client_id' => $plain->client_id, 'item_id' => InventoryItem::firstOrFail()->id, 'quantity' => 1]],
        ] as [$route, $payload]) {
            $this->from($from)->post(route($route), $payload + ['stay' => 1])->assertSessionHasNoErrors()->assertRedirect($from);
        }
    }

    #[Test]
    public function export_selected_keeps_only_the_chosen_rows(): void
    {
        $user = $this->userWith([...self::ALL, 'work.projects.export', 'work.contracts.export', 'warehouses.main.view']);
        [$linked, $plain] = $this->data($user);

        $csv = $this->get(route('work.projects.export', ['format' => 'csv', 'ids' => (string) $plain->id]))->assertOk()->getContent();
        $this->assertStringContainsString($plain->name, $csv);
        $this->assertStringNotContainsString($linked->code, $csv);

        // تحديد لا يطابق شيئاً: «لا توجد بيانات» لا تصدير الكل
        $this->get(route('work.contracts.export', ['format' => 'csv', 'ids' => '0']))->assertRedirect()->assertSessionHas('error');

        Supplier::create(['name' => 'مورد آخر', 'status' => 'active']);
        \Maatwebsite\Excel\Facades\Excel::fake();
        $this->get('/inventory/supply/suppliers/export?ids='.Supplier::where('name', 'مورد')->value('id'))->assertOk();
        \Maatwebsite\Excel\Facades\Excel::assertDownloaded('suppliers.xlsx', fn ($export) => count($export->array()) === 1);
        $this->get('/inventory/warehouses/movements/export?ids=0')->assertOk();
        \Maatwebsite\Excel\Facades\Excel::assertDownloaded('stock-movements.xlsx', fn ($export) => $export->array() === []);
    }

    #[Test]
    public function other_tenant_data_never_appears(): void
    {
        $user = $this->userWith(self::ALL);
        $this->data($user);
        $other = Tenant::create(['name' => 'other '.uniqid(), 'slug' => 'o'.uniqid(), 'status' => 'active']);
        $foreign = Project::create(['tenant_id' => $other->id, 'code' => 'F-1', 'name' => 'مشروع أجنبي', 'status' => 'in_progress', 'start_date' => '2026-10-01', 'end_date' => '2026-11-01']);
        $foreign->teamMembers()->attach($user->id);
        Task::create(['tenant_id' => $other->id, 'project_id' => $foreign->id, 'name' => 'مهمة أجنبية', 'priority' => 'low', 'status' => 'todo', 'created_by' => $user->id]);
        ProjectAttachment::create(['project_id' => $foreign->id, 'filename' => 'f.pdf', 'original_filename' => 'أجنبي.pdf', 'file_path' => 'x/f.pdf', 'disk' => 'local', 'file_size' => 10, 'mime_type' => 'application/pdf', 'uploaded_by' => $user->id]);

        foreach (self::PAGES as [$route, $query, $component]) {
            $this->assertStringNotContainsString('أجنبي', $this->own($this->props($route, $query, $component)), "$route ".json_encode($query));
        }
        $this->assertSame(2, $this->props('work.pm.overview', [], 'Overview')['kpis']['total']);
    }

    #[Test]
    public function imported_template_fills_the_project_pages(): void
    {
        $slugs = [...self::ALL, 'work.projects.create', 'work.tasks.create', 'finance.expenses.create', 'clients.view', 'leads.view'];
        $this->userWith($slugs);
        Client::create(['name' => 'عميل الاستيراد', 'email' => uniqid().'@example.com', 'status' => 'active']);

        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        $template = $this->get(route('work.projects.import-template'))->assertOk();
        copy($template->baseResponse->getFile()->getPathname(), $path);
        $upload = fn () => $this->from('/projects')->post(route('work.projects.import'), [
            'file' => new \Illuminate\Http\UploadedFile($path, 'p.xlsx', null, null, true),
        ]);

        // ملف فيه مصروف معتمد يُرفض كله ممن لا يملك صلاحية الاعتماد
        $upload()->assertSessionHasErrors();
        $this->assertFalse(Project::where('name', 'like', 'مشروع تجريبي%')->exists());

        $user = $this->userWith([...$slugs, 'finance.expenses.approve']);
        $upload()->assertRedirect('/projects')->assertSessionHasNoErrors();
        $project = Project::where('name', 'like', 'مشروع تجريبي%')->sole();
        $this->assertSame(3, Task::where('project_id', $project->id)->count());
        $this->assertSame(15000.0, (float) Expense::where('project_id', $project->id)->sum('amount'));
        $this->assertNotNull($project->client_id);
        $this->assertSame(0, \App\Models\Finance\Invoice::where('project_id', $project->id)->count());
        foreach (self::PAGES as [$route, $query]) {
            $this->get(route($route, $query))->assertOk();
        }

        // الملف نفسه مرة ثانية يُرفض كله
        $upload()->assertSessionHasErrors('file');
        $this->assertSame(3, Task::count());
    }

    #[Test]
    public function row_delete_stays_on_the_page_and_removes_project_files(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::fake('local');
        $user = $this->userWith([...self::ALL, 'work.projects.edit', 'work.projects.delete']);
        $project = Project::create(['name' => 'للحذف', 'code' => 'DEL-1', 'status' => 'planning', 'start_date' => now(), 'end_date' => now()->addMonth(), 'manager_id' => $user->id]);
        $file = ProjectAttachment::create(['project_id' => $project->id, 'filename' => 'a.pdf', 'original_filename' => 'a.pdf', 'file_path' => 'x/a.pdf', 'mime_type' => 'application/pdf', 'file_size' => 1, 'uploaded_by' => $user->id]);
        \Illuminate\Support\Facades\Storage::disk($file->storageDisk())->put('x/a.pdf', 'x');
        $disk = $file->storageDisk();

        $this->from('/projects/costs')->delete(route('work.projects.attachments.destroy', [$project, $file]))->assertRedirect('/projects/costs');
        $this->assertNull(ProjectAttachment::find($file->id));
        \Illuminate\Support\Facades\Storage::disk($disk)->assertMissing('x/a.pdf');

        $this->from('/projects/reports')->delete(route('work.projects.destroy', $project))->assertRedirect('/projects/reports');
        $this->assertSoftDeleted($project);
    }

    #[Test]
    public function old_work_urls_redirect_to_projects(): void
    {
        $this->userWith(self::ALL);
        foreach (['/work/pm' => '/projects/overview', '/work/pm/projects?tab=gantt' => '/projects/phases?tab=gantt', '/work/pm/costs' => '/projects/costs', '/work/projects' => '/projects', '/work/projects/7/edit' => '/projects/7/edit'] as $old => $new) {
            $this->get($old)->assertStatus(301)->assertRedirect($new);
        }
    }
}
