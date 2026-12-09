<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CrmOption;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CrmUnitOptionsTest extends TestCase
{
    private const BASE = '/system/settings/crm-options/unit_type';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    /** موظف بدور مخصص: صلاحيات إعدادات النظام دائمًا، وصلاحية الوحدات اختيارية. */
    private function staff(bool $withUnitPermission): self
    {
        $slugs = ['settings.system.view', 'settings.system.edit'] + ($withUnitPermission ? [2 => 'clients.manage_unit_options'] : []);
        $role = Role::create(['name' => 'Unit Test', 'slug' => 'unit-test-'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->assignPermissions(Permission::withoutGlobalScopes()->whereIn('slug', $slugs)->pluck('id')->map(fn ($i) => (int) $i)->all());
        $user = User::factory()->create(['email' => 'unit-'.uniqid().'@test.com', 'role' => 'employee', 'status' => 'active']);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $this->actingAs($user, 'web');
    }

    #[Test]
    public function unit_settings_need_their_own_permission(): void
    {
        $this->assertNotSame(200, $this->staff(false)->get(self::BASE)->getStatusCode()); // 403 أو تحويل لصفحة الرفض
        $this->post(self::BASE, ['name' => 'مكتب', 'sort_order' => 1, 'is_active' => true]);
        $this->assertDatabaseMissing('crm_options', ['type' => 'unit_type', 'name' => 'مكتب']);
    }

    #[Test]
    public function permitted_user_adds_and_rename_propagates_to_clients(): void
    {
        $this->staff(true)->post(self::BASE, ['name' => 'مكتب', 'sort_order' => 9, 'is_active' => true])->assertSessionHasNoErrors();
        $option = CrmOption::where('type', 'unit_type')->where('name', 'مكتب')->firstOrFail();

        $tenantId = auth()->user()->tenant_id;
        $client = Client::create(['tenant_id' => $tenantId, 'name' => 'ع', 'email' => uniqid().'@example.com', 'status' => 'active', 'unit_type' => 'مكتب']);

        $this->put(self::BASE.'/'.$option->id, ['name' => 'مكتب إداري', 'sort_order' => 1, 'is_active' => true])->assertRedirect();
        $this->assertSame('مكتب إداري', $client->fresh()->unit_type);

        $this->delete(self::BASE.'/'.$option->id)->assertSessionHasErrors('name');
    }
}
