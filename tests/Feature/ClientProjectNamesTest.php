<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientProjectNamesTest extends TestCase
{
    #[Test]
    public function project_names_are_trimmed_and_deduplicated_on_store(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        $role = Role::create(['name' => 'r', 'slug' => 'r', 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', ['clients.view', 'clients.create'])->pluck('id'));
        $user = User::factory()->create(['role' => 'manager', 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();
        $this->actingAs($user, 'web');

        $this->post(route('clients.store'), [
            'name' => 'عميل', 'email' => 'p@example.com', 'status' => 'prospect', 'phone' => '+201000000050', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'unit_finishing' => 'محارة', 'unit_area' => '150',
            'project_names' => ['A', 'B', ' A '],
        ], ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])->assertRedirect();

        $this->assertSame(['A', 'B'], Client::where('email', 'p@example.com')->firstOrFail()->project_names);
    }
}
