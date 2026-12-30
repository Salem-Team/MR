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
 * تحقق سريع من أن إضافة وعرض وتعديل وحذف تعمل للمشاريع، العملاء، المهام، الموظفين.
 * يشغّل مساراً واحداً كاملاً (إنشاء ثم تحديث ثم حذف) لكل وحدة.
 */
class PriorityCrudWebTest extends TestCase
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

    #[Test]
    public function projects_full_crud_add_view_edit_delete(): void
    {
        $client = Client::create([
            'name' => 'عميل مشروع',
            'email' => 'proj-client-'.uniqid().'@test.com',
            'status' => 'active',
        ]);

        $this->actingAs($this->adminUser(), 'web');

        $create = $this->post(route('work.projects.store'), [
            'name' => 'مشروع اختبار',
            'code' => 'PRJ-'.substr(uniqid(), -6),
            'client_id' => $client->id,
            'status' => 'planning',
            'start_date' => now()->format('Y-m-d'),
        ], $this->inertiaHeaders());
        $create->assertRedirect();
        $this->assertDatabaseHas('projects', ['name' => 'مشروع اختبار']);

        $project = Project::where('name', 'مشروع اختبار')->first();
        $this->get(route('work.projects.show', $project), $this->inertiaHeaders())->assertSuccessful();
        $this->get(route('work.projects.edit', $project), $this->inertiaHeaders())
            ->assertRedirect(route('work.projects.show', ['project' => $project, 'edit' => 1]));

        $this->put(route('work.projects.update', $project), [
            'name' => 'مشروع محدث',
            'code' => $project->code,
            'client_id' => $client->id,
            'status' => 'in_progress',
            'start_date' => $project->start_date->format('Y-m-d'),
        ], $this->inertiaHeaders())->assertRedirect();
        $this->assertDatabaseHas('projects', ['id' => $project->id, 'name' => 'مشروع محدث']);

        $this->delete(route('work.projects.destroy', $project), [], $this->inertiaHeaders())->assertRedirect();
        $this->assertSoftDeleted('projects', ['id' => $project->id]);
    }

    #[Test]
    public function clients_full_crud_add_view_edit_delete(): void
    {
        $this->actingAs($this->adminUser(), 'web');

        $email = 'crud-client-'.uniqid().'@test.com';
        $create = $this->post(route('clients.store'), [
            'name' => 'عميل اختبار',
            'email' => $email,
            'phone' => '+201000000090',
            'unit_type' => 'شقة',
            'unit_location' => 'التجمع',
            'unit_finishing' => 'محارة',
            'unit_area' => '150',
            'status' => 'active',
        ], $this->inertiaHeaders());
        $create->assertRedirect();
        $this->assertDatabaseHas('clients', ['email' => $email]);

        $client = Client::where('email', $email)->first();
        $this->get(route('clients.show', $client), $this->inertiaHeaders())->assertSuccessful();
        $this->get(route('clients.show', ['client' => $client, 'edit' => 1]), $this->inertiaHeaders())->assertSuccessful();

        $this->put(route('clients.update', $client), [
            'name' => 'عميل محدث',
            'email' => $email,
            'phone' => '+201000000091',
            'unit_type' => 'شقة',
            'unit_location' => 'التجمع',
            'unit_finishing' => 'محارة',
            'unit_area' => '150',
            'status' => 'active',
        ], $this->inertiaHeaders())->assertRedirect();
        $this->assertDatabaseHas('clients', ['id' => $client->id, 'name' => 'عميل محدث']);

        $this->delete(route('clients.destroy', $client), [], $this->inertiaHeaders())->assertRedirect();
        $this->assertSoftDeleted('clients', ['id' => $client->id]);
    }

    #[Test]
    public function tasks_full_crud_add_view_edit_delete(): void
    {
        $client = Client::create([
            'name' => 'C',
            'email' => 'c-'.uniqid().'@t.com',
            'status' => 'active',
        ]);
        $project = Project::create([
            'name' => 'P',
            'code' => 'P-'.uniqid(),
            'client_id' => $client->id,
            'status' => 'planning',
            'start_date' => now()->toDateString(),
        ]);

        $this->actingAs($this->adminUser(), 'web');

        $create = $this->post(route('work.tasks.store'), [
            'name' => 'مهمة اختبار',
            'project_id' => $project->id,
            'priority' => 'medium',
            'status' => 'todo',
        ], $this->inertiaHeaders());
        $create->assertRedirect();
        $this->assertDatabaseHas('tasks', ['name' => 'مهمة اختبار']);

        $task = Task::where('name', 'مهمة اختبار')->first();
        $this->get(route('work.tasks.show', $task), $this->inertiaHeaders())->assertSuccessful();
        $this->get(route('work.tasks.edit', $task), $this->inertiaHeaders())->assertSuccessful();

        $this->put(route('work.tasks.update', $task), [
            'name' => 'مهمة محدثة',
            'project_id' => $project->id,
            'priority' => 'high',
            'status' => 'in_progress',
        ], $this->inertiaHeaders())->assertRedirect();
        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'name' => 'مهمة محدثة']);

        $this->delete(route('work.tasks.destroy', $task), [], $this->inertiaHeaders())->assertRedirect();
        $this->assertSoftDeleted('tasks', ['id' => $task->id]);
    }

    #[Test]
    public function employees_full_crud_add_view_edit_delete(): void
    {
        $this->actingAs($this->adminUser(), 'web');

        $email = 'crud-emp-'.uniqid().'@test.com';
        $create = $this->post(route('hr.employees.store'), [
            'name' => 'موظف اختبار',
            'email' => $email,
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'employee',
            'status' => 'active', 'phone' => '01000000000', 'date_of_birth' => '1990-01-01', 'experience_years' => 3, 'marital_status' => 'single', 'gender' => 'male',
        ], $this->inertiaHeaders());
        $create->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => $email, 'role' => 'employee']);

        $employee = User::where('email', $email)->first();
        $this->get(route('hr.employees.show', $employee), $this->inertiaHeaders())->assertSuccessful();
        $this->get(route('hr.employees.edit', $employee), $this->inertiaHeaders())->assertSuccessful();

        $this->put(route('hr.employees.update', $employee), [
            'name' => 'موظف محدث',
            'email' => $email,
            'role' => 'employee',
            'status' => 'active', 'phone' => '01000000000', 'date_of_birth' => '1990-01-01', 'experience_years' => 3, 'marital_status' => 'single', 'gender' => 'male',
        ], $this->inertiaHeaders())->assertRedirect();
        $this->assertDatabaseHas('users', ['id' => $employee->id, 'name' => 'موظف محدث']);

        $this->delete(route('hr.employees.destroy', $employee), [], $this->inertiaHeaders())->assertRedirect();
        $this->assertSoftDeleted('users', ['id' => $employee->id]);
    }
}
