<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientBoq;
use App\Models\Finance\Estimate;
use App\Models\Finance\PriceQuote;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientShowQuotesEstimatesTabsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function showProps(Client $client, User $user): array
    {
        $this->actingAs($user, 'web');
        $response = $this->get(route('clients.show', $client), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);
        $response->assertOk();

        return $this->inertiaPageFromTestResponse($response)['props'];
    }

    #[Test]
    public function show_includes_price_quotes_and_estimates_only_when_permitted(): void
    {
        $client = Client::create(['name' => 'Lead', 'email' => 'l@test.com', 'phone' => '+1', 'address' => 'A', 'status' => 'active']);
        PriceQuote::create(['client_id' => $client->id, 'client_name' => 'Lead', 'status' => 'draft', 'quote_date' => now(), 'total' => 100, 'currency' => 'EGP']);
        Estimate::create(['client_id' => $client->id, 'client_name' => 'Lead', 'estimate_number' => 'EST-T-1', 'status' => 'draft', 'estimate_date' => now(), 'total' => 50, 'currency' => 'EGP']);

        $admin = User::where('email', 'admin@demo.com')->first();
        $admin->syncRoles([Role::where('slug', 'admin')->first()->id]);
        $admin->clearPermissionSlugsCache();

        $props = $this->showProps($client, $admin);
        $this->assertCount(1, $props['priceQuotes']);
        $this->assertCount(1, $props['estimates']);

        // مقايسة رحلة العميل تظهر في نفس التاب بإجماليها
        $boq = ClientBoq::create(['client_id' => $client->id, 'number' => 'Q-T-1', 'status' => 'issued', 'admin_pct' => 10, 'vat_pct' => 0, 'discount' => 0]);
        $boq->items()->create(['group_no' => 1, 'group_name' => 'دهانات', 'sort' => 1, 'description' => 'دهان', 'unit' => 'م2', 'qty' => 2, 'unit_price' => 100]);
        $props = $this->showProps($client, $admin);
        $this->assertSame(2, $props['stats']['estimates_count']);
        $this->assertSame('Q-T-1', $props['estimates'][0]['number']);
        $this->assertEquals(220, $props['estimates'][0]['total']);
        $this->assertSame(1, $props['stats']['price_quotes_count']);

        $role = Role::create(['name' => 'Clients Only', 'slug' => 'clients-only-test', 'is_system' => false, 'is_active' => true]);
        $role->permissions()->sync(\App\Models\Permission::whereIn('slug', ['clients.view', 'leads.view'])->pluck('id'));
        $limited = User::factory()->create(['role' => 'manager', 'status' => 'active']);
        $limited->syncRoles([$role->id]);
        $limited->clearPermissionSlugsCache();

        $props = $this->showProps($client, $limited);
        $this->assertArrayNotHasKey('priceQuotes', $props);
        $this->assertArrayNotHasKey('estimates', $props);
    }
}
