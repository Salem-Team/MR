<?php

namespace Tests\Feature\Reports;

use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BranchManagerReportScopeTest extends TestCase
{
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

    private function makeBranchManagerWithReportsAccess(int $branchId): User
    {
        $manager = User::factory()->create([
            'name' => 'Scoped Branch Manager',
            'email' => 'scoped-branch-manager-'.uniqid('', true).'@test.local',
            'role' => 'branch_manager',
            'status' => 'active',
            'branch_id' => $branchId,
            'permissions' => ['reports.view'],
        ]);

        $manager->syncRoles([Role::query()->where('slug', 'branch_manager')->value('id')]);
        $manager->clearPermissionSlugsCache();

        return $manager;
    }

    #[Test]
    public function branch_manager_is_denied_global_reports_even_with_reports_view_permission(): void
    {
        $branch = Branch::query()->create(['name' => 'Branch A', 'code' => 'A', 'is_active' => true]);
        $manager = $this->makeBranchManagerWithReportsAccess((int) $branch->id);
        $this->actingAs($manager, 'web');

        $this->get(route('reports.hr.employee-summary'), $this->inertiaHeaders())->assertForbidden();
        $this->get(route('reports.finance.financial-summary'), $this->inertiaHeaders())->assertForbidden();
    }

    #[Test]
    public function branch_manager_custody_report_is_force_scoped_to_his_branch(): void
    {
        $branchA = Branch::query()->create(['name' => 'Branch A', 'code' => 'A', 'is_active' => true]);
        $branchB = Branch::query()->create(['name' => 'Branch B', 'code' => 'B', 'is_active' => true]);

        $employeeA = User::factory()->create([
            'name' => 'Employee A',
            'email' => 'scope-reports-employee-a-'.uniqid('', true).'@test.local',
            'role' => 'employee',
            'status' => 'active',
            'branch_id' => $branchA->id,
        ]);
        $employeeB = User::factory()->create([
            'name' => 'Employee B',
            'email' => 'scope-reports-employee-b-'.uniqid('', true).'@test.local',
            'role' => 'employee',
            'status' => 'active',
            'branch_id' => $branchB->id,
        ]);

        $manager = $this->makeBranchManagerWithReportsAccess((int) $branchA->id);
        $this->actingAs($manager, 'web');

        $response = $this->get(
            route('reports.custodies.report', ['branch_id' => $branchB->id]),
            $this->inertiaHeaders()
        );

        $response->assertOk();
        $response->assertJsonPath('component', 'Reports/Custodies/CustodyReport');
        $response->assertJsonPath('props.filters.branch_id', (int) $branchA->id);

        $branchIds = collect($response->json('props.branches'))->pluck('id')->map(fn ($v) => (int) $v)->all();
        $this->assertSame([$branchA->id], $branchIds);

        $employeeIds = collect($response->json('props.employees'))->pluck('id')->map(fn ($v) => (int) $v)->all();
        $this->assertContains((int) $employeeA->id, $employeeIds);
        $this->assertNotContains((int) $employeeB->id, $employeeIds);
    }
}

