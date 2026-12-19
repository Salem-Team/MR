<?php

namespace Tests\Feature\Crm;

use App\Models\Client;
use App\Models\Deal;
use App\Models\Finance\PriceQuote;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DealCrudTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function headers(): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ];
    }

    private function userWith(array $slugs, ?int $tenantId = null): User
    {
        $tenantId = $tenantId ?? (int) Tenant::query()->value('id');
        $role = Role::create([
            'name' => 'r'.uniqid(),
            'slug' => 'r'.uniqid(),
            'is_system' => false,
            'is_active' => true,
        ]);
        $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
        $user = User::factory()->create([
            'role' => 'manager',
            'status' => 'active',
            'tenant_id' => $tenantId,
        ]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();
        $this->actingAs($user, 'web');

        return $user;
    }

    private function client(?int $tenantId = null): Client
    {
        return Client::create([
            'tenant_id' => $tenantId ?? auth()->user()?->tenant_id,
            'name' => 'عميل صفقة '.uniqid(),
            'email' => uniqid().'@example.com',
            'status' => 'active',
        ]);
    }

    #[Test]
    public function store_creates_deal_and_show_lists_on_client(): void
    {
        $user = $this->userWith([
            'crm.deals.view',
            'crm.deals.create',
            'clients.view',
            'clients.potential.view',
        ]);
        $client = $this->client();

        $this->post(route('crm.deals.store'), [
            'client_id' => $client->id,
            'title' => 'صفقة اختبار',
            'value' => 5000,
            'currency' => 'EGP',
            'stage' => 'proposal',
            'owner_id' => $user->id,
            'expected_close_date' => '2026-06-01',
            'notes' => 'ملاحظة',
        ], $this->headers())->assertRedirect();

        $deal = Deal::where('title', 'صفقة اختبار')->first();
        $this->assertNotNull($deal);
        $this->assertSame('عرض', $deal->stage_label);
        $this->assertSame(5000.0, (float) $deal->value);

        $show = $this->get(route('clients.show', $client), $this->headers());
        $this->assertContains($show->status(), [200, 409]);
        if ($show->status() === 200 && str_contains((string) $show->headers->get('Content-Type'), 'json')) {
            $this->assertTrue($show->json('props.can_deals'));
            $this->assertSame(1, $show->json('props.stats.deals_count'));
        }
    }

    #[Test]
    public function create_requires_permission(): void
    {
        $this->userWith(['crm.deals.view']);
        $client = $this->client();

        $this->post(route('crm.deals.store'), [
            'client_id' => $client->id,
            'title' => 'ممنوع',
            'currency' => 'EGP',
            'stage' => 'qualification',
        ], $this->headers())->assertStatus(403);
    }

    #[Test]
    public function quote_and_contract_must_belong_to_same_client(): void
    {
        $this->userWith(['crm.deals.view', 'crm.deals.create']);
        $clientA = $this->client();
        $clientB = $this->client();
        $quote = PriceQuote::create([
            'tenant_id' => $clientB->tenant_id,
            'quote_number' => 'PQ-D-'.uniqid(),
            'client_id' => $clientB->id,
            'client_name' => $clientB->name,
            'items' => [],
            'subtotal' => 10,
            'tax_enabled' => false,
            'tax_mode' => 'none',
            'document_tax_rate' => 0,
            'tax_amount' => 0,
            'total' => 10,
            'currency' => 'EGP',
            'status' => 'accepted',
            'quote_date' => now()->toDateString(),
        ]);

        $this->post(route('crm.deals.store'), [
            'client_id' => $clientA->id,
            'title' => 'ربط خاطئ',
            'currency' => 'EGP',
            'stage' => 'qualification',
            'price_quote_id' => $quote->id,
        ], $this->headers())->assertStatus(422);
    }

    #[Test]
    public function update_and_delete_work_with_permissions(): void
    {
        $this->userWith(['crm.deals.view', 'crm.deals.create', 'crm.deals.edit', 'crm.deals.delete']);
        $client = $this->client();
        $deal = Deal::create([
            'tenant_id' => $client->tenant_id,
            'client_id' => $client->id,
            'title' => 'للتعديل',
            'currency' => 'EGP',
            'stage' => 'qualification',
            'created_by' => auth()->id(),
        ]);

        $this->put(route('crm.deals.update', $deal), [
            'client_id' => $client->id,
            'title' => 'بعد التعديل',
            'currency' => 'EGP',
            'stage' => 'won',
            'value' => 100,
        ], $this->headers())->assertRedirect(route('crm.deals.show', $deal));

        $this->assertSame('won', $deal->fresh()->stage);
        $this->assertSame('فوز', $deal->fresh()->stage_label);

        $this->delete(route('crm.deals.destroy', $deal), [], $this->headers())
            ->assertRedirect(route('crm.deals.index'));
        $this->assertSoftDeleted('deals', ['id' => $deal->id]);
    }

    #[Test]
    public function deals_are_tenant_isolated(): void
    {
        $tenantA = Tenant::query()->orderBy('id')->firstOrFail();
        $tenantB = Tenant::query()->where('id', '!=', $tenantA->id)->first()
            ?? Tenant::create(['name' => 'TB '.uniqid(), 'slug' => 'tb-'.uniqid(), 'status' => 'active']);

        $this->userWith(['crm.deals.view', 'crm.deals.edit'], (int) $tenantA->id);

        $foreignClient = Client::withoutTenantScope()->create([
            'tenant_id' => $tenantB->id,
            'name' => 'أجنبي',
            'email' => uniqid().'@x.test',
            'status' => 'active',
        ]);
        $foreignDeal = Deal::withoutTenantScope()->create([
            'tenant_id' => $tenantB->id,
            'client_id' => $foreignClient->id,
            'title' => 'صفقة أجنبية',
            'currency' => 'EGP',
            'stage' => 'qualification',
        ]);

        $this->get(route('crm.deals.show', $foreignDeal), $this->headers())->assertStatus(404);
        $this->put(route('crm.deals.update', $foreignDeal), [
            'client_id' => $foreignClient->id,
            'title' => 'اختراق',
            'currency' => 'EGP',
            'stage' => 'lost',
        ], $this->headers())->assertStatus(404);
    }

    #[Test]
    public function validation_rejects_invalid_stage(): void
    {
        $this->userWith(['crm.deals.view', 'crm.deals.create']);
        $client = $this->client();

        $this->post(route('crm.deals.store'), [
            'client_id' => $client->id,
            'title' => 'مرحلة خاطئة',
            'currency' => 'EGP',
            'stage' => 'not_a_stage',
        ], $this->headers())->assertStatus(422);
    }

    private function foreignTenantId(): int
    {
        return (int) Tenant::create(['name' => 'TF '.uniqid(), 'slug' => 'tf-'.uniqid(), 'status' => 'active'])->id;
    }

    private function quoteFor(Client $client, ?int $tenantId): PriceQuote
    {
        return PriceQuote::create([
            'tenant_id' => $tenantId,
            'quote_number' => 'PQ-D-'.uniqid(),
            'client_id' => $client->id,
            'client_name' => $client->name,
            'items' => [],
            'total' => 10,
            'currency' => 'EGP',
            'status' => 'accepted',
            'quote_date' => now()->toDateString(),
        ]);
    }

    private function payload(Client $client, array $extra = []): array
    {
        return array_merge(['client_id' => $client->id, 'title' => 'ص', 'currency' => 'EGP', 'stage' => 'proposal'], $extra);
    }

    #[Test]
    public function form_options_and_save_are_limited_to_own_tenant(): void
    {
        $user = $this->userWith(['crm.deals.view', 'crm.deals.create']);
        $other = $this->foreignTenantId();
        $client = $this->client();
        $own = $this->quoteFor($client, (int) $user->tenant_id);
        $foreign = $this->quoteFor($client, $other);
        $stranger = User::factory()->create(['status' => 'active', 'tenant_id' => $other]);
        $headers = ['X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())] + $this->headers();

        $props = $this->get(route('crm.deals.create'), $headers)->assertOk()->json('props');
        $this->assertContains($own->id, array_column($props['quotes'], 'id'));
        $this->assertNotContains($foreign->id, array_column($props['quotes'], 'id'));
        $this->assertNotContains($stranger->id, array_column($props['owners'], 'id'));
        $owners = $this->get(route('crm.deals.index'), $headers)->assertOk()->json('props.owners');
        $this->assertNotContains($stranger->id, array_column($owners, 'id'));

        $this->post(route('crm.deals.store'), $this->payload($client, ['owner_id' => $stranger->id]), $this->headers())
            ->assertStatus(422);
        $this->post(route('crm.deals.store'), $this->payload($client, ['price_quote_id' => $foreign->id]), $this->headers())
            ->assertStatus(422);
        $foreignContract = \App\Models\Contract::create([
            'tenant_id' => $other,
            'contract_number' => 'CNT-D-'.uniqid(),
            'subject' => 'x',
            'client_id' => $client->id,
            'party_type' => 'client',
            'party_id' => $client->id,
            'type' => 'service',
            'currency' => 'EGP',
            'status' => 'draft',
        ]);
        $this->post(route('crm.deals.store'), $this->payload($client, ['contract_id' => $foreignContract->id]), $this->headers())
            ->assertStatus(422);
    }

    #[Test]
    public function saving_drops_soft_deleted_quote_and_contract_links(): void
    {
        $user = $this->userWith(['crm.deals.view', 'crm.deals.edit']);
        $client = $this->client();
        $quote = $this->quoteFor($client, (int) $user->tenant_id);
        $contract = \App\Models\Contract::create([
            'tenant_id' => $user->tenant_id,
            'contract_number' => 'CNT-D-'.uniqid(),
            'subject' => 'x',
            'client_id' => $client->id,
            'party_type' => 'client',
            'party_id' => $client->id,
            'type' => 'service',
            'currency' => 'EGP',
            'status' => 'draft',
        ]);
        $links = ['price_quote_id' => $quote->id, 'contract_id' => $contract->id];
        $deal = Deal::create($this->payload($client, $links));
        $quote->delete();
        $contract->delete();

        $this->put(route('crm.deals.update', $deal), $this->payload($client, $links), $this->headers())
            ->assertRedirect(route('crm.deals.show', $deal));
        $this->assertNull($deal->fresh()->price_quote_id);
        $this->assertNull($deal->fresh()->contract_id);
    }

    #[Test]
    public function unknown_sort_falls_back_instead_of_500(): void
    {
        $this->userWith(['crm.deals.view']);
        Deal::create($this->payload($this->client()));

        $this->get(route('crm.deals.index', ['sort' => 'nope.col']), $this->headers())->assertStatus(200);
    }
}
