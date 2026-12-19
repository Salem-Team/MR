<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CrmOption;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientUnitLocationOptionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function headers(): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ];
    }

    private function userWith(array $slugs): User
    {
        $role = Role::create(['name' => 'r'.uniqid(), 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
        $user = User::factory()->create([
            'role' => 'manager',
            'status' => 'active',
            'tenant_id' => Tenant::query()->value('id'),
        ]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();
        $this->actingAs($user, 'web');

        return $user;
    }

    #[Test]
    public function edit_and_index_expose_the_tenant_area_options(): void
    {
        $user = $this->userWith(['clients.view', 'clients.edit', 'clients.potential.view']);
        $area = 'التجمع الخامس '.uniqid();
        CrmOption::create([
            'tenant_id' => $user->tenant_id,
            'type' => 'area',
            'name' => $area,
            'sort_order' => 1,
            'is_active' => true,
        ]);
        CrmOption::create([
            'tenant_id' => $user->tenant_id,
            'type' => 'area',
            'name' => 'منطقة معطلة',
            'sort_order' => 2,
            'is_active' => false,
        ]);

        $client = Client::create([
            'tenant_id' => $user->tenant_id,
            'name' => 'عميل',
            'email' => uniqid().'@example.com',
            'status' => 'prospect',
            'unit_location' => 'عنوان قديم غير مدرج',
        ]);

        $edit = $this->get(route('clients.show', ['client' => $client, 'edit' => 1]), $this->headers())->assertOk();
        $editAreas = $edit->json('props.edit_form.crm_options.area');
        $this->assertIsArray($editAreas);
        $this->assertContains($area, $editAreas);
        $this->assertNotContains('منطقة معطلة', $editAreas);

        $index = $this->get(route('clients.index'), $this->headers())->assertOk();
        $indexAreas = $index->json('props.areas');
        $this->assertIsArray($indexAreas);
        $this->assertContains($area, $indexAreas);
        $this->assertNotContains('منطقة معطلة', $indexAreas);
    }
}
