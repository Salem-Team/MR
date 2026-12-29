<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\ClientMaterial;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TechnicalOfficePermissionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    /** مستخدم بدور مخصص يحمل الصلاحيات المعطاة فقط. */
    private function userWith(array $slugs): User
    {
        $role = Role::create(['slug' => 'to_'.uniqid(), 'name' => 'T', 'name_ar' => 'ت', 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
        $user = User::factory()->create(['role' => $role->slug, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function client(User $holder): Client
    {
        $c = Client::create(['tenant_id' => Tenant::query()->value('id'), 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
        ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => 'materials', 'user_id' => $holder->id, 'assigned_at' => now()]);

        return $c;
    }

    #[Test]
    public function view_only_role_opens_pages_but_cannot_export_import_add_or_complete(): void
    {
        $u = $this->userWith(['workflow.materials.view', 'clients.view']);
        $c = $this->client($u);
        $this->actingAs($u, 'web');

        $this->get('/technical-office')->assertOk();
        $this->get('/technical-office/shortages')->assertOk();
        $this->get("/technical-office/{$c->id}")->assertOk();

        foreach (['/technical-office/export', '/technical-office/shortages/export', '/technical-office/supply-orders/export', "/technical-office/{$c->id}/export",
            '/technical-office/template', "/technical-office/{$c->id}/template"] as $url) {
            $this->get($url)->assertForbidden();
        }
        foreach (['/technical-office', '/technical-office/import', '/technical-office/shortages', '/technical-office/shortages/import', "/technical-office/{$c->id}/materials",
            "/technical-office/{$c->id}/supply-order", "/technical-office/{$c->id}/complete"] as $url) {
            $this->post($url, ['stage' => 'materials'])->assertForbidden();
        }
    }

    /** منذ 1.8.13: المسندة إليه المرحلة ينهيها لهذا العميل فقط، ولو بلا صلاحية الاعتماد. */
    #[Test]
    public function materials_stage_is_completed_from_the_journey_by_its_assignee_only(): void
    {
        $u = $this->userWith(['workflow.materials.view', 'clients.view']);
        $c = $this->client($u);
        $other = $this->client(User::factory()->create(['role' => 'technical_office', 'status' => 'active', 'tenant_id' => $c->tenant_id]));
        foreach ([$c, $other] as $client) {
            ClientMaterial::create(['tenant_id' => $client->tenant_id, 'client_id' => $client->id, 'name' => 'أسمنت', 'unit' => 'شيكارة', 'quantity' => 1, 'availability' => 'available']);
        }
        $this->assertTrue($u->can('view', $other)); // الرفض من فحص المرحلة لا من رؤية العميل

        $this->actingAs($u, 'web');
        foreach ([[], ['stage' => 'materials']] as $data) {
            $this->post("/leads/{$other->id}/workflow/complete", $data)->assertForbidden();
        }
        $this->assertNull(ClientAssignment::where('client_id', $other->id)->where('stage', 'materials')->value('completed_at'));

        $this->post("/leads/{$c->id}/workflow/complete")->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull(ClientAssignment::where('client_id', $c->id)->where('stage', 'materials')->value('completed_at'));
    }

    #[Test]
    public function each_granular_permission_unlocks_its_action_only(): void
    {
        $u = $this->userWith(['workflow.materials.export']);
        $this->actingAs($u, 'web')->get('/technical-office/export')->assertOk();
        $this->get('/technical-office')->assertForbidden();

        $u2 = $this->userWith(['workflow.materials.import']);
        $this->actingAs($u2, 'web')->get('/technical-office/template')->assertOk();
        $this->get('/technical-office/export')->assertForbidden();
    }

    #[Test]
    public function manage_role_keeps_full_access_and_sales_is_forbidden(): void
    {
        $tech = User::factory()->create(['role' => 'technical_office', 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $tech->syncRoles([Role::where('slug', 'technical_office')->value('id')]);
        $tech->clearPermissionSlugsCache();
        $c = $this->client($tech);

        $this->actingAs($tech, 'web');
        foreach (['/technical-office', '/technical-office/shortages', '/technical-office/export', '/technical-office/template', "/technical-office/{$c->id}"] as $url) {
            $this->get($url)->assertOk();
        }

        $manageOnly = $this->userWith(['workflow.materials.manage']);
        $this->actingAs($manageOnly, 'web')->get('/technical-office/export')->assertOk();

        $sales = User::factory()->create(['role' => 'sales', 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $sales->syncRoles([Role::where('slug', 'sales')->value('id')]);
        $sales->clearPermissionSlugsCache();
        $this->actingAs($sales, 'web')->get('/technical-office')->assertForbidden();
    }

    #[Test]
    public function order_actions_are_offered_only_while_the_materials_stage_is_open(): void
    {
        $u = $this->userWith(['workflow.materials.manage', 'clients.view']);
        $u->forceFill(['role' => 'admin'])->save();
        $open = $this->client($u);
        $closed = $this->client($u);
        foreach ([$open, $closed] as $i => $c) {
            \App\Models\SupplyOrder::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'status' => 'requested', 'number' => "SO-{$i}", 'requested_by' => $u->id, 'requested_at' => now()]);
        }
        ClientAssignment::where('client_id', $closed->id)->update(['completed_at' => now()]);

        $this->actingAs($u, 'web')->get('/technical-office/shortages')->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('orders.0.can_act', false)
                ->where('orders.1.can_act', true));
    }
}
