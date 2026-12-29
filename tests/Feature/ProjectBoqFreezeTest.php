<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientBoq;
use App\Models\Contract;
use App\Models\Permission;
use App\Models\Project;
use App\Models\ProjectBoq;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Work\ProjectFromContractService;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProjectBoqFreezeTest extends TestCase
{
    private const ALL = ['work.projects.view', 'work.projects.boq_freeze', 'clients.boq.view'];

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

    private function contractProject(bool $withBoq = true, bool $withItems = true): Project
    {
        $client = Client::create(['name' => 'عميل '.uniqid(), 'email' => uniqid().'@example.com', 'status' => 'active']);
        $contract = Contract::create([
            'tenant_id' => $client->tenant_id, 'contract_number' => 'CNT-BF-'.uniqid(), 'subject' => 'عقد', 'title' => 'تشطيب',
            'client_id' => $client->id, 'party_type' => 'client', 'party_id' => $client->id, 'type' => 'service',
            'value' => 1000, 'currency' => 'EGP', 'status' => 'active', 'execution_type' => 'lump_sum',
        ]);
        // المقايسة بعد فتح المشروع: الفتح نفسه يجمّد المقايسة المسعّرة (ProjectCostCenterJourneyTest)
        $project = app(ProjectFromContractService::class)->create($contract, null);
        if ($withBoq) {
            $boq = ClientBoq::create(['tenant_id' => $client->tenant_id, 'client_id' => $client->id, 'number' => 'BOQ-1', 'issued_at' => '2026-12-01', 'status' => 'issued', 'admin_pct' => 10, 'vat_pct' => 14, 'discount' => 4]);
            if ($withItems) {
                $boq->items()->create(['group_no' => 1, 'group_name' => 'هدم', 'description' => 'هدم حوائط', 'unit' => 'م2', 'qty' => 10, 'unit_price' => 100, 'sort' => 0, 'extra' => ['x' => 'y']]);
            }
        }

        return $project;
    }

    private function freeze(Project $project)
    {
        return $this->from(route('work.projects.show', $project))->post(route('work.projects.boq.freeze', $project));
    }

    private function cost(Project $project, mixed $value)
    {
        return $this->from(route('work.projects.show', $project))->patch(route('work.projects.boq.estimated-cost', $project), ['estimated_cost' => $value]);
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
    public function freeze_copies_items_and_total_and_later_boq_edits_do_not_change_it(): void
    {
        $this->userWith(self::ALL);
        $project = $this->contractProject();

        $this->freeze($project)->assertSessionHasNoErrors();

        $snapshot = ProjectBoq::sole();
        $this->assertSame('BOQ-1', $snapshot->number);
        // 1000 + 10% = 1100، ضريبة 14% = 154، خصم 4
        $this->assertEquals(1250, $snapshot->total);
        $this->assertSame('هدم حوائط', $snapshot->items[0]['description']);
        $this->assertSame(['x' => 'y'], $snapshot->items[0]['extra']);
        $this->assertSame(1, ClientActivity::where('subject_type', 'Project')->where('description', 'like', 'تم تجميد المقايسة%')->count());

        $project->client->boq->items()->delete();
        $project->client->boq->update(['discount' => 500]);

        $this->assertEquals(1250, $snapshot->fresh()->total);
        $this->assertCount(1, $snapshot->fresh()->items);
        $this->assertEquals(1250, $this->showProps($project)['projectBoq']['snapshot']['total']);
    }

    #[Test]
    public function refreeze_adds_a_row_and_keeps_old_one_and_estimated_cost(): void
    {
        $this->userWith(self::ALL);
        $project = $this->contractProject();
        $this->freeze($project);
        $this->cost($project, 900)->assertSessionHasNoErrors();
        $this->assertEquals(900, ProjectBoq::sole()->estimated_cost);

        $project->client->boq->update(['discount' => 54]);
        $this->freeze($project)->assertSessionHasNoErrors();

        $this->assertSame(2, ProjectBoq::count());
        $snapshot = $this->showProps($project)['projectBoq']['snapshot'];
        $this->assertEquals(1200, $snapshot['total']);
        $this->assertEquals(900, $snapshot['estimated_cost']);

        $this->cost($project, null)->assertSessionHasNoErrors();
        $this->assertNull(ProjectBoq::latest('id')->first()->estimated_cost);
        $this->cost($project, -1)->assertSessionHasErrors('estimated_cost');
    }

    #[Test]
    public function refuses_without_boq_or_items_or_contract_or_snapshot(): void
    {
        $this->userWith(self::ALL);
        foreach ([$this->contractProject(false), $this->contractProject(true, false)] as $project) {
            $this->freeze($project)->assertSessionHasErrors('boq');
            $this->cost($project, 5)->assertSessionHasErrors('boq');
        }

        $plain = $this->contractProject();
        Contract::where('project_id', $plain->id)->update(['project_id' => null]);
        $this->freeze($plain)->assertNotFound();
        $this->assertArrayNotHasKey('projectBoq', $this->showProps($plain));
        $this->assertSame(0, ProjectBoq::count());
    }

    #[Test]
    public function both_actions_need_freeze_permission_boq_view_and_project_access(): void
    {
        $this->userWith(self::ALL);
        $project = $this->contractProject();
        $this->freeze($project);

        foreach (self::ALL as $missing) {
            $this->userWith(array_values(array_diff(self::ALL, [$missing])));
            // JSON: طلب الويب العادي المرفوض بالـ middleware يُعاد توجيهه (302) بدل 403
            $this->postJson(route('work.projects.boq.freeze', $project))->assertForbidden();
            $this->patchJson(route('work.projects.boq.estimated-cost', $project), ['estimated_cost' => 5])->assertForbidden();
        }
        $this->assertSame(1, ProjectBoq::count());
        $this->assertNull(ProjectBoq::sole()->estimated_cost);
    }

    #[Test]
    public function snapshot_is_not_sent_without_boq_view(): void
    {
        $this->userWith(self::ALL);
        $project = $this->contractProject();
        $this->freeze($project);

        $this->userWith(['work.projects.view', 'work.projects.boq_freeze']);
        $props = $this->showProps($project);
        $this->assertArrayNotHasKey('projectBoq', $props);
        $this->assertStringNotContainsString('هدم حوائط', json_encode($props, JSON_UNESCAPED_UNICODE));

        $this->userWith(['work.projects.view', 'clients.boq.view']);
        $this->assertFalse($this->showProps($project)['projectBoq']['canFreeze']);
    }

    #[Test]
    public function project_of_another_tenant_is_refused(): void
    {
        $this->userWith(self::ALL);
        $project = $this->contractProject();
        $other = Tenant::create(['name' => 'other', 'slug' => 'other-'.uniqid()]);
        $project->forceFill(['tenant_id' => $other->id])->saveQuietly();

        $this->freeze($project)->assertNotFound();
        $this->assertSame(0, ProjectBoq::withoutGlobalScopes()->count());
    }
}
