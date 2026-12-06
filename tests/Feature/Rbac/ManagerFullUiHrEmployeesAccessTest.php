<?php

namespace Tests\Feature\Rbac;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * مدير (عمود role = manager) مع دور manager من السيدر: يفتح فهرس الموظفين بالصلاحيات،
 * دون hasFullUiAccess (المدير ليس واجهة كاملة — الصلاحيات تحكم العرض).
 */
class ManagerFullUiHrEmployeesAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_role_column_can_open_hr_employees_index(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);

        $user = User::factory()->create([
            'email' => 'office-manager-'.uniqid('', true).'@example.com',
            'password' => bcrypt('secret'),
            'role' => 'manager',
            'status' => 'active',
        ]);
        $managerRole = Role::where('slug', 'manager')->firstOrFail();
        $user->syncRoles([$managerRole->id]);
        $user->clearPermissionSlugsCache();
        $user->refresh();

        $this->assertFalse($user->hasFullUiAccess());
        $this->assertTrue($user->can('hr.employees.view'));

        $this->actingAs($user, 'web');
        $this->get(route('hr.employees.index'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ])->assertOk();
    }
}
