<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Task completion toggle must use the same mutate scope as other task edits (incl. partner).
 */
class TaskToggleCompletionScopedAccessTest extends TestCase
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

    private function partnerUser(): User
    {
        $user = User::where('email', 'partner@demo.com')->first();
        $user->syncRoles([Role::where('slug', 'partner')->first()->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function isolatedTask(): Task
    {
        $project = Project::create([
            'name' => 'P-TOG-SCOPE',
            'code' => 'P-TOG-'.uniqid(),
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);

        return Task::create([
            'name' => 'T-TOG-SCOPE',
            'project_id' => $project->id,
            'priority' => 'medium',
            'status' => 'todo',
            'created_by' => $this->adminUser()->id,
        ]);
    }

    #[Test]
    public function partner_cannot_toggle_completion_on_task_outside_scope(): void
    {
        $task = $this->isolatedTask();
        $this->assertSame('todo', $task->fresh()->status);

        $this->actingAs($this->partnerUser(), 'web');
        $response = $this->from('/work/tasks/'.$task->id)->post(route('api.tasks.toggle-completion', [
            'task' => $task->id,
        ]));

        $response->assertForbidden();
        $this->assertSame('todo', $task->fresh()->status);
    }
}
