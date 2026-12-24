<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\Finance\CreditNote;
use App\Models\Finance\GovernmentInvoice;
use App\Models\Finance\PriceQuote;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * اختبارات شاملة لجميع endpoints وحدة المالية: عروض الأسعار (الموحّدة)، الفواتير الحكومية، إشعارات الائتمان.
 * يتم الدخول كمستخدم superadmin وتنفيذ GET/POST/PUT/DELETE والتحقق من الاستجابة.
 */
class FinanceEndpointsTest extends TestCase
{
    protected User $superadmin;

    protected Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');

        $this->superadmin = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($this->superadmin, 'Superadmin user must exist after seeding');

        $this->client = Client::create([
            'name' => 'Test Client',
            'email' => 'client-test@test.com',
            'phone' => '+1234567890',
            'address' => 'Test Address',
            'status' => 'active',
        ]);
    }

    protected function inertiaHeaders(): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ];
    }

    /** Allowed: 200 OK, 302 redirect, 409 Inertia version conflict */
    private function assertOkOrRedirectOrConflict(int $status): void
    {
        $this->assertContains($status, [200, 302, 409], "Expected 200/302/409, got {$status}");
    }

    #[Test]
    public function legacy_estimates_and_proposals_routes_redirect_to_price_quotes(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $this->get(route('finance.estimates.index'))->assertRedirect(route('finance.price-quotes.index'));
        $this->get(route('finance.proposals.index'))->assertRedirect(route('finance.price-quotes.index'));
        $this->get(route('finance.estimates.create'))->assertRedirect(route('finance.price-quotes.create'));
        $this->get(route('finance.proposals.create'))->assertRedirect(route('finance.price-quotes.create'));
    }

    #[Test]
    public function price_quotes_index_and_create_return_ok(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $r1 = $this->get(route('finance.price-quotes.index'), $this->inertiaHeaders());
        $this->assertOkOrRedirectOrConflict($r1->status());

        $r2 = $this->get(route('finance.price-quotes.create'), $this->inertiaHeaders());
        $this->assertOkOrRedirectOrConflict($r2->status());
    }

    #[Test]
    public function price_quotes_store_rejects_blank_item_and_zero_total(): void
    {
        $this->actingAs($this->superadmin, 'web');
        $before = \App\Models\Finance\PriceQuote::withoutGlobalScopes()->count();
        $base = ['client_id' => $this->client->id, 'currency' => 'EGP', 'status' => 'draft', 'tax_mode' => 'none', 'quote_date' => now()->format('Y-m-d')];

        foreach ([
            ['description' => '  ', 'quantity' => 1, 'rate' => 100, 'amount' => 100],
            ['description' => 'Item', 'quantity' => 1, 'rate' => 0, 'amount' => 0],
        ] as $item) {
            $this->post(route('finance.price-quotes.store'), [...$base, 'items' => [$item]])->assertSessionHasErrors('items');
        }

        $this->assertSame($before, \App\Models\Finance\PriceQuote::withoutGlobalScopes()->count());
    }

    #[Test]
    public function price_quotes_store_redirects_to_show(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $payload = [
            'client_id' => $this->client->id,
            'currency' => 'EGP',
            'columns' => null,
            'items' => [
                ['description' => 'Item 1', 'quantity' => 2, 'rate' => 100, 'amount' => 200],
            ],
            'tax_enabled' => true,
            'tax_mode' => 'document',
            'document_tax_rate' => 14,
            'status' => 'draft',
            'quote_date' => now()->format('Y-m-d'),
            'expiry_date' => now()->addDays(30)->format('Y-m-d'),
        ];

        $response = $this->post(route('finance.price-quotes.store'), $payload, $this->inertiaHeaders());
        $response->assertRedirect();
        $this->assertStringContainsString('/finance/price-quotes/', $response->headers->get('Location'));

        $quote = PriceQuote::latest('id')->first();
        $this->assertNotNull($quote);
        $this->assertEquals($this->client->id, $quote->client_id);
        $this->assertEquals(200, (float) $quote->subtotal);
    }

    #[Test]
    public function price_quotes_store_persists_offer_and_print_view_shows_it(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $this->post(route('finance.price-quotes.store'), [
            'client_id' => $this->client->id,
            'currency' => 'EGP',
            'columns' => null,
            'items' => [['description' => 'Item 1', 'quantity' => 1, 'rate' => 85000, 'amount' => 85000]],
            'tax_enabled' => false,
            'tax_mode' => 'none',
            'status' => 'draft',
            'quote_date' => '2026-11-23',
            'offer' => ['owner' => 'الدكتور أحمد', 'works_3d' => "لقطات الريسيشن.\nلقطات المطبخ."],
        ], $this->inertiaHeaders())->assertRedirect();

        $quote = PriceQuote::latest('id')->first();
        $this->assertSame('الدكتور أحمد', $quote->offer['owner']);

        $html = $this->get(route('finance.price-quotes.export', [$quote, 'format' => 'print']))->assertOk()->getContent();
        $this->assertStringContainsString('الدكتور أحمد', $html);
        $this->assertStringContainsString('لقطات المطبخ.', $html);
        $this->assertStringContainsString('85,000 ج.م', $html);

        $this->assertStringContainsString('وتفضلوا بقبول', $html);
        $quote->update(['offer' => ['closing' => "ختام مخصص\nمكتب آخر"] + $quote->offer]);
        $custom = $this->get(route('finance.price-quotes.export', [$quote, 'format' => 'print']))->assertOk()->getContent();
        $this->assertStringContainsString('مكتب آخر', $custom);
        $this->assertStringNotContainsString('وتفضلوا بقبول', $custom);
    }

    #[Test]
    public function price_quotes_show_and_edit_respond_ok(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $quote = PriceQuote::create([
            'quote_number' => 'TST-PQ-1',
            'client_id' => $this->client->id,
            'client_name' => $this->client->name,
            'items' => [['description' => 'X', 'quantity' => 1, 'rate' => 50, 'amount' => 50]],
            'subtotal' => 50,
            'tax_enabled' => false,
            'tax_mode' => 'none',
            'document_tax_rate' => 0,
            'tax_amount' => 0,
            'total' => 50,
            'currency' => 'EGP',
            'status' => 'draft',
            'quote_date' => now()->toDateString(),
            'created_by' => $this->superadmin->id,
        ]);

        $show = $this->get(route('finance.price-quotes.show', $quote), $this->inertiaHeaders());
        $this->assertOkOrRedirectOrConflict($show->status());

        $edit = $this->get(route('finance.price-quotes.edit', $quote), $this->inertiaHeaders());
        $this->assertOkOrRedirectOrConflict($edit->status());
    }

    #[Test]
    public function price_quotes_update_and_destroy_work(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $quote = PriceQuote::create([
            'quote_number' => 'TST-PQ-2',
            'client_id' => $this->client->id,
            'client_name' => $this->client->name,
            'items' => [['description' => 'X', 'quantity' => 1, 'rate' => 50, 'amount' => 50]],
            'subtotal' => 50,
            'tax_enabled' => false,
            'tax_mode' => 'none',
            'document_tax_rate' => 0,
            'tax_amount' => 0,
            'total' => 50,
            'currency' => 'EGP',
            'status' => 'draft',
            'quote_date' => now()->toDateString(),
            'created_by' => $this->superadmin->id,
        ]);

        $updatePayload = [
            'client_id' => $this->client->id,
            'currency' => 'EGP',
            'columns' => null,
            'items' => [
                ['description' => 'Updated', 'quantity' => 3, 'rate' => 10, 'amount' => 30],
            ],
            'tax_enabled' => false,
            'tax_mode' => 'none',
            'document_tax_rate' => 0,
            'status' => 'draft',
            'quote_date' => now()->format('Y-m-d'),
            'expiry_date' => '',
            'description' => '',
            'notes' => '',
        ];

        $put = $this->put(route('finance.price-quotes.update', $quote), $updatePayload, $this->inertiaHeaders());
        $put->assertRedirect();
        $quote->refresh();
        $this->assertEquals(30, (float) $quote->total);

        $del = $this->delete(route('finance.price-quotes.destroy', $quote), [], $this->inertiaHeaders());
        $del->assertRedirect(route('finance.price-quotes.index'));
        $this->assertSoftDeleted('price_quotes', ['id' => $quote->id]);
    }

    #[Test]
    public function government_invoices_index_and_create_return_ok(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $this->assertOkOrRedirectOrConflict($this->get(route('finance.government-invoices.index'), $this->inertiaHeaders())->status());
        $this->assertOkOrRedirectOrConflict($this->get(route('finance.government-invoices.create'), $this->inertiaHeaders())->status());
    }

    #[Test]
    public function government_invoices_store_redirects_to_show(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $payload = [
            'government_entity' => 'وزارة الاختبار',
            'currency' => 'EGP',
            'items' => [
                ['description' => 'خدمة', 'quantity' => 1, 'rate' => 1000, 'amount' => 1000],
            ],
            'tax_rate' => 14,
            'status' => 'draft',
            'invoice_date' => now()->format('Y-m-d'),
            'due_date' => now()->addDays(30)->format('Y-m-d'),
        ];

        $response = $this->post(route('finance.government-invoices.store'), $payload, $this->inertiaHeaders());
        $response->assertRedirect();
        $this->assertStringContainsString('/finance/government-invoices/', $response->headers->get('Location'));
        $inv = GovernmentInvoice::latest('id')->first();
        $this->assertNotNull($inv);
        $this->assertEquals('وزارة الاختبار', $inv->government_entity);
    }

    #[Test]
    public function government_invoices_show_edit_update_destroy_work(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $gov = GovernmentInvoice::create([
            'government_entity' => 'Entity Test',
            'items' => [['description' => 'Item', 'quantity' => 1, 'rate' => 200, 'amount' => 200]],
            'subtotal' => 200,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'total' => 200,
            'currency' => 'EGP',
            'status' => 'draft',
            'invoice_date' => now(),
            'created_by' => $this->superadmin->id,
        ]);

        $this->assertOkOrRedirectOrConflict($this->get(route('finance.government-invoices.show', $gov), $this->inertiaHeaders())->status());
        $this->assertOkOrRedirectOrConflict($this->get(route('finance.government-invoices.edit', $gov), $this->inertiaHeaders())->status());

        $this->put(route('finance.government-invoices.update', $gov), [
            'government_entity' => 'Updated Entity',
            'invoice_number' => $gov->invoice_number,
            'currency' => 'EGP',
            'items' => [['description' => 'U', 'quantity' => 1, 'rate' => 150, 'amount' => 150]],
            'tax_rate' => 0,
            'status' => 'draft',
            'invoice_date' => now()->format('Y-m-d'),
            'due_date' => '',
            'description' => '',
            'notes' => '',
        ], $this->inertiaHeaders())->assertRedirect();
        $gov->refresh();
        $this->assertEquals('Updated Entity', $gov->government_entity);

        $this->delete(route('finance.government-invoices.destroy', $gov), [], $this->inertiaHeaders())
            ->assertRedirect(route('finance.government-invoices.index'));
        $this->assertSoftDeleted('government_invoices', ['id' => $gov->id]);
    }

    #[Test]
    public function credit_notes_index_and_create_return_ok(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $this->assertOkOrRedirectOrConflict($this->get(route('finance.credit-notes.index'), $this->inertiaHeaders())->status());
        $this->assertOkOrRedirectOrConflict($this->get(route('finance.credit-notes.create'), $this->inertiaHeaders())->status());
    }

    #[Test]
    public function credit_notes_store_redirects_to_show(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $payload = [
            'client_id' => $this->client->id,
            'amount' => 100,
            'currency' => 'EGP',
            'status' => 'draft',
            'issue_date' => now()->format('Y-m-d'),
            'reason' => 'Test reason',
        ];

        $response = $this->post(route('finance.credit-notes.store'), $payload, $this->inertiaHeaders());
        $response->assertRedirect();
        $this->assertStringContainsString('/finance/credit-notes/', $response->headers->get('Location'));
        $this->assertNotNull(CreditNote::latest('id')->first());
    }

    #[Test]
    public function credit_notes_show_and_edit_respond_ok(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $cn = CreditNote::create([
            'client_id' => $this->client->id,
            'client_name' => $this->client->name,
            'amount' => 50,
            'currency' => 'EGP',
            'status' => 'draft',
            'issue_date' => now(),
            'created_by' => $this->superadmin->id,
        ]);

        $this->assertOkOrRedirectOrConflict($this->get(route('finance.credit-notes.show', $cn), $this->inertiaHeaders())->status());
        $this->assertOkOrRedirectOrConflict($this->get(route('finance.credit-notes.edit', $cn), $this->inertiaHeaders())->status());
    }
}
