<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskSubtask;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Regression: subtask toggle and related JSON routes must enforce permissions and task ownership.
 */
class TaskSubtaskMutationSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function adminUser(): User
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $user->syncRoles([Role::where('slug', 'admin')->first()->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    #[Test]
    public function guest_cannot_toggle_subtask(): void
    {
        $project = Project::create([
            'name' => 'P',
            'code' => 'P-SUB-1',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);
        $task = Task::create([
            'name' => 'T',
            'project_id' => $project->id,
            'priority' => 'medium',
            'status' => 'todo',
            'created_by' => $this->adminUser()->id,
        ]);
        $sub = TaskSubtask::create([
            'task_id' => $task->id,
            'title' => 'Sub',
            'created_by' => $this->adminUser()->id,
            'order_index' => 1,
            'is_completed' => false,
        ]);

        $response = $this->post(route('api.tasks.subtasks.toggle', [
            'task' => $task->id,
            'subtask' => $sub->id,
        ]));

        $response->assertRedirect(route('login'));
    }

    #[Test]
    public function admin_can_toggle_subtask_completion(): void
    {
        $project = Project::create([
            'name' => 'P2',
            'code' => 'P-SUB-2',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);
        $task = Task::create([
            'name' => 'T2',
            'project_id' => $project->id,
            'priority' => 'medium',
            'status' => 'todo',
            'created_by' => $this->adminUser()->id,
        ]);
        $sub = TaskSubtask::create([
            'task_id' => $task->id,
            'title' => 'Sub2',
            'created_by' => $this->adminUser()->id,
            'order_index' => 1,
            'is_completed' => false,
        ]);

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->from('/work/tasks/'.$task->id)->post(route('api.tasks.subtasks.toggle', [
            'task' => $task->id,
            'subtask' => $sub->id,
        ]));

        $response->assertRedirect();
        $this->assertTrue($sub->fresh()->is_completed);
    }

    #[Test]
    public function toggle_with_mismatched_task_id_returns_404(): void
    {
        $project = Project::create([
            'name' => 'P3',
            'code' => 'P-SUB-3',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);
        $taskA = Task::create([
            'name' => 'TA',
            'project_id' => $project->id,
            'priority' => 'medium',
            'status' => 'todo',
            'created_by' => $this->adminUser()->id,
        ]);
        $taskB = Task::create([
            'name' => 'TB',
            'project_id' => $project->id,
            'priority' => 'medium',
            'status' => 'todo',
            'created_by' => $this->adminUser()->id,
        ]);
        $subOnA = TaskSubtask::create([
            'task_id' => $taskA->id,
            'title' => 'Only A',
            'created_by' => $this->adminUser()->id,
            'order_index' => 1,
            'is_completed' => false,
        ]);

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->post(route('api.tasks.subtasks.toggle', [
            'task' => $taskB->id,
            'subtask' => $subOnA->id,
        ]));

        $response->assertNotFound();
        $this->assertFalse($subOnA->fresh()->is_completed);
    }
}
