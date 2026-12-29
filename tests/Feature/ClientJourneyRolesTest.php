<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ClientWorkflowService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientJourneyRolesTest extends TestCase
{
    use RefreshDatabase;

    use \Tests\Concerns\MakesDepartmentManager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function user(string $column, array $roles = []): User
    {
        $user = User::factory()->create(['role' => $column, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles(Role::whereIn('slug', $roles ?: [$column])->pluck('id')->all());
        $user->clearPermissionSlugsCache();

        return $user;
    }

    #[Test]
    public function role_added_from_roles_page_gets_the_stage_and_is_money_blind(): void
    {
        $designer = $this->user('employee', ['employee', 'designer_3d']);
        $client = Client::create(['tenant_id' => $designer->tenant_id, 'name' => 'عميل', 'phone' => '01000000000']);

        $this->assertContains($designer->id, $this->offered($client, 'design3d'));
        $this->assertTrue($designer->isMoneyBlind());
        // القيد يسري إن حمله أي دور (المحاسب لم يعد يلغيه)
        $this->assertTrue($this->user('employee', ['employee', 'designer_3d', 'accountant'])->isMoneyBlind());
    }

    #[Test]
    public function design2d_goes_to_the_2d_designer_when_one_exists(): void
    {
        $designer = $this->user('designer_2d');
        $client = Client::create(['tenant_id' => $designer->tenant_id, 'name' => 'عميل', 'phone' => '01000000009']);

        $accountant = $this->user('accountant');

        $offered = $this->offered($client, 'design2d');
        $this->assertContains($designer->id, $offered);
        $this->assertNotContains($accountant->id, $offered);
    }

    /** من يعرضهم النظام على مدير المكتب الفني لهذه المرحلة. */
    private function offered(Client $client, string $stage): array
    {
        $boss = $this->makeManager($this->user('employee'), 'technical_office');
        $open = \App\Models\ClientAssignment::create(['tenant_id' => $client->tenant_id, 'client_id' => $client->id, 'stage' => $stage, 'user_id' => $boss->id, 'assigned_at' => now()]);

        return app(ClientWorkflowService::class)->departmentCandidates($client, $open, $boss)->pluck('id')->all();
    }

    #[Test]
    public function the_moderator_who_enters_the_lead_holds_the_data_stage(): void
    {
        $this->user('moderator');
        $entering = $this->user('moderator');
        $sales = $this->user('sales');
        $this->actingAs($entering);

        $client = Client::create(['tenant_id' => $entering->tenant_id, 'name' => 'عميل', 'phone' => '01000000002', 'assigned_to' => $sales->id]);

        $this->assertSame($entering->id, $client->currentAssignment->user_id);
        $this->assertSame($sales->id, (int) $client->fresh()->assigned_to);
    }

    #[Test]
    public function chosen_sales_owner_books_and_stays_owner_through_later_stages(): void
    {
        $admin = $this->user('admin');
        $moderator = $this->user('moderator');
        $this->user('sales');
        $chosen = $this->user('sales');
        $svc = app(ClientWorkflowService::class);

        $client = Client::create(['tenant_id' => $admin->tenant_id, 'name' => 'عميل', 'phone' => '01000000001', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'assigned_to' => $chosen->id]);
        $this->assertSame($moderator->id, $client->currentAssignment->user_id);
        $client->forceFill(['is_qualified' => true])->save();

        $booking = $svc->complete($client, $admin, 'data');
        $this->assertSame($chosen->id, $booking->user_id);
        $booking->update(['meta' => ['visit_at' => 'x']]);
        $svc->complete($client, $admin, 'booking');

        $this->assertSame($chosen->id, (int) $client->fresh()->assigned_to);
    }

    #[Test]
    public function only_sales_role_holders_are_flagged_for_sales_owner(): void
    {
        $sales = $this->user('sales');
        $moderator = $this->user('moderator');

        $flags = User::flagSales(User::query()->get())->pluck('is_sales', 'id');

        $this->assertTrue($flags[$sales->id]);
        $this->assertFalse($flags[$moderator->id]);
    }

    #[Test]
    public function any_employee_who_sees_the_client_can_add_a_stage_note(): void
    {
        $designer = $this->user('employee', ['employee', 'designer_3d']);
        $client = Client::create(['tenant_id' => $designer->tenant_id, 'name' => 'عميل', 'phone' => '01000000021', 'assigned_to' => $designer->id]);
        $this->assertFalse($designer->can('clients.edit'));

        $this->actingAs($designer)->post("/leads/{$client->id}/workflow/note", ['stage' => 'visit', 'note' => 'المقاس محتاج مراجعة'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('client_activities', ['client_id' => $client->id, 'user_id' => $designer->id, 'action' => 'stage_note', 'new_value' => 'visit', 'old_value' => 'المقاس محتاج مراجعة']);

        // مرحلة العرض مخفية عن الأعمى مالياً
        $this->actingAs($designer)->post("/leads/{$client->id}/workflow/note", ['stage' => 'offer', 'note' => 'x'])->assertSessionHasErrors('stage');
    }

    #[Test]
    public function only_the_stage_holder_sets_the_visit_location(): void
    {
        $engineer = $this->user('employee');
        $other = $this->user('employee');
        $client = Client::create(['tenant_id' => $engineer->tenant_id, 'name' => 'عميل', 'phone' => '01000000022', 'assigned_to' => $other->id]);
        $client->assignments()->create(['tenant_id' => $engineer->tenant_id, 'stage' => 'visit', 'user_id' => $engineer->id, 'assigned_at' => now()]);
        $url = "/leads/{$client->id}/workflow/visit-location";

        $this->actingAs($other)->post($url, ['visit_location' => 'x'])->assertForbidden();
        $this->actingAs($engineer)->post($url, ['visit_location' => 'https://maps.app.goo.gl/abc'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('https://maps.app.goo.gl/abc', $client->fresh()->visit_location);
    }

    #[Test]
    public function client_history_is_sent_only_with_the_history_permission(): void
    {
        $engineer = $this->user('site_engineer');
        $client = Client::create(['tenant_id' => $engineer->tenant_id, 'name' => 'عميل', 'phone' => '01000000023', 'assigned_to' => $engineer->id]);

        $this->actingAs($engineer)->get(route("clients.show", $client))->assertOk()->assertInertia(fn ($p) => $p->where('can_history', true));

        $role = Role::where('slug', 'site_engineer')->first();
        $role->permissions()->detach(\App\Models\Permission::where('slug', 'clients.history.view')->value('id'));
        \App\Services\RbacCacheService::bumpVersion();
        $engineer->clearPermissionSlugsCache();

        $this->actingAs($engineer->fresh())->get(route("clients.show", $client))
            ->assertInertia(fn ($p) => $p->where('can_history', false)->where('activities', []));
    }
}
