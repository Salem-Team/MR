<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Scoped users (employee/staff/partner) must not use task comment endpoints on tasks outside their work scope.
 */
class TaskCommentApiScopedAccessTest extends TestCase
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

    private function employeeUser(): User
    {
        $user = User::where('email', 'employee@demo.com')->first();
        $user->syncRoles([Role::where('slug', 'employee')->first()->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function isolatedTask(): Task
    {
        $project = Project::create([
            'name' => 'P-CMT-SCOPE',
            'code' => 'P-CMT-'.uniqid(),
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);

        return Task::create([
            'name' => 'T-CMT-SCOPE',
            'project_id' => $project->id,
            'priority' => 'medium',
            'status' => 'todo',
            'created_by' => $this->adminUser()->id,
        ]);
    }

    #[Test]
    public function employee_cannot_post_comment_on_task_outside_scope(): void
    {
        $task = $this->isolatedTask();

        $this->actingAs($this->employeeUser(), 'web');
        $response = $this->from('/work/tasks/'.$task->id)->post(route('api.tasks.comments.store', ['task' => $task->id]), [
            'content' => 'Hello from outsider',
        ]);

        $response->assertForbidden();
    }

    #[Test]
    public function employee_cannot_update_comment_on_task_outside_scope(): void
    {
        $task = $this->isolatedTask();
        $comment = TaskComment::create([
            'task_id' => $task->id,
            'user_id' => $this->adminUser()->id,
            'content' => 'Original',
            'type' => 'text',
        ]);

        $this->actingAs($this->employeeUser(), 'web');
        $response = $this->from('/work/tasks/'.$task->id)->put(route('api.tasks.comments.update', [
            'task' => $task->id,
            'comment' => $comment->id,
        ]), [
            'content' => 'Hacked',
        ]);

        $response->assertForbidden();
        $this->assertSame('Original', $comment->fresh()->content);
    }

    #[Test]
    public function employee_cannot_delete_comment_on_task_outside_scope(): void
    {
        $task = $this->isolatedTask();
        $comment = TaskComment::create([
            'task_id' => $task->id,
            'user_id' => $this->adminUser()->id,
            'content' => 'Keep me',
            'type' => 'text',
        ]);

        $this->actingAs($this->employeeUser(), 'web');
        $response = $this->from('/work/tasks/'.$task->id)->delete(route('api.tasks.comments.delete', [
            'task' => $task->id,
            'comment' => $comment->id,
        ]));

        $response->assertForbidden();
        $this->assertNotNull(TaskComment::find($comment->id));
    }
}
