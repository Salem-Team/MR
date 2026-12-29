<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\ClientBoq;
use App\Models\Contract;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkflowStage;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** مرحلة «التسعير» بين «حصر الكمية» و«العرض»: للحسابات، ومالية. */
class ClientBoqPricingStageTest extends TestCase
{
    private int $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        $this->tenant = (int) Tenant::query()->value('id');
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create(['role' => $slug, 'status' => 'active', 'tenant_id' => $this->tenant]);
        $user->syncRoles([Role::where('slug', $slug)->value('id')]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function clientAt(string $stage, User $holder): Client
    {
        $c = Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل التسعير', 'phone' => '01000000000', 'status' => 'prospect']);
        ClientAssignment::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'stage' => $stage, 'user_id' => $holder->id, 'assigned_at' => now()]);

        return $c;
    }

    #[Test]
    public function the_accountant_prices_the_boq_and_only_then_finishes_the_stage(): void
    {
        $accountant = $this->userWithRole('accountant');
        $c = $this->clientAt('boq_pricing', $accountant);
        $this->actingAs($accountant, 'web');
        $queue = $this->get(route('finance.workflow-queue'), ['X-Inertia' => 'true', 'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk()->json('props.clients');
        $this->assertSame([[$c->id, 'التسعير']], array_map(fn ($r) => [$r['id'], $r['stage']], $queue));
        $complete = fn () => $this->postJson(route('clients.workflow.complete', $c), ['stage' => 'boq_pricing']);
        $boq = fn (float $price) => $this->put("/leads/{$c->id}/boq", ['status' => 'draft', 'admin_pct' => 0, 'vat_pct' => 0, 'items' => [
            ['group_no' => 1, 'group_name' => 'أعمال', 'description' => 'بند', 'unit' => 'م2', 'qty' => 2, 'unit_price' => $price],
        ]])->assertSessionHasNoErrors();

        // كميات حصر المكتب الفني تصل للمحاسب بلا سعر، ولا تُحفظ بمجرد الفتح
        $c->materials()->create(['tenant_id' => $this->tenant, 'name' => 'سيراميك', 'spec' => '60×60', 'quantity' => 12.5, 'unit' => 'م2', 'availability' => 'available']);
        $items = $this->get("/leads/{$c->id}/boq", ['X-Inertia' => 'true', 'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk()->json('props.boq.items');
        $this->assertEquals([['سيراميك 60×60', 'م2', 12.5, 0]], array_map(fn ($i) => [$i['description'], $i['unit'], $i['qty'], $i['unit_price']], $items));
        $this->assertFalse($c->boq()->exists());
        $complete()->assertJsonValidationErrors('stage');
        $boq(0);
        $complete()->assertJsonValidationErrors('stage');
        $boq(50);
        $complete()->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('offer', $c->assignments()->whereNull('completed_at')->value('stage'));
    }

    #[Test]
    public function pricing_is_hidden_from_money_blind_users(): void
    {
        $office = $this->userWithRole('technical_office');

        $this->assertNotContains('boq_pricing', app(\App\Services\ClientWorkflowService::class)->visibleStages($office, $this->tenant));
        $this->assertContains('boq_pricing', app(\App\Services\ClientWorkflowService::class)->visibleStages($this->userWithRole('accountant'), $this->tenant));
    }

    #[Test]
    public function a_contracted_client_finishes_the_offer_stage_without_a_quote(): void
    {
        $admin = $this->userWithRole('admin');
        $c = $this->clientAt('offer', $admin);
        $this->actingAs($admin, 'web');
        $complete = fn () => $this->postJson(route('clients.workflow.complete', $c), ['stage' => 'offer']);

        $complete()->assertJsonValidationErrors('stage');
        Contract::withoutEvents(fn () => Contract::create([
            'tenant_id' => $this->tenant, 'client_id' => $c->id, 'contract_number' => 'C-TEST', 'subject' => 'عقد', 'party_type' => 'client', 'party_id' => $c->id,
            'value' => 100, 'status' => 'active', 'execution_type' => 'boq',
        ]));
        $complete()->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($c->assignments()->whereNull('completed_at')->first());
    }

    #[Test]
    public function the_migration_splits_customised_stages_once(): void
    {
        WorkflowStage::materialize($this->tenant);
        WorkflowStage::where('tenant_id', $this->tenant)->where('key', 'boq_pricing')->delete();
        WorkflowStage::where('tenant_id', $this->tenant)->where('key', 'materials')->update(['name' => 'المقايسة']);
        WorkflowStage::where('tenant_id', $this->tenant)->where('key', 'offer')->update(['position' => 8]);

        $migration = require database_path('migrations/2026_12_28_130000_split_boq_pricing_stage.php');
        $migration->up();
        $migration->up();

        $rows = WorkflowStage::where('tenant_id', $this->tenant)->orderBy('position')->get();
        $this->assertSame(['materials', 'boq_pricing', 'offer'], $rows->pluck('key')->slice(-3)->values()->all());
        $this->assertSame('حصر الكمية', $rows->firstWhere('key', 'materials')->name);
        $this->assertSame($rows->count(), $rows->pluck('position')->unique()->count());
        $this->assertTrue($this->userWithRole('accountant')->hasPermission('clients.boq.edit'));
    }
}
