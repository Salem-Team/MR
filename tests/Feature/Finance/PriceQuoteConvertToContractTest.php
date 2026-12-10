<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\Contract;
use App\Models\Finance\PriceQuote;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class PriceQuoteConvertToContractTest extends TestCase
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
            'name' => 'عميل تحويل '.uniqid(),
            'email' => uniqid().'@example.com',
            'status' => 'active',
        ]);
    }

    private function quote(Client $client, array $attrs = []): PriceQuote
    {
        return PriceQuote::create(array_merge([
            'tenant_id' => $client->tenant_id,
            'quote_number' => 'PQ-CONV-'.uniqid(),
            'client_id' => $client->id,
            'client_name' => $client->name,
            'items' => [['description' => 'بند', 'quantity' => 1, 'rate' => 1000, 'amount' => 1000]],
            'subtotal' => 1000,
            'tax_enabled' => false,
            'tax_mode' => 'none',
            'document_tax_rate' => 0,
            'tax_amount' => 0,
            'total' => 1000,
            'currency' => 'EGP',
            'status' => 'accepted',
            'quote_date' => now()->toDateString(),
            'created_by' => auth()->id(),
        ], $attrs));
    }

    #[Test]
    public function accept_marks_draft_or_sent_quote_as_accepted(): void
    {
        $this->userWith(['finance.dashboard.view', 'finance.price_quotes.view', 'finance.price_quotes.edit']);
        $quote = $this->quote($this->client(), ['status' => 'sent']);

        $this->post(route('finance.price-quotes.accept', $quote), [], $this->headers())
            ->assertRedirect(route('finance.price-quotes.show', $quote));

        $this->assertSame('accepted', $quote->fresh()->status);
    }

    #[Test]
    public function accept_requires_edit_permission(): void
    {
        $this->userWith(['finance.dashboard.view', 'finance.price_quotes.view']);
        $quote = $this->quote($this->client(), ['status' => 'draft']);

        $this->post(route('finance.price-quotes.accept', $quote), [], $this->headers())
            ->assertStatus(403);
        $this->assertSame('draft', $quote->fresh()->status);
    }

    #[Test]
    public function convert_creates_contract_linked_once_with_copied_money(): void
    {
        $user = $this->userWith([
            'finance.dashboard.view',
            'finance.price_quotes.view',
            'finance.price_quotes.edit',
            'work.contracts.view',
            'work.contracts.create',
        ]);
        $client = $this->client();
        $quote = $this->quote($client, [
            'total' => 2500.50,
            'currency' => 'EGP',
            'description' => 'وصف العرض',
        ]);

        $response = $this->post(route('finance.price-quotes.convert-to-contract', $quote), [], $this->headers());
        $response->assertRedirect();

        $contract = Contract::where('price_quote_id', $quote->id)->first();
        $this->assertNotNull($contract);
        $this->assertSame($client->id, $contract->client_id);
        $this->assertSame(2500.50, (float) $contract->value);
        $this->assertSame('EGP', $contract->currency);
        $this->assertSame('draft', $contract->status);
        $this->assertSame('client', $contract->party_type);
        $this->assertSame($user->id, $contract->created_by);
        $this->assertStringContainsString($quote->quote_number, $contract->subject);
        $response->assertRedirect(route('work.contracts.show', $contract));

        $this->post(route('finance.price-quotes.convert-to-contract', $quote), [], $this->headers())
            ->assertStatus(422);
        $this->assertSame(1, Contract::where('price_quote_id', $quote->id)->count());
    }

    #[Test]
    public function convert_rejects_non_accepted_quote(): void
    {
        $this->userWith(['finance.dashboard.view', 'work.contracts.create', 'finance.price_quotes.view']);
        $quote = $this->quote($this->client(), ['status' => 'sent']);

        $this->post(route('finance.price-quotes.convert-to-contract', $quote), [], $this->headers())
            ->assertStatus(422);
        $this->assertSame(0, Contract::where('price_quote_id', $quote->id)->count());
    }

    #[Test]
    public function convert_requires_contracts_create_permission(): void
    {
        $this->userWith(['finance.dashboard.view', 'finance.price_quotes.view', 'finance.price_quotes.edit']);
        $quote = $this->quote($this->client());

        $this->post(route('finance.price-quotes.convert-to-contract', $quote), [], $this->headers())
            ->assertStatus(403);
        $this->assertDatabaseMissing('contracts', ['price_quote_id' => $quote->id]);
    }

    #[Test]
    public function soft_deleted_contract_allows_convert_again(): void
    {
        $this->userWith([
            'finance.dashboard.view',
            'finance.price_quotes.view',
            'work.contracts.view',
            'work.contracts.create',
            'work.contracts.delete',
        ]);
        $client = $this->client();
        $quote = $this->quote($client);

        $this->post(route('finance.price-quotes.convert-to-contract', $quote), [], $this->headers())
            ->assertRedirect();
        $contract = Contract::where('price_quote_id', $quote->id)->firstOrFail();

        $contract->delete();
        $this->assertSoftDeleted('contracts', ['id' => $contract->id]);
        $this->assertNull(Contract::withTrashed()->find($contract->id)?->price_quote_id);
        $this->assertFalse($quote->fresh()->contract()->exists());

        $this->post(route('finance.price-quotes.convert-to-contract', $quote), [], $this->headers())
            ->assertRedirect();
        $this->assertSame(1, Contract::where('price_quote_id', $quote->id)->count());
    }

    #[Test]
    public function convert_is_tenant_isolated(): void
    {
        $tenantA = Tenant::query()->orderBy('id')->firstOrFail();
        $tenantB = Tenant::query()->where('id', '!=', $tenantA->id)->first();
        if (! $tenantB) {
            $tenantB = Tenant::create([
                'name' => 'Tenant B '.uniqid(),
                'slug' => 'tenant-b-'.uniqid(),
                'status' => 'active',
            ]);
        }

        $this->userWith([
            'finance.dashboard.view',
            'finance.price_quotes.view',
            'work.contracts.create',
        ], (int) $tenantA->id);

        $foreignClient = Client::withoutTenantScope()->create([
            'tenant_id' => $tenantB->id,
            'name' => 'عميل مستأجر آخر',
            'email' => uniqid().'@other.test',
            'status' => 'active',
        ]);
        $foreignQuote = PriceQuote::create([
            'tenant_id' => $tenantB->id,
            'quote_number' => 'PQ-FOREIGN-'.uniqid(),
            'client_id' => $foreignClient->id,
            'client_name' => $foreignClient->name,
            'items' => [['description' => 'x', 'quantity' => 1, 'rate' => 10, 'amount' => 10]],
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

        $this->post(route('finance.price-quotes.convert-to-contract', $foreignQuote), [], $this->headers())
            ->assertStatus(404);
        $this->assertSame(0, Contract::withoutTenantScope()->where('price_quote_id', $foreignQuote->id)->count());
    }

    #[Test]
    public function concurrent_double_convert_is_a_validation_error(): void
    {
        $this->userWith(['finance.dashboard.view', 'finance.price_quotes.view', 'work.contracts.view', 'work.contracts.create']);
        $client = $this->client();
        $quote = $this->quote($client);

        // A rival request wins between the pre-check and this request's transaction.
        $raced = false;
        Event::listen(TransactionBeginning::class, function () use (&$raced, $quote, $client) {
            if ($raced) {
                return;
            }
            $raced = true;
            Contract::create([
                'tenant_id' => $client->tenant_id,
                'contract_number' => 'CNT-RACE-'.uniqid(),
                'subject' => 'x',
                'client_id' => $client->id,
                'price_quote_id' => $quote->id,
                'party_type' => 'client',
                'party_id' => $client->id,
                'type' => 'service',
                'currency' => 'EGP',
                'status' => 'draft',
            ]);
        });

        $this->post(route('finance.price-quotes.convert-to-contract', $quote), [], $this->headers())
            ->assertStatus(422);
    }

    #[Test]
    public function other_tenant_quotes_are_hidden_and_assignees_rejected(): void
    {
        $other = Tenant::create(['name' => 'Other', 'slug' => 'other-'.uniqid()]);
        $outsider = $this->userWith([], $other->id);
        $foreign = $this->quote($this->client($other->id));

        $this->userWith(['finance.price-quotes.view', 'finance.price-quotes.edit', 'clients.edit'])->forceFill(['role' => 'admin'])->save(); // assign صار للأدمن فقط
        $client = $this->client();

        $this->assertNull(PriceQuote::find($foreign->id));
        $this->get(route('finance.price-quotes.edit', $foreign->id), $this->headers())->assertNotFound();
        $this->assertNotSame($foreign->quote_number, PriceQuote::generateQuoteNumber());
        $this->patch(route('clients.assign', $client), ['assigned_to' => $outsider->id])
            ->assertSessionHasErrors('assigned_to');
    }
}
