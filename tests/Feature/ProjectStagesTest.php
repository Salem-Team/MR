<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\Permission;
use App\Models\Project;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\ProjectStages;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProjectStagesTest extends TestCase
{
    private const URL = '/system/settings/project-stages';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function login(string $role = 'manager', array $slugs = ['work.projects.view', 'work.projects.edit', 'settings.system.view', 'settings.system.edit']): User
    {
        $r = Role::create(['name' => uniqid(), 'slug' => uniqid('r'), 'is_system' => false, 'is_active' => true]);
        $r->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
        $user = User::factory()->create(['role' => $role, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([$r->id]);
        $user->clearPermissionSlugsCache();
        $this->actingAs($user, 'web');

        return $user;
    }

    private function project(User $user, array $data = []): Project
    {
        return Project::create($data + ['tenant_id' => $user->tenant_id, 'code' => uniqid('P'), 'name' => 'شقة', 'status' => 'in_progress', 'start_date' => '2026-12-01', 'currency' => 'EGP', 'created_by' => $user->id]);
    }

    /** @return array<string, string> */
    private function states(Project $project): array
    {
        $done = $project->client_id ? ProjectStages::clientDone([$project->client_id])->get($project->client_id, []) : [];

        return array_column(ProjectStages::of($project->fresh(), $done), 'state', 'key');
    }

    #[Test]
    public function default_stages_follow_the_annex_and_recorded_sources(): void
    {
        $user = $this->login();
        $client = Client::create(['tenant_id' => $user->tenant_id, 'name' => 'عميل', 'created_by' => $user->id]);
        ClientAssignment::create(['tenant_id' => $user->tenant_id, 'client_id' => $client->id, 'user_id' => $user->id, 'stage' => 'visit', 'assigned_at' => now(), 'completed_at' => now()]);
        $project = $this->project($user, ['client_id' => $client->id]);

        $this->assertSame(['visit' => 'done', 'design2d' => 'none', 'design3d' => 'none', 'drawings' => 'none', 'execution' => 'current', 'delivery' => 'none'], $this->states($project));
        $this->patch("/projects/{$project->id}/stages", ['stage' => 'design2d', 'state' => 'current'])->assertSessionHasNoErrors();
        $this->patch("/projects/{$project->id}/stages", ['stage' => 'drawings', 'state' => 'done'])->assertSessionHasNoErrors();
        $this->assertSame(['current', 'done'], [$this->states($project)['design2d'], $this->states($project)['drawings']]);

        // المسجل في رحلة العميل وما يتبع حالة المشروع لا يتغيران من هنا
        foreach (['visit', 'execution', 'delivery', 'data', 'c_unknown'] as $stage) {
            $this->patch("/projects/{$project->id}/stages", ['stage' => $stage, 'state' => 'none'])->assertSessionHasErrors('stage');
        }
        $this->patch("/projects/{$project->id}/stages", ['stage' => 'drawings', 'state' => 'x'])->assertSessionHasErrors('state');
    }

    #[Test]
    public function settings_rename_reorder_hide_and_add_stages(): void
    {
        $user = $this->login();
        $project = $this->project($user);
        $stage = fn (string $key, string $title, bool $visible = true) => compact('key', 'title', 'visible');
        $this->put(self::URL, ['stages' => [$stage('c_permits', 'التراخيص'), $stage('visit', 'رفع المقاسات'), $stage('design3d', '3D', false)]])->assertSessionHasNoErrors();

        $this->get("/projects/{$project->id}")->assertOk()->assertInertia(fn ($p) => $p
            ->where('stages.0', ['key' => 'c_permits', 'title' => 'التراخيص', 'state' => 'none', 'editable' => true])
            ->where('stages.1.title', 'رفع المقاسات')
            // الأساسي الناقص من الحفظ يرجع في الآخر، والمخفي لا يظهر
            ->where('stages', fn ($s) => collect($s)->pluck('key')->all() === ['c_permits', 'visit', 'design2d', 'drawings', 'execution', 'delivery']));
        $this->patch("/projects/{$project->id}/stages", ['stage' => 'c_permits', 'state' => 'done'])->assertSessionHasNoErrors();
        $this->assertSame('done', $this->states($project)['c_permits']);

        $this->put(self::URL, ['stages' => [$stage('visit', '')]])->assertSessionHasErrors('stages.0.title');
        $this->put(self::URL, ['stages' => [$stage('visit', 'م', false)]])->assertSessionHasErrors('stages');
        $this->put(self::URL, ['stages' => [$stage('bad key', 'م')]])->assertSessionHasErrors('stages.0.key');
        $this->assertSame('البيانات', ProjectStages::get(99999)[0]['title'], 'إعداد شركة لا يؤثر على غيرها');
    }

    #[Test]
    public function permissions_and_project_scope_are_enforced(): void
    {
        $project = $this->project($this->login());
        $body = ['stage' => 'drawings', 'state' => 'done'];

        $this->login('manager', ['work.projects.view']);
        $this->patchJson("/projects/{$project->id}/stages", $body)->assertForbidden();
        $this->getJson(self::URL)->assertForbidden();
        $this->login('manager', ['settings.system.view']);
        $this->get(self::URL)->assertOk();
        $this->putJson(self::URL, ['stages' => []])->assertForbidden();
        // موظف ليس في فريق المشروع
        $this->login('employee', ['work.projects.view', 'work.projects.edit']);
        $this->patchJson("/projects/{$project->id}/stages", $body)->assertForbidden();
        $this->assertNull($project->fresh()->stage_states);
    }
}
