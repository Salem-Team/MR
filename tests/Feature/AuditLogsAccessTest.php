<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuditLogsAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    #[Test]
    public function seeded_employee_and_staff_roles_exclude_audit_logs_view(): void
    {
        $employeeRole = Role::where('slug', 'employee')->first();
        $this->assertNotNull($employeeRole);
        $this->assertFalse(
            $employeeRole->permissions()->where('slug', 'audit_logs.view')->exists(),
            'Employees must not inherit audit_logs.view via blanket .view grants'
        );

        $staffRole = Role::where('slug', 'staff')->first();
        $this->assertNotNull($staffRole);
        $this->assertFalse(
            $staffRole->permissions()->where('slug', 'audit_logs.view')->exists(),
            'Staff must not inherit audit_logs.view via blanket .view grants'
        );
    }

    #[Test]
    public function user_without_audit_logs_permission_gets_403(): void
    {
        $role = Role::create([
            'name' => 'No Audit',
            'slug' => 'no-audit-test-role',
            'is_system' => false,
            'is_active' => true,
        ]);
        $role->permissions()->sync(
            Permission::whereIn('slug', ['clients.view', 'dashboard.view'])->pluck('id')
        );

        $user = User::factory()->create(['role' => 'employee', 'status' => 'active']);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        $this->assertFalse($user->fresh()->hasPermission('audit_logs.view'));

        $this->actingAs($user, 'web');
        $this->get('/audit-logs', [
            'Accept' => 'application/json',
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
        ])->assertStatus(403);
    }

    #[Test]
    public function user_with_audit_logs_view_is_redirected_to_system_log(): void
    {
        $adminRole = Role::where('slug', 'admin')->first();
        $this->assertNotNull($adminRole);
        $user = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $user->syncRoles([$adminRole->id]);
        $user->clearPermissionSlugsCache();

        $this->assertTrue($user->fresh()->hasPermission('audit_logs.view'));

        $this->actingAs($user, 'web');
        $response = $this->get('/audit-logs', [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'text/html, application/xhtml+xml',
        ]);
        $response->assertRedirect(route('system-log.index'));
    }
}
