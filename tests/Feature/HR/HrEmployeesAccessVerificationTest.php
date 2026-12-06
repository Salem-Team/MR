<?php

namespace Tests\Feature\HR;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * تحقق موحّد لمشكلة «السوبر أدمن / المدير لا يرى صفحة الموظفين على الإنتاج»:
 * Gate + hasFullUiAccess + Inertia لنفس المسار الذي يستخدمه المتصفح.
 */
class HrEmployeesAccessVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function inertiaHeaders(): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ];
    }

    #[Test]
    public function seeded_superadmin_opens_employees_index_inertia(): void
    {
        $user = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $this->assertTrue($user->isSuperAdmin());
        $this->assertTrue($user->hasFullUiAccess());
        $this->assertTrue($user->can('hr.employees.view'));

        $this->actingAs($user, 'web');
        $response = $this->get(route('hr.employees.index'), $this->inertiaHeaders());
        $response->assertOk();
        $this->assertInertiaLike($response, 'HR/Employees/Index', ['employees', 'departments']);
    }

    #[Test]
    public function seeded_admin_demo_opens_employees_index_inertia(): void
    {
        $user = User::where('email', 'admin@demo.com')->firstOrFail();
        $user->syncRoles([Role::where('slug', 'admin')->firstOrFail()->id]);
        $user->clearPermissionSlugsCache();
        $user->refresh();

        $this->assertTrue($user->hasFullUiAccess());
        $this->assertTrue($user->can('hr.employees.view'));

        $this->actingAs($user, 'web');
        $response = $this->get(route('hr.employees.index'), $this->inertiaHeaders());
        $response->assertOk();
        $this->assertInertiaLike($response, 'HR/Employees/Index', ['employees', 'departments']);
    }

    #[Test]
    public function manager_role_column_opens_employees_index_inertia(): void
    {
        $user = User::factory()->create([
            'email' => 'verify-manager-'.uniqid('', true).'@example.com',
            'role' => 'manager',
            'status' => 'active',
        ]);
        $managerRole = Role::where('slug', 'manager')->firstOrFail();
        $user->syncRoles([$managerRole->id]);
        $user->clearPermissionSlugsCache();
        $user->refresh();

        // manager ليس full UI؛ الصلاحيات من دور manager (حزمة staff) تفتح صفحة الموظفين
        $this->assertFalse($user->hasFullUiAccess());
        $this->assertTrue($user->can('hr.employees.view'));

        $this->actingAs($user, 'web');
        $response = $this->get(route('hr.employees.index'), $this->inertiaHeaders());
        $response->assertOk();
        $this->assertInertiaLike($response, 'HR/Employees/Index', ['employees', 'departments']);
    }

    #[Test]
    public function client_cannot_open_employees_index(): void
    {
        $user = User::where('email', 'client@demo.com')->firstOrFail();
        $this->assertFalse($user->hasFullUiAccess());
        $this->assertFalse($user->can('hr.employees.view'));

        $this->actingAs($user, 'web');
        $this->get(route('hr.employees.index'), $this->inertiaHeaders())->assertForbidden();
    }
}
