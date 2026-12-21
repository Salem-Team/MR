<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ClientService;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LeadMultiAssigneeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function user(string $slug, ?int $tenantId = null): User
    {
        $user = User::factory()->create(['role' => $slug, 'status' => 'active', 'tenant_id' => $tenantId ?? Tenant::query()->value('id')]);
        $user->syncRoles([Role::where('slug', $slug)->value('id')]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function client(): Client
    {
        return Client::create(['tenant_id' => Tenant::query()->value('id'), 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
    }

    private function helpers(Client $client): array
    {
        return $client->helpers()->pluck('users.id')->sort()->values()->all();
    }

    #[Test]
    public function assign_with_helpers_keeps_primary_out_and_helper_sees_the_lead(): void
    {
        $admin = $this->user('admin');
        [$a, $b] = [$this->user('sales'), $this->user('sales')];
        $c = $this->client();

        $this->actingAs($admin, 'web')->patch(route('clients.assign', $c), ['assigned_to' => $a->id, 'helper_ids' => [$a->id, $b->id]])->assertSessionHasNoErrors();

        $this->assertSame($a->id, (int) $c->fresh()->assigned_to);
        $this->assertSame([$b->id], $this->helpers($c));
        $this->assertTrue($c->fresh()->isAccessibleToEmployeeViaProjects($b));
        $this->assertTrue(Client::query()->whereAccessibleToEmployeeViaProjects($b)->whereKey($c->id)->exists());
        $this->assertDatabaseHas('client_activities', ['client_id' => $c->id, 'action' => 'assignment_changed', 'description' => "تم إسناد العميل إلى: {$a->name} (مساعدين: {$b->name})"]);

        // غياب helper_ids لا يمسح المساعدين
        $this->actingAs($admin, 'web')->patch(route('clients.assign', $c), ['assigned_to' => $a->id])->assertSessionHasNoErrors();
        $this->assertSame([$b->id], $this->helpers($c));

        // المسؤول null يمسحهم
        $this->actingAs($admin, 'web')->patch(route('clients.assign', $c), ['assigned_to' => null])->assertSessionHasNoErrors();
        $this->assertSame([], $this->helpers($c));
    }

    #[Test]
    public function helper_from_another_tenant_is_rejected(): void
    {
        $other = Tenant::query()->create(['name' => 'آخر', 'slug' => 'other-'.uniqid()]);
        $admin = $this->user('admin');
        $foreign = $this->user('sales', $other->id);
        $c = $this->client();

        $this->actingAs($admin, 'web')->patch(route('clients.assign', $c), ['assigned_to' => $admin->id, 'helper_ids' => [$foreign->id]])->assertSessionHasErrors('helper_ids.0');
        $this->assertSame([], $this->helpers($c));
    }

    #[Test]
    public function distribute_is_round_robin_in_sent_order_and_clears_helpers(): void
    {
        $admin = $this->user('admin');
        [$a, $b, $h] = [$this->user('sales'), $this->user('sales'), $this->user('sales')];
        $clients = collect(range(1, 5))->map(fn () => $this->client());
        $clients[0]->helpers()->attach($h->id);
        $ids = $clients->pluck('id')->reverse()->values()->all();

        $this->actingAs($admin, 'web')->patch(route('clients.bulk-assign'), ['ids' => $ids, 'user_ids' => [$a->id, $b->id], 'mode' => 'distribute'])->assertSessionHasNoErrors();

        $this->assertSame(
            [$a->id, $b->id, $a->id, $b->id, $a->id],
            collect($ids)->map(fn ($id) => (int) Client::find($id)->assigned_to)->all()
        );
        $this->assertSame([], $this->helpers($clients[0]));
    }

    #[Test]
    public function bulk_all_on_all_and_filter_finds_lead_by_helper(): void
    {
        $admin = $this->user('admin');
        [$a, $b] = [$this->user('sales'), $this->user('sales')];
        [$c, $other] = [$this->client(), $this->client()];

        $this->actingAs($admin, 'web')->patch(route('clients.bulk-assign'), ['ids' => [$c->id], 'assigned_to' => $a->id, 'helper_ids' => [$b->id]])->assertSessionHasNoErrors();

        $query = Client::query();
        ClientService::applyPanelFilters($query, ['assigned_to' => (string) $b->id]);
        $this->assertSame([$c->id], $query->pluck('clients.id')->all());

        // انتقال المسؤول تلقائياً إلى مساعد: يظهر مرة واحدة
        $c->refresh()->forceFill(['assigned_to' => $b->id])->saveQuietly();
        $this->assertSame([], $c->fresh()->helperIds());
    }

    #[Test]
    public function edit_form_update_without_helper_ids_keeps_helpers(): void
    {
        $admin = $this->user('admin');
        $h = $this->user('sales');
        $c = $this->client();
        $c->helpers()->attach($h->id);

        $this->actingAs($admin, 'web')->put(route('clients.update', $c), ['name' => 'جديد', 'status' => 'prospect', 'email' => $c->email, 'phone' => '+201000000080', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'unit_finishing' => 'محارة', 'unit_area' => '150'])->assertSessionHasNoErrors();

        $this->assertSame([$h->id], $this->helpers($c));
    }

    #[Test]
    public function edit_form_ignores_helper_ids_without_reassign_permission(): void
    {
        $sales = $this->user('sales');
        [$h, $new] = [$this->user('sales'), $this->user('sales')];
        $c = $this->client();
        $c->forceFill(['assigned_to' => $sales->id])->saveQuietly();
        $c->helpers()->attach($h->id);
        $this->assertFalse($sales->hasPermission('workflow.reassign'));

        $this->actingAs($sales, 'web')->put(route('clients.update', $c), ['name' => 'جديد', 'status' => 'prospect', 'email' => $c->email, 'phone' => '+201000000080', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'unit_finishing' => 'محارة', 'unit_area' => '150', 'helper_ids' => [$new->id]])->assertSessionHasNoErrors();

        $this->assertSame('جديد', $c->fresh()->name);
        $this->assertSame([$h->id], $this->helpers($c));
    }

    #[Test]
    public function stage_reassign_sets_helpers(): void
    {
        $admin = $this->user('admin');
        [$a, $b] = [$this->user('sales'), $this->user('sales')];
        $c = $this->client();
        \App\Models\ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => 'booking', 'user_id' => $admin->id, 'assigned_at' => now()]);

        $this->actingAs($admin, 'web')->post(route('clients.workflow.reassign', $c), ['user_id' => $a->id, 'helper_ids' => [$b->id]])->assertSessionHasNoErrors();

        $this->assertSame($a->id, (int) $c->fresh()->assigned_to);
        $this->assertSame([$b->id], $this->helpers($c));
    }

    #[Test]
    public function user_without_reassign_permission_is_forbidden(): void
    {
        $mod = $this->user('moderator');
        $c = $this->client();
        $c->helpers()->attach($mod->id);

        $this->actingAs($mod, 'web')->patchJson(route('clients.assign', $c), ['assigned_to' => $mod->id, 'helper_ids' => []])->assertForbidden();
        $this->assertSame([$mod->id], $this->helpers($c));
    }
}
