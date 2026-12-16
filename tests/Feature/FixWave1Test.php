<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\Deal;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SupplyOrder;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FixWave1Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function user(string $slug, array $extraPerms = []): User
    {
        $user = User::factory()->create(['role' => $slug, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([Role::where('slug', $slug)->value('id')]);
        if ($extraPerms) {
            $role = Role::create(['name' => 'r'.uniqid(), 'slug' => 'r'.uniqid(), 'tenant_id' => $user->tenant_id]);
            $role->permissions()->attach(Permission::whereIn('slug', $extraPerms)->pluck('id'));
            $user->roles()->attach($role->id);
        }
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function client(?User $assignee = null): Client
    {
        return Client::create(['tenant_id' => Tenant::query()->value('id'), 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect', 'assigned_to' => $assignee?->id]);
    }

    #[Test]
    public function legacy_assign_is_admin_only(): void
    {
        $mod = $this->user('moderator');
        $other = $this->user('sales');
        $c = $this->client($mod);

        $this->actingAs($mod, 'web')->patchJson(route('clients.assign', $c), ['assigned_to' => $other->id])->assertForbidden();
        $this->assertSame($mod->id, (int) $c->fresh()->assigned_to);

        $this->actingAs($this->user('admin'), 'web')->patch(route('clients.assign', $c), ['assigned_to' => $other->id])->assertSessionHasNoErrors();
        $this->assertSame($other->id, (int) $c->fresh()->assigned_to);
    }

    #[Test]
    public function transfer_to_sales_route_is_gone(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('clients.transfer-to-sales'));
    }

    #[Test]
    public function money_blind_gets_no_deal_values_and_only_visible_clients_on_crm_dashboard(): void
    {
        $sales = $this->user('sales', ['crm.deals.view']);
        $mine = $this->client($sales);
        $this->client($this->user('moderator'));
        Deal::create(['tenant_id' => $mine->tenant_id, 'client_id' => $mine->id, 'title' => 'x', 'value' => 900, 'currency' => 'EGP', 'stage' => 'won', 'expected_close_date' => today()->addDay()]);
        $h = ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];

        $r = $this->actingAs($sales, 'web')->get('/crm/dashboard', $h)->assertOk();
        $r->assertJsonPath('props.deals.won_value', null)->assertJsonPath('props.deals.open_value', null)->assertJsonPath('props.clients.total', 1);
        $this->assertStringNotContainsString('900', json_encode($r->json('props')));

        $viewer = $this->user('admin');
        $this->actingAs($viewer, 'web')->get('/crm/dashboard', $h)->assertJsonPath('props.deals.won_value', 900)->assertJsonPath('props.clients.total', 2);
    }

    #[Test]
    public function money_blind_cannot_export_client_or_open_client_statement(): void
    {
        $sales = $this->user('sales', ['clients.export', 'finance.reports.view']);
        $c = $this->client($sales);
        $this->actingAs($sales, 'web')->get(route('clients.export-client', $c))->assertForbidden();
        $this->actingAs($sales, 'web')->get(route('finance.reports.client-statement', ['client_id' => $c->id]))->assertForbidden();
    }

    #[Test]
    public function cancel_after_finance_moved_order_is_rejected(): void
    {
        $tech = $this->user('technical_office');
        $c = $this->client();
        ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => 'materials', 'user_id' => $tech->id, 'assigned_at' => now()]);
        $o = SupplyOrder::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'number' => 'SO-'.uniqid(), 'status' => 'ordered', 'requested_at' => now()]);

        $this->actingAs($tech, 'web')->patchJson("/technical-office/supply-orders/{$o->id}", ['status' => 'cancelled'])
            ->assertStatus(422)->assertJsonValidationErrors(['status' => 'لا يمكن تغيير حالة الأمر']);
        $this->assertSame('ordered', $o->fresh()->status);
    }

    #[Test]
    public function technical_office_orders_flag_only_old_open_orders_as_delayed(): void
    {
        $admin = $this->user('admin');
        $c = $this->client();
        foreach (['old' => ['requested', 8], 'new' => ['ordered', 1], 'done' => ['received', 30]] as $number => [$status, $days]) {
            SupplyOrder::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'number' => $number, 'status' => $status, 'requested_at' => now()->subDays($days)]);
        }
        $h = ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];

        $orders = $this->actingAs($admin, 'web')->get('/technical-office/shortages?tab=orders', $h)->assertOk()->json('props.orders');

        $this->assertSame(['done' => false, 'new' => false, 'old' => true], array_column($orders, 'is_delayed', 'number'));
    }
}
