<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\LeadStatus;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ClientWorkflowService;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientStagePermissionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        LeadStatus::withoutGlobalScopes()->update(['tenant_id' => Tenant::query()->value('id')]);
    }

    private function user(string $slug): User
    {
        $user = User::factory()->create(['role' => $slug, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([Role::where('slug', $slug)->value('id')]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function visitClient(User $holder): Client
    {
        $c = Client::create(['tenant_id' => Tenant::query()->value('id'), 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
        $c->forceFill(['assigned_to' => $holder->id])->saveQuietly();
        ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => 'visit', 'user_id' => $holder->id, 'assigned_at' => now()]);

        return $c;
    }

    private function revoke(Role $role, string $slug): void
    {
        $role->permissions()->detach(Permission::withoutGlobalScopes()->where('slug', $slug)->value('id'));
    }

    #[Test]
    public function recording_the_visit_fee_needs_the_visit_act_permission(): void
    {
        $engineer = $this->user('site_engineer');
        $c = $this->visitClient($this->user('site_engineer'));
        // المسند إليه المرحلة مستثنى منذ 1.8.13؛ مرحلة سابقة منتهية تكفي للرؤية لا للتنفيذ
        ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => 'booking', 'user_id' => $engineer->id, 'assigned_at' => now(), 'completed_at' => now()]);

        $this->revoke(Role::where('slug', 'site_engineer')->first(), 'clients.stage.visit.act');
        $engineer->clearPermissionSlugsCache();
        $this->assertTrue($engineer->can('view', $c));
        $this->actingAs($engineer)->post("/leads/{$c->id}/workflow/visit-fee", ['amount' => 100])->assertForbidden();

        $granted = $this->user('site_engineer');
        $c2 = $this->visitClient($granted);
        $granted->roles()->first()->permissions()->syncWithoutDetaching([Permission::withoutGlobalScopes()->where('slug', 'clients.stage.visit.act')->value('id')]);
        $granted->clearPermissionSlugsCache();
        $this->actingAs($granted)->post("/leads/{$c2->id}/workflow/visit-fee", ['amount' => 100])->assertSessionHasNoErrors()->assertStatus(302);
    }

    #[Test]
    public function assignment_picks_users_holding_the_permission_not_just_the_role(): void
    {
        $withRole = $this->user('site_engineer');
        $roleOnly = $this->user('site_engineer');
        // اعتماد المكتب الفني: المحاسب ليس مهندساً لكنه يمنح صلاحية المعاينة تجاوزاً
        $pid = Permission::withoutGlobalScopes()->where('slug', 'clients.stage.visit.act')->value('id');
        $override = $this->user('accountant');
        $override->permissionOverrides()->create(['permission_id' => $pid, 'granted' => true]);
        $roleOnly->permissionOverrides()->create(['permission_id' => $pid, 'granted' => false]);

        $ids = User::query()->holdingStagePermission('visit')->pluck('id')->all();

        $this->assertContains($withRole->id, $ids);
        $this->assertContains($override->id, $ids);
        $this->assertNotContains($roleOnly->id, $ids);
        $this->assertNotContains($this->user('moderator')->id, $ids);
    }

    #[Test]
    public function assignee_ignores_a_user_with_the_role_but_without_the_permission(): void
    {
        $this->revoke(Role::where('slug', 'designer_3d')->first(), 'clients.stage.design3d.act');
        $c = Client::create(['tenant_id' => Tenant::query()->value('id'), 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
        $this->user('designer_3d');

        $this->assertNull(app(ClientWorkflowService::class)->assignee('design3d', $c));
    }

    #[Test]
    public function permission_migration_is_idempotent(): void
    {
        $migration = require database_path('migrations/2026_12_21_100000_add_client_stage_permissions.php');
        $before = Role::where('slug', 'accountant')->first()->permissions()->count();
        $migration->up();
        $migration->up();

        $this->assertSame($before, Role::where('slug', 'accountant')->first()->permissions()->count());
        $this->assertTrue(Role::where('slug', 'accountant')->first()->permissions()->where('slug', 'clients.stage.offer.act')->exists());
    }
}
