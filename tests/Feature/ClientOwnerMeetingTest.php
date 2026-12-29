<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ClientWorkflowService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** مرحلة اجتماع المالك: شرط الإنهاء، من يسجّل، والعملاء الأقدم من المرحلة. */
class ClientOwnerMeetingTest extends TestCase
{
    private ClientWorkflowService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        $this->svc = new ClientWorkflowService;
    }

    private function user(string $slug): User
    {
        $user = User::factory()->create(['role' => $slug, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([Role::where('slug', $slug)->value('id')]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function clientAt(string $stage, ?User $holder = null): Client
    {
        $c = Client::create(['tenant_id' => Tenant::query()->value('id'), 'name' => 'عميل', 'phone' => '01000000000', 'status' => 'prospect']);
        ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => $stage, 'user_id' => $holder?->id, 'assigned_at' => now()]);

        return $c;
    }

    #[Test]
    public function completion_needs_date_and_cost_type_recorded_by_holder(): void
    {
        $secretary = $this->user('owner_secretary');
        $this->assertTrue($secretary->isMoneyBlind());
        $this->assertTrue($secretary->can('clients.view'));
        $this->assertFalse($secretary->can('clients.edit'));
        $c = $this->clientAt('meeting', $secretary);

        $url = "/leads/{$c->id}/workflow/meeting";
        $this->actingAs($this->user('owner_secretary'))->postJson($url, ['meeting_at' => '2026-12-20 10:00'])->assertForbidden();
        $this->actingAs($secretary)->post($url, ['cost_type' => 'other'])->assertSessionHasErrors('cost_type');
        $this->actingAs($secretary)->post($url, ['meeting_at' => '2026-12-20 10:00'])->assertSessionHasNoErrors();
        try {
            $this->svc->complete($c, $secretary);
            $this->fail('expected ValidationException');
        } catch (ValidationException) {
        }
        $this->actingAs($secretary)->post($url, ['held' => true, 'outcome' => 'وافق', 'cost_type' => 'boq'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-20 10:00', $this->svc->meetingMeta($c)['meeting_at']);

        $this->assertSame('price3d', $this->svc->complete($c, $secretary)->stage);
        $this->assertSame('boq', $this->svc->meetingMeta($c)['cost_type']);
        $this->expectException(ValidationException::class);
        $this->svc->recordMeeting($c, ['cost_type' => 'cost_plus'], $this->user('admin'));
    }

    #[Test]
    public function scheduling_notifies_the_chosen_attendee_and_done_needs_a_date(): void
    {
        $secretary = $this->user('owner_secretary');
        $owner = $this->user('admin');
        $c = $this->clientAt('meeting', $secretary);
        $url = "/leads/{$c->id}/workflow/meeting";
        $sent = fn () => \Illuminate\Support\Facades\DB::table('notifications')->where('data', 'like', '%2026-12-30 12:00%')->count();

        $this->actingAs($secretary)->post($url, ['held' => true])->assertSessionHasErrors('meeting_at');
        $this->actingAs($secretary)->post($url, ['attendee_id' => 999999])->assertSessionHasErrors('attendee_id');
        $this->actingAs($secretary)->post($url, ['meeting_at' => '2026-12-30 12:00', 'attendee_id' => $owner->id])->assertSessionHasNoErrors();
        $this->assertSame(1, $sent());
        $this->actingAs($secretary)->post($url, ['meeting_at' => '2026-12-30 12:00', 'attendee_id' => $owner->id, 'held' => true])->assertSessionHasNoErrors();
        $this->assertSame(1, $sent());
        $this->assertNotEmpty($this->svc->meetingMeta($c)['held_at']);
    }

    #[Test]
    public function visit_is_followed_by_meeting_even_without_a_secretary(): void
    {
        $c = $this->clientAt('meeting');
        $this->assertNull($this->svc->assignee('meeting', $c));
        $this->expectException(AuthorizationException::class);
        $this->svc->recordMeeting($c, ['cost_type' => 'boq'], $this->user('sales'));
    }

    #[Test]
    public function legacy_clients_past_the_visit_are_not_pulled_back(): void
    {
        $admin = $this->user('admin');
        foreach (['materials', 'offer'] as $stage) {
            $c = $this->clientAt($stage);
            $this->assertSame($stage, ClientWorkflowService::currentStage($c->assignments()->get()));
        }
        $done = $this->clientAt('offer');
        $done->assignments()->first()->update(['completed_at' => now(), 'meta' => ['sent_to_client' => true]]);
        $this->assertSame('done', ClientWorkflowService::currentStage($done->assignments()->get()));

        // إنهاء الخامات لعميل قديم يذهب للتسعير
        $c = $this->clientAt('materials');
        \App\Models\ClientMaterial::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'name' => 'x', 'quantity' => 1, 'unit' => 'م2', 'availability' => 'available']);
        $this->assertSame('boq_pricing', $this->svc->complete($c, $admin)->stage);
        $this->assertSame('visit', $this->svc->rewind($c, 'visit', $admin)->stage);
    }
}
