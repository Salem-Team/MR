<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * POST ثم DELETE لكل apiResource تحت ‎/api/v1‎ — يغطي أفعال الحذف خارج AllApiRoutesSmokeTest.
 */
final class ApiV1ResourceLifecycleSmokeTest extends TestCase
{
    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        $this->super = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $this->super->clearPermissionSlugsCache();
        Sanctum::actingAs($this->super);
    }

    #[Test]
    public function v1_branch_client_project_task_contract_employee_lifecycle_no_5xx(): void
    {
        $suffix = substr(uniqid('', true), -10);

        $branch = $this->postJson('/api/v1/branches', [
            'name' => 'LC Branch '.$suffix,
            'code' => 'LB-'.$suffix,
            'is_active' => true,
        ]);
        $this->assertLessThan(500, $branch->getStatusCode(), $branch->getContent());
        $branch->assertCreated();
        $this->deleteJson('/api/v1/branches/'.$branch->json('id'))->assertNoContent();

        $client = $this->postJson('/api/v1/clients', [
            'name' => 'LC Client '.$suffix,
            'email' => 'lc-'.$suffix.'@example.test',
            'phone' => '+201000000001', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'unit_finishing' => 'محارة', 'unit_area' => '150',
            'status' => 'active',
        ]);
        $this->assertLessThan(500, $client->getStatusCode(), $client->getContent());
        $client->assertCreated();
        $clientId = (int) $client->json('id');

        $project = $this->postJson('/api/v1/projects', [
            'name' => 'LC Project '.$suffix,
            'client_id' => $clientId,
            'status' => 'planning',
            'start_date' => now()->subDay()->toDateString(),
            'budget' => [
                'fees' => 0,
                'honorarium' => 0,
                'total' => 0,
            ],
        ]);
        $this->assertLessThan(500, $project->getStatusCode(), $project->getContent());
        $project->assertCreated();
        $projectId = (int) $project->json('id');

        $task = $this->postJson('/api/v1/tasks', [
            'name' => 'LC Task '.$suffix,
            'project_id' => $projectId,
            'priority' => 'medium',
            'status' => 'todo',
        ]);
        $this->assertLessThan(500, $task->getStatusCode(), $task->getContent());
        $task->assertCreated();
        $this->deleteJson('/api/v1/tasks/'.$task->json('id'))->assertNoContent();
        $this->deleteJson('/api/v1/projects/'.$projectId)->assertNoContent();

        $contract = $this->postJson('/api/v1/contracts', [
            'subject' => 'LC '.$suffix,
            'title' => 'Title '.$suffix,
            'client_id' => $clientId,
            'type' => 'service',
            'status' => 'draft',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addYear()->toDateString(),
        ]);
        $this->assertLessThan(500, $contract->getStatusCode(), $contract->getContent());
        $contract->assertCreated();
        $this->deleteJson('/api/v1/contracts/'.$contract->json('id'))->assertNoContent();

        $this->deleteJson('/api/v1/clients/'.$clientId)->assertNoContent();

        $emp = $this->postJson('/api/v1/employees', [
            'name' => 'LC Emp '.$suffix,
            'email' => 'emp-'.$suffix.'@example.test',
            'password' => 'Password1!xx',
        ]);
        $this->assertLessThan(500, $emp->getStatusCode(), $emp->getContent());
        $emp->assertCreated();
        $this->deleteJson('/api/v1/employees/'.$emp->json('id'))->assertNoContent();
    }
}
