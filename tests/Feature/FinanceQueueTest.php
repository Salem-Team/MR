<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientAssignment;
use App\Models\ClientMaterial;
use App\Models\Role;
use App\Models\SupplyOrder;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SystemNotification;
use App\Services\ClientWorkflowService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FinanceQueueTest extends TestCase
{
    use \Tests\Concerns\MakesDepartmentManager;

    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        \App\Models\Warehouse::create(['tenant_id' => Tenant::query()->value('id'), 'name' => 'رئيسي', 'code' => 'W1', 'is_active' => true]);
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class); // الاستلام بسعر يرحّل قيد المخزون
        \App\Models\Finance\ChartOfAccount::query()->withoutGlobalScopes()->update(["tenant_id" => Tenant::query()->value("id")]);
        \App\Models\Finance\FiscalPeriod::create(["tenant_id" => Tenant::query()->value("id"), "period_name" => now()->format("Y-m"), "start_date" => now()->startOfMonth(), "end_date" => now()->endOfMonth(), "fiscal_year" => now()->year, "period_number" => now()->month, "status" => "Open"]);
    }

    private function user(string $slug): User
    {
        $user = User::factory()->create(['role' => $slug, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([Role::where('slug', $slug)->value('id')]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function client(string $name, ?User $holder, string $stage = 'offer'): Client
    {
        $c = Client::create(['tenant_id' => Tenant::query()->value('id'), 'name' => $name, 'email' => uniqid().'@example.com', 'status' => 'prospect']);
        ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => $stage, 'user_id' => $holder?->id, 'assigned_at' => now()]);

        return $c;
    }

    private function order(Client $c, string $status = 'requested'): SupplyOrder
    {
        $o = SupplyOrder::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'number' => 'SO-'.uniqid(), 'status' => $status, 'requested_at' => now()]);
        ClientMaterial::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'name' => 'جبس', 'quantity' => 75, 'unit' => 'م2', 'availability' => 'unavailable', 'available_qty' => 0, 'supply_order_id' => $o->id]);

        return $o;
    }

    #[Test]
    public function queue_lists_only_my_offer_stage_clients(): void
    {
        $me = $this->user('accountant');
        $other = $this->user('accountant');
        $mine = $this->client('عميلي', $me);
        $this->client('عميل غيري', $other);
        $this->client('عميل مرحلة اخرى', $me, 'materials');

        $names = collect($this->actingAs($me, 'web')->get('/finance/workflow-queue')->assertOk()->viewData('page')['props']['clients'])->pluck('name');
        $this->assertSame(['عميلي'], $names->all());

        $all = $this->actingAs($this->user('admin'), 'web')->get('/finance/workflow-queue')->viewData('page')['props']['clients'];
        $this->assertCount(2, $all);
        $this->assertSame($mine->id, collect($all)->firstWhere('name', 'عميلي')['id']);
    }

    #[Test]
    public function queue_shows_materials_and_supply_order_status(): void
    {
        $me = $this->user('accountant');
        $c = $this->client('عميلي', $me);
        $this->order($c, 'ordered');

        $props = $this->actingAs($me, 'web')->get('/finance/workflow-queue')->viewData('page')['props'];
        $row = $props['clients'][0];
        $this->assertSame('جبس', $row['materials'][0]['name']);
        $c->update(['phone' => '01000000000']);
        $order = $this->actingAs($me, 'web')->get('/finance/workflow-queue')->viewData('page')['props']['orders'][0];
        $this->assertSame([$c->id, '01000000000'], [$order['code'], $order['phone']]);
        $this->assertSame('ordered', $row['supply_orders'][0]['status']);
        $this->assertNotNull($row['received_at']);
        $this->assertCount(1, $props['orders']);
        $this->assertStringNotContainsString('price', json_encode($row));
    }

    #[Test]
    public function finance_can_move_supply_order_to_ordered_but_technical_office_cannot(): void
    {
        $fin = $this->user('accountant');
        $tech = $this->user('technical_office');
        $c = $this->client('عميلي', $fin);
        $o = $this->order($c);

        $this->actingAs($tech, 'web')->patchJson("/finance/supply-orders/{$o->id}/order")->assertForbidden();
        $this->actingAs($tech, 'web')->getJson('/finance/workflow-queue')->assertForbidden();
        $this->assertSame('requested', $o->fresh()->status);

        $this->actingAs($fin, 'web')->patch("/finance/supply-orders/{$o->id}/order")->assertRedirect();
        $this->assertSame('ordered', $o->fresh()->status);
        $this->assertTrue(ClientActivity::where('client_id', $c->id)->where('action', 'supply_order_ordered')->exists());

        $this->actingAs($fin, 'web')->patch("/finance/supply-orders/{$o->id}/order")->assertSessionHasErrors('status');
    }

    #[Test]
    public function finance_can_receive_ordered_supply_order_only(): void
    {
        $fin = $this->user('accountant');
        $c = $this->client('عميلي', $fin);
        $o = $this->order($c);

        $this->actingAs($fin, 'web')->patch("/finance/supply-orders/{$o->id}/receive")->assertSessionHasErrors('status');
        $o->update(['status' => 'ordered']);
        $m = ClientMaterial::where('supply_order_id', $o->id)->firstOrFail();
        $this->actingAs($fin, 'web')->patch("/finance/supply-orders/{$o->id}/receive", ['supplier_id' => \App\Models\Supplier::create(['tenant_id' => $c->tenant_id, 'name' => 'مورد'])->id, 'unit_costs' => [$m->id => 10]])->assertRedirect();
        $o->refresh();
        $this->assertSame('received', $o->status);
        $this->assertNotNull($o->received_at);
        $this->assertTrue(ClientActivity::where('client_id', $c->id)->where('action', 'supply_order_received')->exists());
    }

    #[Test]
    public function supply_order_creation_notifies_finance(): void
    {
        Notification::fake();
        $fin = $this->user('accountant');
        $tech = $this->user('technical_office');
        $c = $this->client('عميل التوريد', $tech, 'materials');
        ClientMaterial::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'name' => 'جبس', 'quantity' => 75, 'unit' => 'م2', 'availability' => 'unavailable', 'available_qty' => 0]);

        $this->actingAs($tech, 'web')->post("/technical-office/{$c->id}/supply-order")->assertRedirect();

        Notification::assertSentTo($fin, SystemNotification::class, fn ($n) => str_contains($n->toArray($fin)['message'], 'عميل التوريد'));
    }

    #[Test]
    public function opening_offer_stage_notifies_assignee(): void
    {
        Notification::fake();
        $fin = $this->makeManager($this->user('accountant'), 'accounts');
        $tech = $this->user('technical_office');
        $c = $this->client('عميل العرض', $tech, 'materials');
        ClientMaterial::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'name' => 'جبس', 'quantity' => 1, 'unit' => 'م2', 'availability' => 'available', 'available_qty' => 1]);

        app(ClientWorkflowService::class)->complete($c, $tech, 'materials');

        Notification::assertSentTo($fin, SystemNotification::class, fn ($n) => $n->toArray($fin)['message'] === 'مرحلة «التسعير» للعميل عميل العرض');
    }

    #[Test]
    public function non_finance_gets_403(): void
    {
        $o = $this->order($this->client('ع', null));
        foreach (['technical_office', 'sales', 'moderator'] as $role) {
            $u = $this->user($role);
            $this->actingAs($u, 'web')->getJson('/finance/workflow-queue')->assertForbidden();
            $this->actingAs($u, 'web')->patchJson("/finance/supply-orders/{$o->id}/receive")->assertForbidden();
        }
    }
}
