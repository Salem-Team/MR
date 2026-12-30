<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Permission;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** قائمة المشاريع وصفحة المشروع: فلاتر وترتيب وأرقام صحيحة، وحدود من يعدّل. */
class ProjectUsabilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function actAs(string $column): User
    {
        $role = Role::create(['name' => 'r'.uniqid(), 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::where('slug', 'like', 'work.%')->pluck('id'));
        $user = User::factory()->create(['role' => $column, 'status' => 'active']);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();
        $this->actingAs($user, 'web');

        return $user;
    }

    private function project(array $data = []): Project
    {
        return Project::create($data + ['name' => 'مشروع', 'code' => 'U-'.uniqid(), 'status' => 'in_progress', 'start_date' => '2026-01-01']);
    }

    private function props(string $url): array
    {
        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'X-Requested-With' => 'XMLHttpRequest'];

        return $this->inertiaPageFromTestResponse($this->get($url, $headers)->assertOk())['props'];
    }

    private function names(array $query): array
    {
        return array_column($this->props(route('work.projects.index', $query))['projects']['data'], 'name');
    }

    #[Test]
    public function late_filter_and_every_sort_column_work_with_filters(): void
    {
        $this->actAs('manager');
        $client = Client::create(['name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'active']);
        $this->project(['name' => 'متأخر', 'client_id' => $client->id, 'city' => 'الجيزة', 'start_date' => '2026-03-01', 'end_date' => now()->subDay()]);
        $this->project(['name' => 'ينتهي اليوم', 'start_date' => '2026-01-01', 'end_date' => now()]);
        $this->project(['name' => 'مغلق', 'status' => 'completed', 'start_date' => '2026-02-01', 'end_date' => now()->subDay()]);

        $this->assertSame(['متأخر'], $this->names(['status' => 'late']));
        $this->assertSame(['ينتهي اليوم', 'مغلق', 'متأخر'], $this->names(['sort_by' => 'dates', 'sort_direction' => 'asc']));
        $this->assertSame('مغلق', $this->names(['sort_by' => 'progress', 'sort_direction' => 'desc'])[0]);
        // جدول العملاء المضموم للترتيب فيه أعمدة بنفس الأسماء
        foreach (['client', 'branch'] as $sort) {
            $this->assertSame(['متأخر'], $this->names(['sort_by' => $sort, 'status' => 'late', 'search' => 'متأخر', 'city' => 'الجيزة']));
        }
    }

    #[Test]
    public function project_created_as_completed_stays_completed(): void
    {
        $this->actAs('manager');
        $this->post(route('work.projects.store'), ['name' => 'قديم', 'status' => 'completed', 'start_date' => '2026-01-01', 'budget' => ['honorarium' => 0]])->assertSessionHasNoErrors();

        $this->assertSame('completed', Project::where('name', 'قديم')->sole()->status);
    }

    #[Test]
    public function missing_fiscal_period_explains_the_invoice_and_saves_nothing(): void
    {
        $this->actAs('manager');
        // سنة لها فترات وينقصها شهر اليوم؛ السنة الخالية تُفتح فتراتها وحدها
        $month = now()->startOfYear()->addMonths(now()->month === 6 ? 6 : 5);
        \App\Models\Finance\FiscalPeriod::create(['period_name' => 'شهر آخر', 'start_date' => $month, 'end_date' => $month->copy()->endOfMonth(), 'fiscal_year' => $month->year, 'period_number' => $month->month, 'status' => 'Open']);
        $client = Client::create(['name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'active']);
        $this->post(route('work.projects.store'), ['name' => 'مفوتر', 'client_id' => $client->id, 'status' => 'planning', 'start_date' => '2026-01-01', 'budget' => ['honorarium' => 100]])
            ->assertSessionHasErrors('budget.total');

        $this->assertFalse(Project::where('name', 'مفوتر')->exists());
    }

    #[Test]
    public function project_page_lists_its_tasks_and_new_task_updates_progress(): void
    {
        $this->actAs('manager');
        $project = $this->project();
        $page = '/projects/'.$project->id.'?tab=work';
        foreach (['completed' => 'منتهية', 'todo' => 'مفتوحة', 'cancelled' => 'ملغاة'] as $status => $name) {
            $this->from($page)->post(route('work.tasks.store'), ['name' => $name, 'project_id' => $project->id, 'priority' => 'medium', 'status' => $status, 'stay' => 1])->assertRedirect($page);
        }

        $props = $this->props($page);
        $this->assertSame('مفتوحة', $props['tasks'][0]['name']);
        $this->assertCount(3, $props['tasks']);
        $this->assertSame(2, $props['taskStats']['total']);
        $this->assertSame(50, $project->fresh()->progress);

        $this->from($page)->delete(route('work.tasks.destroy', $props['tasks'][0]['id']))->assertRedirect($page);
        $this->assertNull(Task::find($props['tasks'][0]['id']));
    }

    #[Test]
    public function editing_from_the_list_returns_to_the_same_filters(): void
    {
        $this->actAs('manager');
        $project = $this->project();
        $data = ['name' => 'بعد', 'code' => $project->code, 'status' => 'on_hold', 'start_date' => '2026-01-01', 'budget' => ['honorarium' => 0]];

        $this->put('/projects/'.$project->id.'?status=late&page=2&stay=1', $data)->assertRedirect(route('work.projects.index', ['status' => 'late', 'page' => 2]));
        $this->put('/projects/'.$project->id, $data)->assertRedirect(route('work.projects.show', $project));
    }

    #[Test]
    public function restricted_employee_cannot_change_a_project_outside_their_team(): void
    {
        $user = $this->actAs('employee');
        $project = $this->project();
        $data = ['name' => 'مخترق', 'code' => $project->code, 'status' => 'on_hold', 'start_date' => '2026-01-01', 'budget' => ['honorarium' => 0]];

        $this->put(route('work.projects.update', $project), $data)->assertForbidden();
        $this->delete(route('work.projects.destroy', $project))->assertForbidden();
        \Laravel\Sanctum\Sanctum::actingAs($user);
        $this->getJson("/api/v1/projects/{$project->id}")->assertForbidden();
        $this->putJson("/api/v1/projects/{$project->id}", $data)->assertForbidden();
        $this->deleteJson("/api/v1/projects/{$project->id}")->assertForbidden();
        $this->assertSame('مشروع', $project->fresh()->name);

        $this->actingAs($user, 'web');
        $project->teamMembers()->attach($user->id);
        $this->put(route('work.projects.update', $project), $data)->assertRedirect();
        $this->assertSame('مخترق', $project->fresh()->name);
    }

    #[Test]
    public function quick_status_change_matches_a_normal_save(): void
    {
        $user = $this->actAs('manager');
        $client = Client::create(['name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'active']);
        $project = $this->project(['client_id' => $client->id, 'budget' => ['total' => 500]]);
        Task::create(['project_id' => $project->id, 'name' => 'م', 'priority' => 'medium', 'status' => 'todo', 'created_by' => $user->id]);

        $this->patch("/projects/{$project->id}/status", ['status' => 'completed'])->assertSessionHasNoErrors();
        $this->assertSame(['completed', 100, 500], [$project->refresh()->status, $project->progress, $project->budget['total']]);
        $this->assertDatabaseHas('client_activities', ['client_id' => $client->id, 'user_id' => $user->id, 'action' => 'project_updated']);
        $this->patch("/projects/{$project->id}/status", ['status' => 'on_hold'])->assertSessionHasNoErrors();
        $this->assertSame(['on_hold', 0], [$project->refresh()->status, $project->progress]);
        $this->patch("/projects/{$project->id}/status", ['status' => 'x'])->assertSessionHasErrors('status');

        $this->actAs('employee');
        $this->patchJson("/projects/{$project->id}/status", ['status' => 'completed'])->assertForbidden();
        $this->assertSame('on_hold', $project->refresh()->status);
    }

    #[Test]
    public function same_day_projects_are_accepted_on_web_and_api(): void
    {
        $this->actAs('manager');
        $data = ['name' => 'معاينة', 'status' => 'planning', 'start_date' => '2026-12-01', 'currency' => 'EGP', 'budget' => ['honorarium' => 0]];

        $this->post('/projects', $data + ['end_date' => '2026-12-01'])->assertSessionHasNoErrors();
        $project = Project::query()->sole();
        $this->put("/projects/{$project->id}", $data + ['code' => $project->code, 'end_date' => '2026-12-01'])->assertSessionHasNoErrors();
        $this->put("/projects/{$project->id}", $data + ['code' => $project->code, 'end_date' => '2026-11-30'])->assertSessionHasErrors('end_date');
        $this->postJson('/api/v1/projects', $data + ['end_date' => '2026-12-01'])->assertSuccessful();
        $this->postJson('/api/v1/projects', $data + ['end_date' => '2026-11-30'])->assertJsonValidationErrors('end_date');
        $this->post('/work/tasks', ['project_id' => $project->id, 'name' => 'يوم واحد', 'priority' => 'medium', 'status' => 'todo', 'start_date' => '2026-12-01', 'due_date' => '2026-12-01'])->assertSessionHasNoErrors();
    }

    #[Test]
    public function site_fields_are_optional_saved_and_offered_from_the_client(): void
    {
        $user = $this->actAs('manager');
        $user->roles()->first()->permissions()->syncWithoutDetaching(Permission::where('slug', 'clients.view')->pluck('id'));
        $user->clearPermissionSlugsCache();
        $client = Client::create(['name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'active', 'unit_type' => 'فيلا', 'unit_area' => '173+100', 'unit_location' => 'التجمع']);
        $this->assertSame(['unit_type' => 'فيلا', 'unit_area' => '173+100', 'city' => 'التجمع'], $this->props('/projects?create=1')['project_form']['client_sites'][$client->id]);

        $data = ['name' => 'فيلا', 'status' => 'planning', 'start_date' => '2026-12-01', 'currency' => 'EGP', 'budget' => ['honorarium' => 0]];
        $site = ['work_type' => 'تشطيب', 'unit_type' => 'فيلا', 'unit_area' => '173+100', 'site_address' => 'https://maps.app.goo.gl/x'];
        $this->post('/projects', $data)->assertSessionHasNoErrors();
        $this->post('/projects', $data + ['work_type' => 'غير موجود'])->assertSessionHasErrors('work_type');
        $this->post('/projects', $data + $site)->assertSessionHasNoErrors();
        $project = Project::query()->latest('id')->first();
        $this->assertSame($site, $project->only(array_keys($site)));

        // قيمة محفوظة لم تعد في القائمة لا تمنع الحفظ
        $project->update(['work_type' => 'قديم']);
        $this->put("/projects/{$project->id}", $data + ['code' => $project->code, 'work_type' => 'قديم'])->assertSessionHasNoErrors();
    }
}
