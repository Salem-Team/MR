<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientBulkActionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function user(string $slug): User
    {
        $user = User::factory()->create(['role' => $slug, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([Role::where('slug', $slug)->value('id')]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function client(): Client
    {
        return Client::create(['tenant_id' => Tenant::query()->value('id'), 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
    }

    #[Test]
    public function admin_assigns_and_deletes_selected_clients_only(): void
    {
        $admin = $this->user('admin');
        $sales = $this->user('sales');
        [$a, $b, $other] = [$this->client(), $this->client(), $this->client()];
        $ids = [$a->id, $b->id];

        $this->actingAs($admin, 'web')->patch(route('clients.bulk-assign'), ['ids' => $ids, 'assigned_to' => $sales->id])->assertSessionHasNoErrors();
        $this->assertSame($sales->id, (int) $a->fresh()->assigned_to);
        $this->assertSame($sales->id, (int) $b->fresh()->assigned_to);
        $this->assertNull($other->fresh()->assigned_to);

        $this->actingAs($admin, 'web')->delete(route('clients.bulk-destroy'), ['ids' => $ids])->assertSessionHasNoErrors();
        $this->assertSoftDeleted($a);
        $this->assertSoftDeleted($b);
        $this->assertNotSoftDeleted($other);
    }

    #[Test]
    public function select_all_returns_every_filtered_client_across_pages(): void
    {
        $this->actingAs($this->user('admin'), 'web');
        $ids = [$this->client()->id, $this->client()->id, $this->client()->id];

        $request = \Illuminate\Http\Request::create('/leads', 'GET', ['per_page' => 1, 'page' => 2]);
        $request->setUserResolver(fn () => auth()->user());
        $data = app(\App\Services\ClientService::class)->getIndexData($request);

        $this->assertEqualsCanonicalizing($ids, $data['all_ids']()->all());
    }

    #[Test]
    public function moderator_cannot_bulk_assign_or_delete(): void
    {
        $mod = $this->user('moderator');
        $c = $this->client();

        $this->actingAs($mod, 'web')->patchJson(route('clients.bulk-assign'), ['ids' => [$c->id], 'assigned_to' => $mod->id])->assertForbidden();
        $this->actingAs($mod, 'web')->deleteJson(route('clients.bulk-destroy'), ['ids' => [$c->id]])->assertForbidden();
        $this->assertNotSoftDeleted($c);
    }
}
