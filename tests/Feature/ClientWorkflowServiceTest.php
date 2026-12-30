<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\ClientDocument;
use App\Models\ClientMaterial;
use App\Models\Role;
use App\Models\SupplyOrder;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ClientWorkflowService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\FillsInspectionCard;
use Tests\TestCase;

class ClientWorkflowServiceTest extends TestCase
{
    use \Tests\Concerns\MakesDepartmentManager;

    use FillsInspectionCard;

    private ClientWorkflowService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        // هذه الاختبارات تتحكم في بدء الرحلة بنفسها
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        $this->svc = new ClientWorkflowService;
    }

    private function user(string $slug, array $attrs = []): User
    {
        $user = User::factory()->create($attrs + ['role' => $slug, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([Role::where('slug', $slug)->value('id')]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function client(array $attrs = []): Client
    {
        $c = Client::create(array_diff_key($attrs, ['is_qualified' => 1]) + ['tenant_id' => Tenant::query()->value('id'), 'name' => 'عميل', 'phone' => '01000000000', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
        $c->forceFill(['is_qualified' => $attrs['is_qualified'] ?? true])->save();

        return $c;
    }

    private function load(User $u, int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            ClientAssignment::create(['tenant_id' => $u->tenant_id, 'client_id' => $this->client()->id, 'stage' => 'booking', 'user_id' => $u->id, 'assigned_at' => now()]);
        }
    }

    #[Test]
    public function assigns_least_loaded_user(): void
    {
        $busy = $this->user('sales');
        $free = $this->user('sales');
        $this->load($busy, 2);
        $this->assertSame($free->id, $this->svc->assignee('booking', $this->client())->id);
    }

    #[Test]
    public function tie_breaks_by_lowest_id(): void
    {
        $a = $this->user('sales');
        $this->user('sales');
        $this->assertSame($a->id, $this->svc->assignee('booking', $this->client())->id);
    }

    #[Test]
    public function visit_goes_to_the_technical_office_manager(): void
    {
        $this->user('site_engineer', ['areas' => ['التجمع']]);
        $boss = $this->makeManager($this->user('employee'), 'technical_office');
        $this->assertSame($boss->id, $this->svc->assignee('visit', $this->client())->id);
    }

    #[Test]
    public function completing_requires_the_unit_location(): void
    {
        $admin = $this->user('admin');
        $c = $this->client(['unit_location' => null, 'unit_area' => '100']);
        $c->qualify($admin->id);
        $this->svc->start($c);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('مكان الوحدة');
        $this->svc->complete($c, $admin);
    }

    #[Test]
    public function no_candidate_leaves_row_unassigned_and_notifies_admin(): void
    {
        $admin = $this->user('admin');
        $c = $this->client();
        $mod = $this->user('moderator');
        $c->update(['assigned_to' => $mod->id]);
        $this->svc->start($c);
        $this->svc->complete($c, $admin); // booking: no sales user exists
        $row = $c->assignments()->where('stage', 'booking')->first();
        $this->assertNull($row->user_id);
        $this->assertSame($mod->id, $c->fresh()->assigned_to);
        $this->assertSame(1, $admin->notifications()->where('data->title', 'عميل بلا مسؤول')->count());
    }

    #[Test]
    public function complete_requires_stage_preconditions(): void
    {
        $admin = $this->user('admin');
        $sales = $this->user('sales');
        $eng = $this->makeManager($this->user('site_engineer', ['areas' => ['التجمع']]), 'technical_office');
        $tech = $this->user('technical_office');
        $this->user('accountant');
        $c = $this->client(['is_qualified' => false]);
        $this->svc->start($c);

        $fails = function () use ($c, $admin) {
            try {
                $this->svc->complete($c, $admin);
                $this->fail('expected ValidationException');
            } catch (ValidationException) {
                $this->assertNotNull($c->assignments()->whereNull('completed_at')->first());
            }
        };

        $fails();
        $c->qualify($admin->id);
        $this->assertSame('booking', $this->svc->complete($c, $admin)->stage);

        $fails();
        $c->assignments()->whereNull('completed_at')->first()->update(['meta' => ['visit_at' => '2026-12-20 10:00']]);
        $this->assertSame($eng->id, $this->svc->complete($c, $sales)->user_id);

        $fails();
        $this->svc->waiveVisitFee($c, $admin);
        $fails(); // الرسوم وحدها لا تكفي بلا بطاقة المعاينة
        $this->fillCard($c);
        $design = $this->svc->complete($c, $eng);
        // لا يوجد مصمم 2D: المهندس يكمل
        $this->assertSame(['design2d', $eng->id], [$design->stage, $design->user_id]);

        $fails();
        ClientDocument::create(['client_id' => $c->id, 'tenant_id' => $c->tenant_id, 'name' => 'x', 'filename' => 'x', 'original_filename' => 'x', 'file_path' => 'x', 'file_size' => 1, 'mime_type' => 'image/png', 'file_type' => '2d', 'review_status' => 'approved', 'uploaded_by' => $eng->id]);
        $this->assertSame('meeting', $this->svc->complete($c, $eng)->stage);

        $fails();
        $this->svc->recordMeeting($c, ['meeting_at' => '2026-12-22 10:00', 'held' => true, 'cost_type' => 'cost_plus'], $admin);
        $this->assertSame('price3d', $this->svc->complete($c, $admin)->stage);

        $fails();
        $c->assignments()->whereNull('completed_at')->first()->update(['meta' => ['price_amount' => 100, 'paid_at' => now()->toIso8601String()]]);
        $this->assertSame('design3d', $this->svc->complete($c, $admin)->stage);

        $fails();
        ClientDocument::create(['client_id' => $c->id, 'tenant_id' => $c->tenant_id, 'name' => 'x', 'filename' => 'x', 'original_filename' => 'x', 'file_path' => 'x', 'file_size' => 1, 'mime_type' => 'image/png', 'file_type' => ClientWorkflowService::LABELS['design3d'], 'review_status' => 'approved', 'uploaded_by' => $eng->id]);
        $this->assertSame('shop_drawing', $this->svc->complete($c, $admin)->stage);
        $this->assertSame($eng->id, $this->svc->complete($c, $admin)->user_id); // مدير المكتب الفني يوزع

        $fails();
        ClientMaterial::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'name' => 'رخام', 'quantity' => 1, 'unit' => 'م2', 'availability' => 'available']);
        $this->assertSame('boq_pricing', $this->svc->complete($c, $eng)->stage);
        $fails();
        $this->priceBoq($c);
        $this->assertSame('offer', $this->svc->complete($c, $admin)->stage);

        $fails(); // no quote/contract/sent flag
        $this->assertNull($this->svc->complete($c, $admin, 'data'), 'stale stage is a no-op');
    }

    #[Test]
    public function offer_completion_closes_journey(): void
    {
        $admin = $this->user('admin');
        $c = $this->client();
        $this->svc->start($c);
        foreach (['data', 'booking', 'visit', 'design2d', 'meeting', 'price3d', 'design3d', 'shop_drawing', 'materials', 'boq_pricing'] as $stage) {
            $row = $c->assignments()->whereNull('completed_at')->first();
            $this->assertSame($stage, $row->stage);
            $row->update(['completed_at' => now()]);
            ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => array_keys(ClientWorkflowService::STAGES)[array_search($stage, array_keys(ClientWorkflowService::STAGES)) + 1], 'assigned_at' => now()]);
        }
        $offer = $c->assignments()->whereNull('completed_at')->first();
        $this->assertSame('offer', $offer->stage);
        $offer->update(['meta' => ['sent_to_client' => true]]);
        \Illuminate\Support\Facades\DB::table('price_quotes')->insert(['tenant_id' => $c->tenant_id, 'quote_number' => 'Q-1', 'client_id' => $c->id, 'client_name' => 'x', 'total' => 100, 'quote_date' => now(), 'created_at' => now(), 'updated_at' => now()]);
        \Illuminate\Support\Facades\DB::table('contracts')->insert(['contract_number' => 'C-1', 'subject' => 'x', 'client_id' => $c->id, 'value' => 1, 'start_date' => now(), 'created_at' => now(), 'updated_at' => now()]);

        $this->assertNull($this->svc->complete($c, $admin));
        $this->assertSame(0, $c->assignments()->whereNull('completed_at')->count());
    }

    #[Test]
    public function materials_with_shortage_need_supply_order(): void
    {
        $c = $this->client();
        $admin = $this->user('admin');
        $this->user('technical_office');
        $this->user('accountant');
        $row = ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => 'materials', 'assigned_at' => now()]);
        $m = ClientMaterial::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'name' => 'خشب', 'quantity' => 10, 'unit' => 'م2', 'availability' => 'partial', 'available_qty' => 4]);

        $this->assertNull($this->svc->complete($c, $admin, 'data'));
        $this->expectShortage($c, $admin);

        $order = SupplyOrder::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'number' => 'S-1', 'requested_at' => now()]);
        $m->update(['supply_order_id' => $order->id]);
        $this->assertSame('boq_pricing', $this->svc->complete($c, $admin)->stage);
    }

    private function priceBoq(Client $c): void
    {
        $boq = \App\Models\ClientBoq::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'status' => 'draft']);
        $boq->items()->create(['group_no' => 1, 'group_name' => 'g', 'description' => 'd', 'unit' => 'م2', 'qty' => 1, 'unit_price' => 100]);
    }

    private function expectShortage(Client $c, User $by): void
    {
        try {
            $this->svc->complete($c, $by);
            $this->fail('expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('أمر توريد', $e->errors()['stage'][0]);
        }
    }

    #[Test]
    public function complete_twice_creates_single_next_row(): void
    {
        $admin = $this->user('admin');
        $this->user('sales');
        $c = $this->client();
        $this->svc->start($c);
        $this->svc->complete($c, $admin, 'data');
        $this->assertNull($this->svc->complete($c, $admin, 'data'));
        $this->assertSame(1, $c->assignments()->where('stage', 'booking')->count());
    }

    #[Test]
    public function rewind_prefers_previous_holder(): void
    {
        $admin = $this->user('admin');
        $first = $this->user('sales');
        $this->user('sales');
        $c = $this->client();
        $this->svc->start($c);
        $this->svc->complete($c, $admin);
        $this->assertSame($first->id, $c->assignments()->where('stage', 'booking')->value('user_id'));
        $c->assignments()->whereNull('completed_at')->first()->update(['meta' => ['visit_at' => 'x']]);
        $this->load($first, 3); // first is now the busiest, but rewind still prefers him
        $this->svc->complete($c, $admin);
        $row = $this->svc->rewind($c, 'booking', $admin);
        $this->assertSame($first->id, $row->user_id);
        $this->assertSame($first->id, $c->fresh()->assigned_to);
        $this->assertSame(1, $c->assignments()->whereNull('completed_at')->count());
    }

    #[Test]
    public function admin_can_complete_any_stage_but_other_users_cannot(): void
    {
        $admin = $this->user('admin');
        $holder = $this->user('sales');
        $other = $this->user('sales');
        $c = $this->client();
        ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => 'booking', 'user_id' => $holder->id, 'assigned_at' => now(), 'meta' => ['visit_at' => 'x']]);
        try {
            $this->svc->complete($c, $other);
            $this->fail('expected AuthorizationException');
        } catch (AuthorizationException) {
        }
        $this->assertSame('visit', $this->svc->complete($c, $admin)->stage);
    }

    #[Test]
    public function current_assignment_finds_open_row_even_if_a_newer_row_is_closed(): void
    {
        $c = $this->client();
        $open = ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => 'data', 'assigned_at' => now()]);
        ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => 'booking', 'assigned_at' => now(), 'completed_at' => now()]);
        $this->assertSame($open->id, $c->currentAssignment?->id);
    }

    #[Test]
    public function start_twice_yields_single_open_data_row(): void
    {
        $c = $this->client();
        $this->svc->start($c);
        $this->svc->start($c);
        $this->assertSame(1, $c->assignments()->whereNull('completed_at')->where('stage', 'data')->count());
    }

    #[Test]
    public function reassign_is_admin_only_and_validates_target(): void
    {
        $admin = $this->user('admin');
        $holder = $this->user('sales');
        $target = $this->user('sales');
        $c = $this->client();
        ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => 'booking', 'user_id' => $holder->id, 'assigned_at' => now()]);
        try {
            $this->svc->reassign($c, $target, $holder);
            $this->fail('expected AuthorizationException');
        } catch (AuthorizationException) {
        }
        foreach ([$this->user('client'), $this->user('sales', ['status' => 'inactive'])] as $bad) {
            try {
                $this->svc->reassign($c, $bad, $admin);
                $this->fail('expected ValidationException');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('to', $e->errors());
            }
        }
        $this->svc->reassign($c, $target, $admin);
        $this->assertSame($target->id, $c->assignments()->whereNull('completed_at')->value('user_id'));
        $this->assertSame($target->id, $c->fresh()->assigned_to);

        // أي دور يقدر يمسك المرحلة، مش دور المرحلة بس
        $other = $this->user('staff');
        $this->svc->reassign($c, $other, $admin);
        $this->assertSame($other->id, $c->fresh()->assigned_to);
    }

    #[Test]
    public function money_blind_user_cannot_hold_the_offer_stage(): void
    {
        $c = $this->client();
        ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => 'offer', 'user_id' => null, 'assigned_at' => now()]);

        $this->expectException(ValidationException::class);
        $this->svc->reassign($c, $this->user('sales'), $this->user('admin'));
    }

    #[Test]
    public function rewind_is_admin_only_and_needs_an_earlier_stage(): void
    {
        $admin = $this->user('admin');
        $holder = $this->user('sales');
        $c = $this->client();
        ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => 'booking', 'user_id' => $holder->id, 'assigned_at' => now()]);
        try {
            $this->svc->rewind($c, 'data', $holder);
            $this->fail('expected AuthorizationException');
        } catch (AuthorizationException) {
        }
        foreach (['booking', 'visit', 'bogus'] as $bad) {
            try {
                $this->svc->rewind($c, $bad, $admin);
                $this->fail('expected ValidationException');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('stage', $e->errors());
            }
        }
        $this->assertSame('data', $this->svc->rewind($c, 'data', $admin)->stage);
        $this->assertSame(1, $c->assignments()->whereNull('completed_at')->count());
    }

    #[Test]
    public function close_open_logs_activity_and_tolerates_no_open_row(): void
    {
        $admin = $this->user('admin');
        $c = $this->client();
        $this->svc->closeOpen($c, $admin);
        $this->svc->start($c);
        $before = $c->activities()->count();
        $this->svc->closeOpen($c, $admin, 'خسارة');
        $this->assertSame(0, $c->assignments()->whereNull('completed_at')->count());
        $act = $c->activities()->where('action', 'workflow_closed')->latest('id')->first();
        $this->assertSame($before + 1, $c->activities()->count());
        $this->assertSame($admin->id, $act->user_id);
        $this->assertStringContainsString('خسارة', $act->description);
    }
}
