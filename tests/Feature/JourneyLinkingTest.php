<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\ClientBoq;
use App\Models\Contract;
use App\Models\ContractPaymentSchedule;
use App\Models\Deal;
use App\Models\Finance\PriceQuote;
use App\Models\Project;
use App\Models\User;
use App\Services\Work\ProjectInitialInvoiceService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class JourneyLinkingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        $this->admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAs($this->admin);
        $this->client = Client::create(['name' => 'عميل', 'status' => 'prospect']);
    }

    private function contract(array $extra = []): Contract
    {
        return Contract::create([
            'client_id' => $this->client->id, 'contract_number' => 'C-'.uniqid(), 'title' => 'عقد', 'subject' => 'عقد',
            'type' => 'service', 'value' => 100, 'status' => 'draft', 'execution_type' => 'lump_sum',
            'start_date' => now()->toDateString(), 'party_type' => 'client', ...$extra,
        ]);
    }

    public function test_activation_moves_journey_to_materials_keeps_3d_fee_and_wins_the_deal(): void
    {
        $row = ClientAssignment::create([
            'tenant_id' => $this->client->tenant_id, 'client_id' => $this->client->id, 'stage' => 'price3d',
            'user_id' => $this->admin->id, 'assigned_at' => now(), 'meta' => ['price_amount' => 500],
        ]);
        $deal = Deal::create(['client_id' => $this->client->id, 'title' => 'صفقة', 'value' => 100, 'stage' => 'qualification']);

        $quote = PriceQuote::create([
            'client_id' => $this->client->id, 'client_name' => 'عميل', 'items' => [], 'total' => 100,
            'quote_date' => now()->toDateString(), 'status' => 'draft', 'currency' => 'EGP',
        ]);
        $this->assertSame([$quote->id, 'proposal'], [$deal->fresh()->price_quote_id, $deal->fresh()->stage]);

        $contract = $this->contract();
        $this->assertSame([$contract->id, 'negotiation'], [$deal->fresh()->contract_id, $deal->fresh()->stage]);

        $contract->update(['status' => 'active']);

        $this->assertSame('won', $deal->fresh()->stage);
        $this->assertSame('active', $this->client->fresh()->status);
        $this->assertNotNull($row->fresh()->completed_at);
        $this->assertNotNull($row->fresh()->meta['reopened_at']);
        $this->assertSame('materials', $this->client->assignments()->whereNull('completed_at')->sole()->stage);
    }

    public function test_project_fees_are_not_invoiced_when_contract_schedule_bills(): void
    {
        $contract = $this->contract();
        ContractPaymentSchedule::create(['contract_id' => $contract->id, 'title' => 'دفعة', 'amount' => 100, 'status' => 'pending', 'sort_order' => 1]);
        $project = Project::create(['client_id' => $this->client->id, 'name' => 'م', 'code' => 'P-1', 'start_date' => now(), 'budget' => ['fees' => 100], 'status' => 'planning']);

        $this->assertNull(ProjectInitialInvoiceService::createIfBillable($project, $this->admin->id));
    }

    public function test_quote_is_prefilled_from_boq_to_the_same_total_and_contract_warns_on_mismatch(): void
    {
        $boq = ClientBoq::create(['client_id' => $this->client->id, 'tenant_id' => $this->client->tenant_id, 'number' => 'B-1', 'issued_at' => now(), 'admin_pct' => 10, 'vat_pct' => 14, 'discount' => 0]);
        $boq->items()->create(['description' => 'بند', 'unit' => 'م', 'qty' => 1, 'unit_price' => 1001.5, 'group_no' => 1, 'group_name' => 'ع']);

        $this->get('/finance/price-quotes/create?client_id='.$this->client->id)->assertInertia(fn (Assert $p) => $p
            ->where('boqPrefill.vat', fn ($v) => (float) $v === 14.0)
            ->where('boqPrefill.rows.1.price', 100.15));

        PriceQuote::create([
            'client_id' => $this->client->id, 'client_name' => 'عميل', 'items' => [], 'total' => 1255.88,
            'quote_date' => now()->toDateString(), 'status' => 'draft', 'currency' => 'EGP',
        ]);
        $this->get(route('work.contracts.show', $this->contract(['value' => 1001.5])))
            ->assertInertia(fn (Assert $p) => $p->where('quote_mismatch.total', fn ($v) => (float) $v === 1255.88));
    }
}
