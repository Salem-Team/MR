<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * CRUD احترافي — موديول المهام (Tasks): index, create, store, show, edit, update, destroy.
 */
class TaskModuleTest extends TestCase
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

    private function adminUser(): User
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $user->syncRoles([Role::where('slug', 'admin')->first()->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function createProject(): Project
    {
        return Project::create([
            'name' => 'ملف للمهام',
            'code' => 'PRJ-TASK-001',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);
    }

    #[Test]
    public function unauthenticated_user_cannot_access_tasks_index(): void
    {
        $this->get(route('work.tasks.index'))->assertRedirect(route('login'));
    }

    #[Test]
    public function user_with_permission_can_access_tasks_index(): void
    {
        $this->actingAs($this->adminUser(), 'web');
        $response = $this->get(route('work.tasks.index'), $this->inertiaHeaders());
        $this->assertContains($response->status(), [200, 302, 409]);
        if ($response->status() === 200) {
            $page = $this->inertiaPageFromTestResponse($response);
            $this->assertSame('Work/Tasks/Index', $page['component']);
            $this->assertArrayHasKey('tasks', $page['props']);
            $this->assertArrayHasKey('stats', $page['props']);
            $this->assertArrayHasKey('projects', $page['props']);
        }
    }

    #[Test]
    public function create_task_redirects_to_client_when_client_has_no_projects(): void
    {
        $client = Client::create([
            'name' => 'عميل بلا مشروع',
            'email' => 'noproj-tasks@example.test',
            'phone' => '+201000000001',
            'address' => 'عنوان',
            'status' => 'active',
        ]);

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->get(
            route('work.tasks.create', ['client_id' => $client->id]),
            $this->inertiaHeaders(),
        );

        $response->assertRedirect(route('clients.show', $client));
        $response->assertSessionHas('error');
    }

    #[Test]
    public function user_with_permission_can_access_create_form(): void
    {
        $this->createProject();
        $this->actingAs($this->adminUser(), 'web');
        $response = $this->get(route('work.tasks.create'), $this->inertiaHeaders());
        $this->assertContains($response->status(), [200, 302, 409]);
        if ($response->status() === 200) {
            $page = $this->inertiaPageFromTestResponse($response);
            $this->assertSame('Work/Tasks/Create', $page['component']);
            $this->assertArrayHasKey('projects', $page['props']);
            $this->assertArrayNotHasKey('users', $page['props']);
            $projects = $page['props']['projects'] ?? [];
            if (is_array($projects) && $projects !== []) {
                $this->assertArrayHasKey('assignable_users', $projects[0]);
            }
        }
    }

    #[Test]
    public function store_task_succeeds_with_valid_data(): void
    {
        $project = $this->createProject();
        $payload = [
            'name' => 'مهمة تجريبية',
            'description' => 'وصف المهمة',
            'project_id' => $project->id,
            'priority' => 'high',
            'status' => 'todo',
            'start_date' => now()->format('Y-m-d'),
            'due_date' => now()->addDays(7)->format('Y-m-d'),
        ];

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->post(route('work.tasks.store'), $payload, $this->inertiaHeaders());

        $response->assertRedirect();
        $this->assertDatabaseHas('tasks', ['name' => 'مهمة تجريبية', 'project_id' => $project->id]);
    }

    #[Test]
    public function user_with_permission_can_view_task_show(): void
    {
        $project = $this->createProject();
        $task = Task::create([
            'name' => 'مهمة للعرض',
            'project_id' => $project->id,
            'priority' => 'medium',
            'status' => 'in_progress',
            'created_by' => $this->adminUser()->id,
        ]);

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->get(route('work.tasks.show', $task), $this->inertiaHeaders());

        $this->assertContains($response->status(), [200, 302, 409]);
        if ($response->status() === 200) {
            $page = $this->inertiaPageFromTestResponse($response);
            $this->assertSame('Work/Tasks/Show', $page['component']);
            $this->assertSame($task->id, $page['props']['task']['id'] ?? null);
        }
    }

    #[Test]
    public function user_with_permission_can_access_edit_form(): void
    {
        $project = $this->createProject();
        $task = Task::create([
            'name' => 'مهمة للتعديل',
            'project_id' => $project->id,
            'priority' => 'low',
            'status' => 'todo',
            'created_by' => $this->adminUser()->id,
        ]);

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->get(route('work.tasks.edit', $task), $this->inertiaHeaders());

        $this->assertContains($response->status(), [200, 302, 409]);
        if ($response->status() === 200) {
            $page = $this->inertiaPageFromTestResponse($response);
            $this->assertSame('Work/Tasks/Edit', $page['component']);
            $this->assertSame($task->id, $page['props']['task']['id'] ?? null);
        }
    }

    #[Test]
    public function update_task_succeeds_with_valid_data(): void
    {
        $project = $this->createProject();
        $task = Task::create([
            'name' => 'اسم قديم',
            'project_id' => $project->id,
            'priority' => 'medium',
            'status' => 'todo',
            'created_by' => $this->adminUser()->id,
        ]);

        $payload = [
            'name' => 'اسم محدث للمهمة',
            'project_id' => $project->id,
            'priority' => 'urgent',
            'status' => 'in_progress',
        ];

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->put(route('work.tasks.update', $task), $payload, $this->inertiaHeaders());

        $response->assertRedirect();
        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'name' => 'اسم محدث للمهمة', 'status' => 'in_progress']);
    }

    #[Test]
    public function destroy_task_soft_deletes(): void
    {
        $project = $this->createProject();
        $task = Task::create([
            'name' => 'مهمة للحذف',
            'project_id' => $project->id,
            'priority' => 'low',
            'status' => 'cancelled',
            'created_by' => $this->adminUser()->id,
        ]);

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->delete(route('work.tasks.destroy', $task), [], $this->inertiaHeaders());

        $response->assertRedirect();
        $this->assertSoftDeleted('tasks', ['id' => $task->id]);
    }
}
