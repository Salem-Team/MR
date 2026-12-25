<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Finance\Invoice;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * CRUD احترافي — موديول الملفات (Projects): index, create, store, show, edit, update, destroy.
 */
class ProjectModuleTest extends TestCase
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
    public function unauthenticated_user_cannot_access_projects_index(): void
    {
        $this->get(route('work.projects.index'))->assertRedirect(route('login'));
    }

    #[Test]
    public function user_with_permission_can_access_projects_index(): void
    {
        $this->actingAs($this->adminUser(), 'web');
        $response = $this->get(route('work.projects.index'), $this->inertiaHeaders());
        $this->assertContains($response->status(), [200, 302, 409]);
        if ($response->status() === 200) {
            $page = $this->inertiaPageFromTestResponse($response);
            $this->assertSame('Work/Projects/Index', $page['component']);
            $this->assertArrayHasKey('projects', $page['props']);
            $this->assertArrayHasKey('stats', $page['props']);
        }
    }

    #[Test]
    public function user_with_permission_can_access_create_form(): void
    {
        $this->actingAs($this->adminUser(), 'web');
        // الإضافة صارت حواراً فوق القائمة
        $this->get(route('work.projects.create'))->assertRedirect(route('work.projects.index', ['create' => 1]));
        $props = $this->inertiaPageFromTestResponse($this->get(route('work.projects.index', ['create' => 1]), $this->inertiaHeaders())->assertOk())['props'];
        $this->assertArrayHasKey('clients', $props['project_form']);
        $this->assertArrayHasKey('users', $props['project_form']);
    }

    #[Test]
    public function store_project_succeeds_with_valid_data(): void
    {
        $client = Client::create([
            'name' => 'عميل ملف',
            'email' => 'client-proj@test.com',
            'phone' => '+1',
            'address' => 'Addr',
            'status' => 'active',
        ]);

        $payload = [
            'name' => 'ملف تجريبي',
            'description' => 'وصف الملف',
            'client_id' => $client->id,
            'status' => 'planning',
            'start_date' => now()->format('Y-m-d'),
            'end_date' => now()->addMonths(3)->format('Y-m-d'),
        ];

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->post(route('work.projects.store'), $payload, $this->inertiaHeaders());

        $response->assertRedirect();
        $this->assertDatabaseHas('projects', ['name' => 'ملف تجريبي', 'client_id' => $client->id]);
    }

    #[Test]
    public function store_project_with_billable_budget_creates_linked_invoice(): void
    {
        // إصدار الفاتورة يتطلب فترة محاسبية مفتوحة
        \App\Models\Finance\FiscalPeriod::create([
            'period_name' => 'FY', 'start_date' => now()->startOfYear()->subMonth(), 'end_date' => now()->endOfYear()->addYear(),
            'fiscal_year' => now()->year, 'period_number' => 1, 'status' => 'Open',
        ]);
        $client = Client::create([
            'name' => 'عميل فاتورة ملف',
            'email' => 'client-inv-proj@test.com',
            'phone' => '+1',
            'address' => 'Addr',
            'status' => 'active',
        ]);

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->post(route('work.projects.store'), [
            'name' => 'ملف مفوتر',
            'client_id' => $client->id,
            'status' => 'planning',
            'start_date' => now()->format('Y-m-d'),
            'code' => 'PRJ-INV-001',
            'budget' => [
                'fees' => 500,
                'honorarium' => 200,
            ],
            'currency' => 'EGP',
        ], $this->inertiaHeaders());

        $response->assertRedirect();
        $project = Project::where('code', 'PRJ-INV-001')->first();
        $this->assertNotNull($project);
        $this->assertTrue(
            Invoice::query()->where('project_id', $project->id)->where('client_id', $client->id)->exists()
        );
    }

    #[Test]
    public function staff_without_optional_honorarium_permission_gets_validation_error_when_honorarium_omitted(): void
    {
        $staff = User::where('email', 'staff@demo.com')->first();
        $this->assertNotNull($staff, 'staff@demo.com must exist (non-production seed)');
        $staffRole = Role::where('slug', 'staff')->first();
        $this->assertNotNull($staffRole);
        $staff->syncRoles([$staffRole->id]);
        $staff->clearPermissionSlugsCache();

        $client = Client::create([
            'name' => 'عميل موظف',
            'email' => 'client-staff-proj@test.com',
            'phone' => '+1',
            'address' => 'Addr',
            'status' => 'active',
        ]);

        $this->actingAs($staff, 'web');
        $response = $this->post(route('work.projects.store'), [
            'name' => 'ملف موظف',
            'client_id' => $client->id,
            'status' => 'planning',
            'start_date' => now()->format('Y-m-d'),
            'code' => 'PRJ-STAFF-HON-001',
        ], $this->inertiaHeaders());

        $response->assertStatus(422);
    }

    #[Test]
    public function project_manager_is_merged_into_team_members_on_store(): void
    {
        $admin = $this->adminUser();
        $client = Client::create([
            'name' => 'عميل فريق',
            'email' => 'client-team-proj@test.com',
            'phone' => '+1',
            'address' => 'Addr',
            'status' => 'active',
        ]);

        $this->actingAs($admin, 'web');
        $response = $this->post(route('work.projects.store'), [
            'name' => 'ملف فريق',
            'client_id' => $client->id,
            'status' => 'planning',
            'start_date' => now()->format('Y-m-d'),
            'code' => 'PRJ-TEAM-001',
            'project_manager_id' => $admin->id,
            'budget' => ['fees' => 0, 'honorarium' => 0],
            'team_members' => [],
        ], $this->inertiaHeaders());

        $response->assertRedirect();
        $project = Project::where('code', 'PRJ-TEAM-001')->first();
        $this->assertNotNull($project);
        $this->assertTrue($project->teamMembers()->where('users.id', $admin->id)->exists());
    }

    #[Test]
    public function user_with_permission_can_view_project_show(): void
    {
        $project = Project::create([
            'name' => 'ملف للعرض',
            'code' => 'PRJ-TEST-001',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->get(route('work.projects.show', $project), $this->inertiaHeaders());

        $this->assertContains($response->status(), [200, 302, 409]);
        if ($response->status() === 200) {
            $page = $this->inertiaPageFromTestResponse($response);
            $this->assertSame('Work/Projects/Show', $page['component']);
            $this->assertSame($project->id, $page['props']['project']['id'] ?? null);
        }
    }

    #[Test]
    public function user_with_permission_can_access_edit_form(): void
    {
        $project = Project::create([
            'name' => 'ملف للتعديل',
            'code' => 'PRJ-TEST-002',
            'status' => 'planning',
            'start_date' => now(),
            'progress' => 0,
        ]);

        $this->actingAs($this->adminUser(), 'web');
        $this->get(route('work.projects.edit', $project))->assertRedirect(route('work.projects.show', ['project' => $project, 'edit' => 1]));
        $props = $this->inertiaPageFromTestResponse($this->get(route('work.projects.show', ['project' => $project, 'edit' => 1]), $this->inertiaHeaders())->assertOk())['props'];
        $this->assertSame($project->id, $props['project_form']['project']['id']);
        // تاريخ بلا ساعة، وإلا عُرض ناقصاً يوماً بتوقيت القاهرة
        $this->assertSame($project->start_date->toDateString(), $props['project']['start_date']);
    }

    #[Test]
    public function editing_a_total_only_budget_project_keeps_the_total(): void
    {
        $project = Project::create(['name' => 'مستورد', 'code' => 'PRJ-TOTAL', 'status' => 'planning', 'start_date' => now(), 'budget' => ['total' => 250000]]);
        $this->actingAs($this->adminUser(), 'web');

        $this->put(route('work.projects.update', $project), [
            'code' => 'PRJ-TOTAL', 'name' => 'مستورد معدل', 'status' => 'planning', 'start_date' => now()->toDateString(),
            'budget' => ['fees' => 0, 'honorarium' => 0, 'total' => 0],
        ])->assertSessionHasNoErrors();

        $this->assertSame('مستورد معدل', $project->refresh()->name);
        $this->assertEquals(250000, $project->budget['total']);
    }

    #[Test]
    public function update_project_succeeds_with_valid_data(): void
    {
        $project = Project::create([
            'name' => 'اسم قديم',
            'code' => 'PRJ-TEST-003',
            'status' => 'planning',
            'start_date' => now(),
            'progress' => 0,
        ]);

        $payload = [
            'name' => 'اسم محدث',
            'code' => 'PRJ-TEST-003',
            'status' => 'in_progress',
            'start_date' => $project->start_date->format('Y-m-d'),
            'end_date' => now()->addMonths(2)->format('Y-m-d'),
        ];

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->put(route('work.projects.update', $project), $payload, $this->inertiaHeaders());

        $response->assertRedirect();
        $this->assertDatabaseHas('projects', ['id' => $project->id, 'name' => 'اسم محدث', 'status' => 'in_progress']);
    }

    #[Test]
    public function destroy_project_soft_deletes(): void
    {
        $project = Project::create([
            'name' => 'ملف للحذف',
            'code' => 'PRJ-DEL-001',
            'status' => 'cancelled',
            'start_date' => now(),
            'progress' => 0,
        ]);

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->delete(route('work.projects.destroy', $project), [], $this->inertiaHeaders());

        $response->assertRedirect();
        $this->assertSoftDeleted('projects', ['id' => $project->id]);
    }

    #[Test]
    public function project_progress_from_loaded_tasks_matches_calculate_progress(): void
    {
        $admin = $this->adminUser();
        $tid = (int) ($admin->tenant_id ?? 1);
        $project = Project::create([
            'tenant_id' => $tid,
            'name' => 'ملف تقدم',
            'code' => 'PRJ-PROG-001',
            'status' => 'planning',
            'start_date' => now()->toDateString(),
            'progress' => 0,
            'project_manager_id' => $admin->id,
            'created_by' => $admin->id,
        ]);
        Task::create([
            'tenant_id' => $tid,
            'name' => 'مهمة 1',
            'project_id' => $project->id,
            'status' => 'in_progress',
            'progress' => 40,
            'priority' => 'medium',
            'created_by' => $admin->id,
        ]);
        Task::create([
            'tenant_id' => $tid,
            'name' => 'مهمة 2',
            'project_id' => $project->id,
            'status' => 'in_progress',
            'progress' => 60,
            'priority' => 'medium',
            'created_by' => $admin->id,
        ]);

        $p = $project->fresh();
        $fromQuery = $p->calculateProgressFromTasks();
        $loaded = $p->load(['tasks' => fn ($q) => $q->where('status', '!=', 'cancelled')
            ->select(['tasks.id', 'tasks.project_id', 'tasks.status', 'tasks.progress'])]);
        $fromEager = $loaded->progressFromLoadedTasks();

        $this->assertSame($fromQuery, $fromEager);
        $this->assertSame(50, $fromEager);
    }

    #[Test]
    public function finishing_all_tasks_does_not_complete_the_project(): void
    {
        $admin = $this->adminUser();
        $project = Project::create(['name' => 'ملف يدوي', 'code' => 'PRJ-MANUAL', 'status' => 'planning', 'start_date' => now()]);
        $task = Task::create(['name' => 'الوحيدة', 'project_id' => $project->id, 'status' => 'completed', 'progress' => 100, 'priority' => 'medium', 'created_by' => $admin->id]);

        $this->assertSame('planning', $project->fresh()->status);
        $this->assertSame(100, $project->fresh()->progress);

        // التسليم اليدوي يرجع "قيد التنفيذ" لو ظهرت مهمة مفتوحة
        $project->update(['status' => 'completed']);
        $task->fresh()->update(['status' => 'in_progress']);
        $this->assertSame('in_progress', $project->fresh()->status);
    }

    #[Test]
    public function tasks_index_stats_follow_the_project_filter(): void
    {
        $admin = $this->adminUser();
        $one = Project::create(['name' => 'أ', 'code' => 'PRJ-A', 'status' => 'planning', 'start_date' => now()]);
        $two = Project::create(['name' => 'ب', 'code' => 'PRJ-B', 'status' => 'planning', 'start_date' => now()]);
        Task::create(['name' => 'م', 'project_id' => $one->id, 'status' => 'todo', 'priority' => 'medium', 'created_by' => $admin->id]);

        $this->actingAs($admin, 'web');
        $stats = fn (array $q) => $this->inertiaPageFromTestResponse(
            $this->get(route('work.tasks.index', $q), $this->inertiaHeaders())->assertOk()
        )['props']['stats'];

        $this->assertSame(0, $stats(['project_id' => $two->id])['total']);
        // فلتر الحالة لا يصفّر بقية البطاقات
        $this->assertSame(1, $stats(['project_id' => $one->id, 'status' => 'completed'])['todo']);
    }
}
