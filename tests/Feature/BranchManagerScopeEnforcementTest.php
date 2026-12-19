<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BranchManagerScopeEnforcementTest extends TestCase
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

    #[Test]
    public function branch_manager_sees_only_his_branch_in_branches_index_and_cannot_open_other_branch(): void
    {
        $branchA = Branch::query()->create(['name' => 'Branch A', 'code' => 'A', 'is_active' => true]);
        $branchB = Branch::query()->create(['name' => 'Branch B', 'code' => 'B', 'is_active' => true]);

        $branchManager = User::factory()->create([
            'name' => 'Branch Manager A',
            'email' => 'branch-manager-a@test.local',
            'role' => 'branch_manager',
            'status' => 'active',
            'branch_id' => $branchA->id,
        ]);
        $branchManager->syncRoles([Role::query()->where('slug', 'branch_manager')->value('id')]);
        $branchManager->clearPermissionSlugsCache();

        $this->actingAs($branchManager, 'web');

        $index = $this->get(route('branches.index'), $this->inertiaHeaders());
        $index->assertOk();
        $index->assertJsonPath('component', 'Branches/Index');
        $this->assertCount(1, $index->json('props.branches.data'));
        $this->assertSame($branchA->id, (int) $index->json('props.branches.data.0.id'));

        $this->get(route('branches.show', $branchA), $this->inertiaHeaders())->assertOk();
        $this->get(route('branches.show', $branchB), $this->inertiaHeaders())->assertForbidden();
        $this->get(route('branches.edit', $branchB), $this->inertiaHeaders())->assertForbidden();
    }

    #[Test]
    public function branch_manager_clients_and_employees_are_scoped_to_his_branch(): void
    {
        $branchA = Branch::query()->create(['name' => 'Branch A', 'code' => 'A', 'is_active' => true]);
        $branchB = Branch::query()->create(['name' => 'Branch B', 'code' => 'B', 'is_active' => true]);

        $branchManager = User::factory()->create([
            'name' => 'Branch Manager A',
            'email' => 'branch-manager-scope@test.local',
            'role' => 'branch_manager',
            'status' => 'active',
            'branch_id' => $branchA->id,
        ]);
        $branchManager->syncRoles([Role::query()->where('slug', 'branch_manager')->value('id')]);
        $branchManager->clearPermissionSlugsCache();

        $clientA = Client::query()->create([
            'name' => 'Client A',
            'email' => 'client-a@test.local',
            'status' => 'active',
            'branch_id' => $branchA->id,
        ]);
        Client::query()->create([
            'name' => 'Client B',
            'email' => 'client-b@test.local',
            'status' => 'active',
            'branch_id' => $branchB->id,
        ]);

        $employeeA = User::factory()->create([
            'name' => 'Employee A',
            'email' => 'employee-a@test.local',
            'role' => 'employee',
            'status' => 'active',
            'branch_id' => $branchA->id,
        ]);
        User::factory()->create([
            'name' => 'Employee B',
            'email' => 'employee-b@test.local',
            'role' => 'employee',
            'status' => 'active',
            'branch_id' => $branchB->id,
        ]);

        $this->actingAs($branchManager, 'web');

        // new clients are potential (lead) clients, listed only with the potential filter
        $clients = $this->get(route('clients.index', ['potential' => 'all']), $this->inertiaHeaders());
        $clients->assertOk();
        $clients->assertJsonPath('component', 'Clients/Index');
        $clientIds = collect($clients->json('props.clients.data'))->pluck('id')->map(fn ($v) => (int) $v)->all();
        $this->assertContains($clientA->id, $clientIds);
        $this->assertNotContains($branchB->id, collect($clients->json('props.clients.data'))->pluck('branch_id')->map(fn ($v) => (int) $v)->all());

        $employees = $this->get(route('hr.employees.index'), $this->inertiaHeaders());
        $employees->assertOk();
        $employees->assertJsonPath('component', 'HR/Employees/Index');
        $employeeIds = collect($employees->json('props.employees.data'))->pluck('id')->map(fn ($v) => (int) $v)->all();
        $this->assertContains($employeeA->id, $employeeIds);
        $this->assertNotContains($branchB->id, collect($employees->json('props.employees.data'))->pluck('branch_id')->map(fn ($v) => (int) $v)->all());
    }
}

