<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WorkflowRolesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
    }

    private function slugs(string $role): array
    {
        return Role::where('slug', $role)->firstOrFail()->permissions()->pluck('slug')->all();
    }

    private function userWithRole(string $role): User
    {
        $u = new User;
        $u->role = $role;

        return $u;
    }

    #[Test]
    public function roles_exist_with_expected_permissions(): void
    {
        $tech = $this->slugs('technical_office');
        $this->assertContains('clients.view', $tech);
        foreach (['manage', 'view', 'add', 'export', 'import', 'complete'] as $a) {
            $this->assertContains("workflow.materials.{$a}", $tech);
        }
        $this->assertNotContains('finance.price_quotes.view', $tech);

        $this->assertNotEmpty($this->slugs('site_engineer'));

        $acc = $this->slugs('accountant');
        foreach (['finance.price_quotes.view', 'finance.price_quotes.create', 'work.contracts.view', 'work.contracts.create'] as $slug) {
            $this->assertContains($slug, $acc);
        }
    }

    #[Test]
    public function sales_and_new_roles_are_in_hr_roster(): void
    {
        foreach (['sales', 'site_engineer', 'technical_office', 'accountant'] as $role) {
            $this->assertContains($role, User::HR_EMPLOYEES_ROSTER_ROLES);
        }
        $this->assertSame(['moderator', 'sales', 'site_engineer', 'owner_secretary', 'designer_2d', 'designer_3d', 'technical_office', 'accountant'], User::WORKFLOW_ROLES);
    }

    #[Test]
    public function money_blind_roles(): void
    {
        foreach (['moderator', 'sales', 'site_engineer', 'technical_office'] as $role) {
            $this->assertTrue(($this->userWithRole($role))->isMoneyBlind(), $role);
        }
        foreach (['accountant', 'admin', 'superadmin'] as $role) {
            $this->assertFalse(($this->userWithRole($role))->isMoneyBlind(), $role);
        }
    }

    #[Test]
    public function client_visibility_limits(): void
    {
        foreach (['sales', 'site_engineer', 'technical_office'] as $role) {
            $this->assertTrue(($this->userWithRole($role))->shouldLimitClientsToWorkAssignments(), $role);
        }
        $this->assertFalse(($this->userWithRole('moderator'))->shouldLimitClientsToWorkAssignments());
    }

    #[Test]
    public function migration_grants_materials_permission_even_before_registry_sync(): void
    {
        \App\Models\Permission::withTrashed()->where('slug', 'like', 'workflow.%')->forceDelete();
        Role::withTrashed()->where('slug', 'technical_office')->forceDelete();

        (require database_path('migrations/2026_12_09_100000_add_workflow_roles.php'))->up();

        $this->assertContains('workflow.materials.manage', $this->slugs('technical_office'));
    }

    #[Test]
    public function granular_migration_grants_new_permissions_to_manage_holders_and_is_idempotent(): void
    {
        $role = Role::where('slug', 'technical_office')->firstOrFail();
        $ids = \App\Models\Permission::whereIn('slug', ['workflow.materials.view', 'workflow.materials.add', 'workflow.materials.export', 'workflow.materials.import', 'workflow.materials.complete'])->pluck('id');
        $role->permissions()->detach($ids);
        $this->assertNotContains('workflow.materials.view', $this->slugs('technical_office'));

        foreach ([1, 2] as $_) {
            (require database_path('migrations/2026_12_09_120000_grant_granular_technical_office_permissions.php'))->up();
        }

        $tech = $this->slugs('technical_office');
        $this->assertContains('workflow.materials.complete', $tech);
        $this->assertSame(count($tech), count(array_unique($tech)));
        $this->assertNotContains('workflow.materials.view', $this->slugs('sales'));
    }
}
