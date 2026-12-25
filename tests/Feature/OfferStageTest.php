<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\Contract;
use App\Models\LeadStatus;
use App\Models\Finance\PriceQuote;
use App\Mail\ClientOfferMail;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ClientWorkflowService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OfferStageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['export.chromium_pdf_enabled' => false]);
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        LeadStatus::withoutGlobalScopes()->update(['tenant_id' => Tenant::query()->value('id')]);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([Role::where('slug', $role)->value('id')]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function offer(User $holder): Client
    {
        $c = Client::create(['tenant_id' => Tenant::query()->value('id'), 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
        ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => 'offer', 'user_id' => $holder->id, 'assigned_at' => now()]);

        return $c;
    }

    private function addQuoteAndContract(Client $c, User $by): void
    {
        PriceQuote::create(['client_id' => $c->id, 'client_name' => 'x', 'status' => 'draft', 'quote_date' => now(), 'total' => 100, 'currency' => 'EGP']);
        Contract::create(['contract_number' => 'C-'.uniqid(), 'subject' => 's', 'title' => 't', 'client_id' => $c->id, 'type' => 'service', 'status' => 'draft',
            'start_date' => now()->toDateString(), 'end_date' => now()->addYear()->toDateString(), 'created_by' => $by->id]);
    }

    private function sent(Client $c, User $u)
    {
        return $this->actingAs($u, 'web')->postJson(route('clients.workflow.offer-sent', $c), [], ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);
    }

    #[Test]
    public function boq_client_on_offer_stage_gets_a_contract_link(): void
    {
        $admin = $this->user('superadmin');
        $c = $this->offer($admin);
        $url = fn () => $this->actingAs($admin, 'web')->get(route('clients.show', $c))->viewData('page')['props']['workflow']['contract_url'];

        $this->assertNull($url());
        ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => 'meeting', 'user_id' => $admin->id, 'assigned_at' => now()->subDay(), 'completed_at' => now()->subDay(), 'meta' => ['cost_type' => 'boq']]);
        ClientAssignment::where('client_id', $c->id)->where('stage', 'offer')->update(['completed_at' => null]);
        ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => 'offer', 'user_id' => $admin->id, 'assigned_at' => now()]);

        $this->post((string) $url())->assertRedirect();
        $contract = Contract::where('client_id', $c->id)->where('execution_type', 'boq')->sole();
        $this->post((string) $url())->assertRedirect(route('work.contracts.boq-document.show', $contract));
    }

    #[Test]
    public function boq_client_is_sent_the_contract_not_the_quote(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $admin = $this->user('superadmin');
        $c = $this->offer($admin);
        ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => 'meeting', 'user_id' => $admin->id, 'assigned_at' => now()->subDay(), 'completed_at' => now()->subDay(), 'meta' => ['cost_type' => 'boq']]);
        $this->addQuoteAndContract($c, $admin);

        $this->sent($c, $admin)->assertStatus(422);
        Contract::where('client_id', $c->id)->update(['execution_type' => 'boq']);
        $this->sent($c, $admin)->assertSessionHasNoErrors();

        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\ClientContractMail::class);
        \Illuminate\Support\Facades\Mail::assertNotSent(\App\Mail\ClientOfferMail::class);
    }

    #[Test]
    public function offer_cannot_complete_without_quote_and_contract_and_sent_flag(): void
    {
        $acc = $this->user('accountant');
        $c = $this->offer($acc);
        $svc = app(ClientWorkflowService::class);
        $try = function () use ($svc, $c, $acc) {
            try {
                $svc->complete($c, $acc, 'offer');
            } catch (ValidationException) {
                return false;
            }

            return true;
        };

        $this->assertFalse($try());
        $this->addQuoteAndContract($c, $acc);
        $this->assertFalse($try()); // لا علم إرسال بعد
        $this->sent($c, $acc)->assertRedirect();
        $this->assertTrue($try());
        $this->assertNotNull(ClientAssignment::where('client_id', $c->id)->value('completed_at'));
    }

    #[Test]
    public function sent_flag_only_by_current_assignee(): void
    {
        $acc = $this->user('accountant');
        $c = $this->offer($acc);
        $this->addQuoteAndContract($c, $acc);

        $this->sent($c, $this->user('accountant'))->assertForbidden();
        $this->assertEmpty(ClientAssignment::where('client_id', $c->id)->first()->meta['sent_to_client'] ?? null);

        $this->sent($c, $acc)->assertRedirect();
        $meta = ClientAssignment::where('client_id', $c->id)->first()->meta;
        $this->assertTrue($meta['sent_to_client']);
        $this->assertSame($acc->id, $meta['sent_by']);
        $this->assertNotEmpty($meta['quote_sent_at']);
    }

    #[Test]
    public function admin_may_mark_sent_and_money_blind_gets_403(): void
    {
        $c = $this->offer($this->user('accountant'));
        $this->addQuoteAndContract($c, $this->user('admin'));

        $this->sent($c, $this->user('site_engineer'))->assertForbidden();
        $this->sent($c, $this->user('admin'))->assertRedirect();
    }

    #[Test]
    public function sent_requires_quote_and_contract_and_is_idempotent(): void
    {
        $acc = $this->user('accountant');
        $c = $this->offer($acc);

        $this->sent($c, $acc)->assertStatus(422);

        $this->addQuoteAndContract($c, $acc);
        $this->sent($c, $acc)->assertRedirect();
        $row = ClientAssignment::where('client_id', $c->id)->first();
        $at = $row->meta['quote_sent_at'];
        $logs = \App\Models\ClientActivity::where('client_id', $c->id)->count();

        $this->travel(5)->minutes();
        $this->sent($c, $acc)->assertRedirect();
        $this->assertSame($at, $row->fresh()->meta['quote_sent_at']);
        $this->assertSame($logs, \App\Models\ClientActivity::where('client_id', $c->id)->count());
    }

    #[Test]
    public function sent_is_tenant_scoped(): void
    {
        $other = Tenant::create(['name' => 'آخر', 'slug' => 'o'.uniqid(), 'status' => 'active']);
        $foreign = Client::withoutGlobalScopes()->create(['tenant_id' => $other->id, 'name' => 'غريب', 'email' => uniqid().'@example.com', 'status' => 'prospect']);

        $this->assertContains($this->sent($foreign, $this->user('admin'))->status(), [403, 404]);
        $this->assertNull(ClientAssignment::withoutGlobalScopes()->where('client_id', $foreign->id)->first());
    }

    #[Test]
    public function sent_emails_quote_and_contract_pdfs_and_marks_quote_sent(): void
    {
        Mail::fake();
        $acc = $this->user('accountant');
        $c = $this->offer($acc);
        $this->addQuoteAndContract($c, $acc);

        $this->sent($c, $acc)->assertRedirect();

        Mail::assertSent(ClientOfferMail::class, fn (ClientOfferMail $mail) => $mail->hasTo($c->email) && count($mail->attachments()) === 1);
        $this->assertSame('sent', PriceQuote::where('client_id', $c->id)->value('status'));
    }

    #[Test]
    public function not_marked_sent_without_email_or_when_sending_fails(): void
    {
        $acc = $this->user('accountant');
        $c = $this->offer($acc);
        $this->addQuoteAndContract($c, $acc);
        $email = $c->email;
        $notSent = function () use ($c) {
            $this->assertEmpty(ClientAssignment::where('client_id', $c->id)->first()->meta['sent_to_client'] ?? null);
            $this->assertSame('draft', PriceQuote::where('client_id', $c->id)->value('status'));
        };

        $c->forceFill(['email' => null])->saveQuietly();
        $this->sent($c, $acc)->assertStatus(422)->assertJsonValidationErrors('stage');
        $notSent();

        $c->forceFill(['email' => $email])->saveQuietly();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));
        $this->sent($c, $acc)->assertStatus(422)->assertJsonValidationErrors('stage');
        $notSent();
    }

    #[Test]
    public function whatsapp_channel_marks_sent_by_phone_without_mail(): void
    {
        Mail::fake();
        $acc = $this->user('accountant');
        $c = $this->offer($acc);
        $this->addQuoteAndContract($c, $acc);
        $c->forceFill(['email' => null, 'phone' => null])->saveQuietly();
        $send = fn () => $this->actingAs($acc, 'web')->postJson(route('clients.workflow.offer-sent', $c), ['channel' => 'whatsapp']);

        $send()->assertStatus(422)->assertJsonValidationErrors('stage');

        $c->forceFill(['phone' => '+201000000000'])->saveQuietly();
        $send()->assertRedirect();

        Mail::assertNothingSent();
        $this->assertSame('whatsapp', ClientAssignment::where('client_id', $c->id)->first()->meta['sent_via']);
        $this->assertSame('sent', PriceQuote::where('client_id', $c->id)->value('status'));
    }

    #[Test]
    public function zero_total_quote_does_not_satisfy_offer_gate(): void
    {
        Mail::fake();
        $acc = $this->user('accountant');
        $c = $this->offer($acc);
        $this->addQuoteAndContract($c, $acc);
        PriceQuote::where('client_id', $c->id)->update(['total' => 0]);

        $this->sent($c, $acc)->assertStatus(422);
        Mail::assertNothingSent();
    }
}
