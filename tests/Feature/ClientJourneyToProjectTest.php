<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\Contract;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\PriceQuote;
use App\Models\Project;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** السايكل من المقايسة حتى فتح المشروع وتجميد مقايسته، بنفس طلبات الواجهة. */
class ClientJourneyToProjectTest extends TestCase
{
    private int $tenant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        $this->tenant = (int) Tenant::query()->value('id');
        $this->admin = User::factory()->create(['role' => 'admin', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $this->admin->syncRoles([Role::where('slug', 'admin')->value('id')]);
        $this->admin->clearPermissionSlugsCache();
        $this->actingAs($this->admin, 'web');
    }

    private function clientAt(string $stage): Client
    {
        $c = Client::create(['tenant_id' => $this->tenant, 'name' => 'عميل السايكل', 'phone' => '01000000000', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
        ClientAssignment::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'stage' => $stage, 'user_id' => $this->admin->id, 'assigned_at' => now()]);

        return $c;
    }

    #[Test]
    public function finishing_a_stage_that_was_never_reached_is_refused_but_a_repeated_click_is_ignored(): void
    {
        $c = $this->clientAt('materials');
        $complete = fn (string $stage) => $this->postJson(route('clients.workflow.complete', $c), ['stage' => $stage]);
        ClientAssignment::create(['tenant_id' => $this->tenant, 'client_id' => $c->id, 'stage' => 'design3d', 'user_id' => $this->admin->id, 'assigned_at' => now()->subDay(), 'completed_at' => now()]);

        $complete('offer')->assertJsonValidationErrors('stage');
        $complete('design3d')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('materials', $c->assignments()->whereNull('completed_at')->value('stage'));
    }

    #[Test]
    public function the_last_day_of_a_fiscal_period_belongs_to_it(): void
    {
        $period = FiscalPeriod::create(['tenant_id' => $this->tenant, 'period_name' => 'ديسمبر', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'fiscal_year' => 2026, 'period_number' => 12, 'status' => 'Open']);

        $this->assertSame($period->id, FiscalPeriod::getPeriodForDate('2026-12-31 14:30:00')?->id);
        $this->assertSame($period->id, FiscalPeriod::getPeriodForDate('2026-12-01 00:00:00')?->id);
        $this->assertNull(FiscalPeriod::getPeriodForDate('2027-01-01 00:00:00'));
    }

    #[Test]
    public function materials_offer_contract_and_project_run_to_the_end(): void
    {
        Mail::fake();
        $c = $this->clientAt('materials');
        $complete = fn (string $stage) => $this->postJson(route('clients.workflow.complete', $c), ['stage' => $stage]);

        $complete('materials')->assertJsonValidationErrors('stage');
        $this->post("/technical-office/{$c->id}/materials", ['name' => 'جبس', 'quantity' => 10, 'unit' => 'م2'])->assertSessionHasNoErrors();
        $complete('materials')->assertJsonValidationErrors('stage');
        $this->post("/technical-office/{$c->id}/supply-order")->assertSessionHasNoErrors();
        $complete('materials')->assertRedirect()->assertSessionHasNoErrors();

        $complete('boq_pricing')->assertJsonValidationErrors('stage');
        $this->put("/leads/{$c->id}/boq", ['status' => 'issued', 'admin_pct' => 10, 'vat_pct' => 14, 'discount' => 0, 'project_name' => 'فيلا', 'items' => [
            ['group_no' => 1, 'group_name' => 'أعمال جبس', 'description' => 'توريد وتركيب', 'unit' => 'م2', 'qty' => 10, 'unit_price' => 100],
        ]])->assertSessionHasNoErrors();
        $complete('boq_pricing')->assertRedirect()->assertSessionHasNoErrors();

        $complete('offer')->assertJsonValidationErrors('stage');
        $this->post(route('finance.price-quotes.store'), [
            'client_id' => $c->id, 'currency' => 'EGP', 'tax_enabled' => false, 'tax_mode' => 'none', 'quote_date' => now()->toDateString(),
            'items' => [['description' => 'تنفيذ', 'quantity' => 1, 'rate' => 1254]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(1254.0, (float) PriceQuote::where('client_id', $c->id)->value('total'));
        $complete('offer')->assertJsonValidationErrors('stage');
        $this->post("/leads/{$c->id}/workflow/offer-sent")->assertSessionHasNoErrors();
        $complete('offer')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($c->assignments()->whereNull('completed_at')->first());

        $payload = ['subject' => 'عقد تنفيذ', 'party_type' => 'client', 'party_id' => $c->id, 'value' => 1254];
        $this->post(route('work.contracts.store'), $payload)->assertSessionHasErrors('execution_type');
        $this->post(route('work.contracts.store'), $payload + ['execution_type' => 'boq', 'start_date' => '2026-12-31', 'end_date' => '2026-12-01'])->assertSessionHasErrors('end_date');
        $this->post(route('work.contracts.store'), $payload + ['execution_type' => 'boq'])->assertSessionHasNoErrors();
        $contract = Contract::where('subject', 'عقد تنفيذ')->firstOrFail();
        $this->get("/work/contracts/{$contract->id}/boq-document")->assertOk();
        $this->post(route('work.contracts.open-project', $contract))->assertSessionHasErrors('contract');
        $this->post(route('work.contracts.activate', $contract))->assertSessionHasNoErrors();
        $this->post(route('work.contracts.activate', $contract))->assertSessionHasErrors('status');
        $this->post(route('work.contracts.open-project', $contract))->assertSessionHasNoErrors();
        $this->post(route('work.contracts.open-project', $contract))->assertSessionHasErrors('contract');

        $project = Project::where('client_id', $c->id)->sole();
        $this->assertSame($project->id, $contract->fresh()->project_id);
        $this->post(route('work.projects.boq.freeze', $project))->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(1254, (float) $project->boqs()->sole()->total, 0.01);
        $this->get(route('work.projects.show', $project))->assertOk();
    }

    #[Test]
    public function notifications_poll_keeps_the_pending_form_error(): void
    {
        $this->post(route('work.contracts.store'), [])->assertSessionHasErrors('subject');
        $this->getJson('/notifications?per_page=20')->assertOk();
        $this->assertTrue(session()->has('errors'));
    }

    #[Test]
    public function serialized_utc_dates_display_in_the_system_timezone(): void
    {
        config(['app.timezone' => 'Africa/Cairo']);
        $this->assertStringStartsWith('2026/12/24 12:06', system_datetime('2026-12-23T22:06:00.000000Z'));
    }
}
