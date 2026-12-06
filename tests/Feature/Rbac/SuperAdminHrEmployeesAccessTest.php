<?php

namespace Tests\Feature\Rbac;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * إنتاج محتمل: عمود users.role ليس superadmin لكن pivot user_role يحمل دور superadmin —
 * يجب أن يمرّ Gate ويُسمح بـ /hr/employees.
 */
class SuperAdminHrEmployeesAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_via_pivot_only_can_open_hr_employees_index(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);

        $role = Role::query()->where('slug', 'superadmin')->firstOrFail();

        $user = User::factory()->create([
            'email' => 'prod-style-super@example.com',
            'password' => bcrypt('secret'),
            'role' => 'staff',
            'status' => 'active',
        ]);
        $user->assignRole($role->id);

        $user->refresh();
        $this->assertTrue($user->isSuperAdmin(), 'isSuperAdmin() must be true when pivot has superadmin');

        $this->actingAs($user);
        $this->get(route('hr.employees.index'))->assertOk();
    }

    public function test_superadmin_at_admin_com_email_opens_hr_employees_even_with_mismatched_role_column(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);

        $user = User::factory()->create([
            'email' => 'superadmin@admin.com',
            'password' => bcrypt('secret'),
            'role' => 'employee',
            'status' => 'active',
        ]);

        $user->refresh();
        $this->assertTrue($user->isSuperAdmin());
        $this->assertTrue($user->isConfiguredSuperadminEmail());

        $this->actingAs($user);
        $this->get(route('hr.employees.index'))->assertOk();
    }
}
