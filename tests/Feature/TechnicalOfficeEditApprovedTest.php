<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TechnicalOfficeEditApprovedTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function userWith(array $slugs): User
    {
        $role = Role::create(['slug' => 'to_'.uniqid(), 'name' => 'T', 'name_ar' => 'ت', 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
        $user = User::factory()->create(['role' => $role->slug, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    #[Test]
    public function approved_study_is_editable_only_with_the_permission(): void
    {
        $base = ['workflow.materials.view', 'workflow.materials.add', 'workflow.materials.manage', 'clients.view'];
        $plain = $this->userWith($base);
        $editor = $this->userWith([...$base, 'workflow.materials.edit_approved']);
        $c = Client::create(['tenant_id' => Tenant::query()->value('id'), 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
        $row = ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => 'materials', 'user_id' => $plain->id, 'assigned_at' => now(), 'completed_at' => now(), 'meta' => ['returned' => false]]);
        $line = ['name' => 'جبس', 'unit' => 'م2', 'quantity' => 5];

        $this->actingAs($plain, 'web')->post("/technical-office/{$c->id}/materials", $line)->assertForbidden();

        $this->actingAs($editor, 'web')->post("/technical-office/{$c->id}/materials", $line)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, $c->materials()->count());
        $this->assertDatabaseHas('client_activities', ['client_id' => $c->id, 'action' => 'workflow_updated', 'user_id' => $editor->id]);

        // المُرجَّعة ليست معتمدة: لا تكفي الصلاحية
        $row->update(['meta' => ['returned' => true]]);
        $this->post("/technical-office/{$c->id}/materials", $line)->assertForbidden();
    }
}
