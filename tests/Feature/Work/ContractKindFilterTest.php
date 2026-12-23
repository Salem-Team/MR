<?php

namespace Tests\Feature\Work;

use App\Models\Client;
use App\Models\Finance\PriceQuote;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** صفحة العقود: العقد النهائي وعقد 3D (عرض السعر بعرضه الفني) كل منهما منفصل. */
class ContractKindFilterTest extends TestCase
{
    #[Test]
    public function final_tabs_split_by_type_and_client_contract_requires_it(): void
    {
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        $tenant = Tenant::query()->value('id');
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active', 'tenant_id' => $tenant]);
        $admin->syncRoles([Role::where('slug', 'admin')->value('id')]);
        $admin->clearPermissionSlugsCache();
        $c = Client::create(['tenant_id' => $tenant, 'name' => 'عميل', 'phone' => '01000000001', 'email' => uniqid().'@e.com', 'status' => 'prospect']);
        $this->actingAs($admin, 'web');

        $post = fn (array $extra) => $this->post('/work/contracts', ['subject' => 'عقد', 'party_type' => 'client', 'party_id' => $c->id] + $extra);
        $post([])->assertSessionHasErrors('execution_type');
        $post(['execution_type' => 'boq'])->assertSessionHasNoErrors();

        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];
        $props = fn (string $q) => $this->get('/work/contracts'.$q, $headers)->assertOk()->json('props');
        $p = $props('');
        $this->assertSame('boq', $p['kind']);
        $this->assertSame(1, $p['stats']['total']);
        $this->assertSame([], $props('?kind=cost_plus')['contracts']['data']);
    }

    #[Test]
    public function three_d_tab_lists_only_offers_and_needs_quote_permission(): void
    {
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        $tenant = Tenant::query()->value('id');
        $user = function (string $slug) use ($tenant): User {
            $u = User::factory()->create(['role' => $slug, 'status' => 'active', 'tenant_id' => $tenant]);
            $u->syncRoles([Role::where('slug', $slug)->value('id')]);
            $u->clearPermissionSlugsCache();

            return $u;
        };
        $admin = $user('admin');
        $c = Client::create(['tenant_id' => $tenant, 'name' => 'عميل', 'phone' => '01000000000', 'email' => uniqid().'@e.com', 'status' => 'prospect']);
        $quote = fn (?array $offer) => PriceQuote::create([
            'tenant_id' => $tenant, 'client_id' => $c->id, 'client_name' => $c->name, 'items' => [], 'total' => 100,
            'currency' => 'EGP', 'status' => 'draft', 'quote_date' => now(), 'offer' => $offer, 'created_by' => $admin->id,
        ]);
        $offer = $quote(['project' => 'شقة']);
        $quote(null);

        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];
        $props = fn () => $this->get('/work/contracts?kind=3d', $headers)->assertOk()->json('props');

        $this->actingAs($admin, 'web');
        $p = $props();
        $this->assertSame('3d', $p['kind']);
        $this->assertSame([$offer->id], array_column($p['contracts']['data'], 'id'));
        $this->assertSame(1, $p['stats']['total']);
        // عقد 3D لا يظهر في «المقايسات» تحت إدارة العمل، ورابطه القديم يرجع لعقود الـCRM
        $finance = $this->get('/finance/price-quotes', $headers)->assertOk()->json('props');
        $this->assertStringNotContainsString('"id":'.$offer->id.',', json_encode($finance['quotes'] ?? $finance['priceQuotes']));
        $this->get("/finance/price-quotes/{$offer->id}")->assertRedirect(route('finance.price-quotes.show', [$offer, 'return' => 'contracts']));
        $this->delete("/finance/price-quotes/{$offer->id}?return=contracts")->assertRedirect(route('work.contracts.index', ['kind' => '3d']));

        $blind = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $tenant]);
        $role = Role::create(['name' => 'contracts only', 'slug' => 'contracts_only_test', 'tenant_id' => $tenant]);
        $role->permissions()->sync(\App\Models\Permission::where('slug', 'work.contracts.view')->pluck('id'));
        $blind->syncRoles([$role->id]);
        $blind->clearPermissionSlugsCache();
        $this->actingAs($blind, 'web');
        $p = $props();
        $this->assertSame('cost_plus', $p['kind']);
        $this->assertFalse($p['canView3d']);
    }
}
