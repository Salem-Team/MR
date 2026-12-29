<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Contract;
use App\Models\Finance\Invoice;
use App\Models\Permission;
use App\Models\Project;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Work\ProjectFromContractService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProjectFromContractTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function userWith(array $slugs): User
    {
        $role = Role::create(['name' => 'r'.uniqid(), 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
        $user = User::factory()->create(['role' => 'manager', 'status' => 'active', 'tenant_id' => (int) Tenant::query()->value('id')]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();
        $this->actingAs($user, 'web');

        return $user;
    }

    private function contract(array $attrs = []): Contract
    {
        $client = Client::create(['name' => 'عميل '.uniqid(), 'email' => uniqid().'@example.com', 'status' => 'active']);

        return Contract::create(array_merge([
            'tenant_id' => $client->tenant_id,
            'contract_number' => 'CNT-PF-'.uniqid(),
            'subject' => 'عقد تنفيذ',
            'title' => 'تشطيب فيلا',
            'client_id' => $client->id,
            'party_type' => 'client',
            'party_id' => $client->id,
            'type' => 'service',
            'value' => 2300000,
            'currency' => 'EGP',
            'start_date' => '2026-10-01',
            'end_date' => '2027-01-25',
            'status' => 'active',
            'execution_type' => 'lump_sum',
        ], $attrs));
    }

    private function invoiceFor(Contract $contract): Invoice
    {
        return Invoice::create([
            'tenant_id' => $contract->tenant_id,
            'invoice_number' => 'INV-'.uniqid(),
            'client_id' => $contract->client_id,
            'client_name' => 'عميل',
            'contract_id' => $contract->id,
            'issue_date' => '2026-10-01',
            'due_date' => '2026-11-01',
            'subtotal' => 100,
            'total' => 100,
            'status' => 'draft',
        ]);
    }

    private function service(): ProjectFromContractService
    {
        return app(ProjectFromContractService::class);
    }

    private function autoOn(): void
    {
        SystemSetting::instance()->update(['auto_create_project_from_contract' => true]);
    }

    /** @return array<string, mixed> */
    private function showProps(Project $project): array
    {
        $response = $this->get(route('work.projects.show', $project), [
            'X-Inertia' => 'true', 'X-Inertia-Version' => 'test',
            'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest',
        ])->assertOk();

        return $this->inertiaPageFromTestResponse($response)['props'];
    }

    #[Test]
    public function creates_project_and_links_contract_and_invoices(): void
    {
        $contract = $this->contract();
        $invoice = $this->invoiceFor($contract);

        $project = $this->service()->create($contract, null);

        $this->assertSame('تشطيب فيلا', $project->name);
        $this->assertSame('planning', $project->status);
        $this->assertSame((int) $contract->client_id, (int) $project->client_id);
        $this->assertSame('2026-10-01', $project->start_date->format('Y-m-d'));
        $this->assertEquals(['fees' => 0, 'honorarium' => 0, 'total' => 2300000], $project->budget);
        $this->assertSame($project->id, $contract->fresh()->project_id);
        $this->assertSame($project->id, $invoice->fresh()->project_id);
    }

    #[Test]
    public function rejects_draft_or_no_execution_type_or_no_client(): void
    {
        foreach ([['status' => 'draft'], ['execution_type' => null], ['client_id' => null, 'party_type' => 'other']] as $attrs) {
            try {
                $this->service()->create($this->contract($attrs), null);
                $this->fail('expected ValidationException');
            } catch (ValidationException) {
            }
        }
        $this->assertSame(0, Project::count());
    }

    #[Test]
    public function second_call_creates_nothing(): void
    {
        $contract = $this->contract();
        $stale = Contract::find($contract->id);
        $this->service()->create($contract, null);

        try {
            $this->service()->create($stale, null);
            $this->fail('expected ValidationException');
        } catch (ValidationException) {
        }
        $this->assertSame(1, Project::count());
    }

    #[Test]
    public function creates_no_invoice(): void
    {
        $this->service()->create($this->contract(), null);

        $this->assertSame(0, Invoice::count());
    }

    #[Test]
    public function auto_off_by_default(): void
    {
        $this->contract();

        $this->assertFalse(SystemSetting::autoCreateProjectFromContract());
        $this->assertSame(0, Project::count());
    }

    #[Test]
    public function auto_on_creates_on_activation(): void
    {
        $this->autoOn();
        $contract = $this->contract(['status' => 'draft']);
        $this->assertSame(0, Project::count());

        $contract->update(['status' => 'active']);
        $contract->update(['description' => 'x']);

        $this->assertSame(1, Project::count());
        $this->assertSame(Project::query()->value('id'), $contract->fresh()->project_id);
    }

    #[Test]
    public function auto_failure_does_not_block_save(): void
    {
        $this->autoOn();
        Project::creating(fn () => throw new \RuntimeException('boom'));

        $contract = $this->contract();

        $this->assertDatabaseHas('contracts', ['id' => $contract->id, 'project_id' => null]);
        $this->assertSame(0, Project::count());
    }

    #[Test]
    public function button_route_opens_project(): void
    {
        $this->userWith(['work.projects.create', 'work.projects.view', 'work.contracts.view']);
        $contract = $this->contract();

        $response = $this->post(route('work.contracts.open-project', $contract));

        $response->assertRedirect(route('work.projects.show', Project::firstOrFail()));
    }

    #[Test]
    public function button_route_forbidden_without_permission(): void
    {
        $contract = $this->contract();
        foreach ([['work.contracts.view'], ['work.projects.create']] as $slugs) {
            $this->userWith($slugs);
            $this->post(route('work.contracts.open-project', $contract), [], ['Accept' => 'application/json'])->assertForbidden();
        }
        $this->assertSame(0, Project::count());
    }

    #[Test]
    public function update_without_new_fields_keeps_them(): void
    {
        $this->userWith(['work.contracts.view', 'work.contracts.edit']);
        $contract = $this->contract(['execution_type' => 'cost_plus', 'fee_percent' => 15]);

        $this->put(route('work.contracts.update', $contract), [
            'contract_number' => $contract->contract_number,
            'subject' => 'معدل',
            'party_type' => 'client',
            'party_id' => $contract->client_id,
            'type' => 'service',
            'status' => 'active',
        ])->assertSessionHasNoErrors();
        $this->putJson(route('api.contracts.update', $contract), ['subject' => 'من الـ API'])->assertOk();

        $contract->refresh();
        $this->assertSame('من الـ API', $contract->subject);
        $this->assertSame('cost_plus', $contract->execution_type);
        $this->assertEquals(15, $contract->fee_percent);
    }

    #[Test]
    public function fee_percent_cleared_for_lump_sum(): void
    {
        $contract = $this->contract(['execution_type' => 'cost_plus', 'fee_percent' => 15]);

        $contract->update(['execution_type' => 'lump_sum']);

        $this->assertNull($contract->fresh()->fee_percent);
    }

    #[Test]
    public function setting_can_be_toggled(): void
    {
        $this->userWith(['settings.system.view', 'settings.system.edit']);

        $this->put(route('system.settings.update'), [
            'reset_file_numbering_per_branch' => false,
            'auto_create_project_from_contract' => true,
        ])->assertSessionHasNoErrors();
        $this->assertTrue(SystemSetting::autoCreateProjectFromContract());

        // طلب لا يحمل المفتاح لا يمسحه
        $this->put(route('system.settings.update'), ['reset_file_numbering_per_branch' => true]);
        $this->assertTrue(SystemSetting::autoCreateProjectFromContract());
    }

    #[Test]
    public function show_has_contract_for_permitted_user(): void
    {
        $this->userWith(['work.projects.view', 'work.contracts.view']);
        $contract = $this->contract(['execution_type' => 'cost_plus', 'fee_percent' => 12]);
        $contract->paymentSchedules()->create(['title' => 'المقدمة', 'amount' => 690000, 'due_date' => '2026-10-01', 'status' => 'paid']);

        $props = $this->showProps($this->service()->create($contract, null));

        $this->assertSame($contract->contract_number, $props['contract']['number']);
        $this->assertEquals(2300000, $props['contract']['value']);
        $this->assertEquals(12, $props['contract']['fee_percent']);
        $this->assertSame('المقدمة', $props['contract']['payment_schedules'][0]['title']);
        $this->assertNotNull($props['contract']['links']['contract']);
    }

    #[Test]
    public function project_takes_unit_data_from_the_client(): void
    {
        $contract = $this->contract();
        $contract->client->update(['unit_type' => 'شقة', 'unit_area' => '150', 'unit_location' => 'المعادي']);
        $project = $this->service()->create($contract->fresh(), null);
        $this->assertSame(['شقة', '150', 'المعادي'], [$project->unit_type, $project->unit_area, $project->city]);
    }

    #[Test]
    public function show_hides_contract_without_permission(): void
    {
        $this->userWith(['work.projects.view']);

        $props = $this->showProps($this->service()->create($this->contract(), null));

        $this->assertNull($props['contract']);
        $this->assertNull($props['project']['budget']);
    }

    #[Test]
    public function contract_project_budget_is_hidden_from_lists_export_api_and_reports(): void
    {
        $user = $this->userWith(['work.projects.view', 'work.projects.export']);
        $linked = $this->service()->create($this->contract(), null);
        $plain = Project::create([
            'tenant_id' => $linked->tenant_id, 'code' => 'PLAIN-1', 'name' => 'مشروع عادي',
            'client_id' => $linked->client_id, 'status' => 'planning', 'start_date' => '2026-10-01',
            'budget' => ['total' => 777],
        ]);
        $totals = fn ($rows, string $key = 'id') => collect($rows)->mapWithKeys(fn ($r) => [$r[$key] => $r['budget']['total'] ?? null]);
        $expected = [$linked->id => null, $plain->id => 777];

        $props = $this->inertiaPageFromTestResponse($this->get(route('work.projects.index'), ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test']))['props'];
        $this->assertEquals($expected, $totals($props['projects']['data'])->all());

        $this->actingAs($user, 'sanctum');
        $this->assertEquals($expected, $totals($this->getJson(route('api.projects.index'))->assertOk()->json('data'))->all());
        $this->assertNull($this->getJson(route('api.projects.show', $linked))->assertOk()->json('budget'));

        $export = app(\App\Services\Export\StructuredListExportService::class)->resolve('projects', [], $user->id);
        $column = array_search('الميزانية', $export['columns'], true);
        $this->assertNotFalse($column);
        $exported = collect($export['rows'])->mapWithKeys(fn ($r) => [$r[0] => $r[$column]]);
        $this->assertSame('', $exported[$linked->id]);
        $this->assertEquals(777, $exported[$plain->id]);

        $report = app(\App\Services\ComprehensiveReportService::class)->getProjectPerformanceReport();
        $this->assertEquals($expected, $totals($report['performance'], 'project_id')->all());
    }

    #[Test]
    public function editing_a_contract_project_keeps_its_budget_total(): void
    {
        $this->userWith(['work.projects.view', 'work.projects.edit', 'work.projects.optional_honorarium']);
        $project = $this->service()->create($this->contract(), null);

        $this->put(route('work.projects.update', $project), [
            'code' => $project->code,
            'name' => 'اسم جديد',
            'client_id' => $project->client_id,
            'status' => 'in_progress',
            'start_date' => '2026-10-01',
            'budget' => ['fees' => 0, 'honorarium' => 0, 'total' => 0],
        ])->assertSessionHasNoErrors();

        $this->assertSame('اسم جديد', $project->fresh()->name);
        $this->assertEquals(2300000, $project->fresh()->budget['total']);
    }

    #[Test]
    public function activate_button_route_activates_draft(): void
    {
        $this->userWith(['work.contracts.view', 'work.contracts.edit']);
        $this->autoOn();
        $contract = $this->contract(['status' => 'draft']);

        $this->post(route('work.contracts.activate', $contract))
            ->assertRedirect(route('work.contracts.show', $contract));

        $this->assertSame('active', $contract->fresh()->status);
        $this->assertSame(1, Project::count());
        $this->assertDatabaseHas('client_activities', ['action' => 'contract_updated']);
    }

    #[Test]
    public function activate_forbidden_without_permission(): void
    {
        $this->userWith(['work.contracts.view']);
        $contract = $this->contract(['status' => 'draft']);

        $this->post(route('work.contracts.activate', $contract), [], ['Accept' => 'application/json'])->assertForbidden();

        $this->assertSame('draft', $contract->fresh()->status);
    }

    #[Test]
    public function activate_rejects_non_draft(): void
    {
        $this->userWith(['work.contracts.view', 'work.contracts.edit']);
        $contract = $this->contract(['status' => 'cancelled']);

        $this->post(route('work.contracts.activate', $contract), [], ['Accept' => 'application/json'])->assertStatus(422);

        $this->assertSame('cancelled', $contract->fresh()->status);
    }
}
