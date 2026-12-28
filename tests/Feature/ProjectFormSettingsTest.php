<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Project;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\ProjectForm;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProjectFormSettingsTest extends TestCase
{
    private const URL = '/system/settings/project-form';

    private const PROJECT = ['name' => 'برج', 'status' => 'planning', 'start_date' => '2026-12-01', 'currency' => 'EGP', 'budget' => ['fees' => 10, 'honorarium' => 5]];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        $role = Role::create(['name' => 'r1', 'slug' => 'r1', 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', ['work.projects.view', 'work.projects.create', 'work.projects.edit', 'settings.system.view', 'settings.system.edit'])->pluck('id'));
        $user = User::factory()->create(['role' => 'manager', 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();
        $this->actingAs($user, 'web');
    }

    private function saveForm(array $changes = [], array $custom = []): void
    {
        $form = ProjectForm::normalize([]);
        $form['fields'] = array_map(fn ($f) => [...$f, ...($changes[$f['key']] ?? [])], $form['fields']);
        foreach ($custom as $key => $f) {
            $form['fields'][] = $f + ['key' => $key, 'label' => $key, 'type' => 'text', 'step' => 'project', 'required' => false, 'visible' => true, 'half' => false, 'options' => []];
        }
        // الواجهة ترسل lists فارغة لأن المشروع بلا قوائم CRM
        $this->put(self::URL, $form + ['lists' => []])->assertSessionHasNoErrors();
    }

    #[Test]
    public function default_form_keeps_current_requirements(): void
    {
        $this->get(self::URL)->assertOk()->assertInertia(fn ($p) => $p->where('back.module', 'projects')->has('form.steps', 2)->where('form.review', false));
        $this->post('/projects', [])->assertSessionHasErrors(['name', 'status', 'start_date', 'budget.honorarium'])
            ->assertSessionDoesntHaveErrors(['code', 'client_id', 'city', 'budget.fees', 'end_date']);
        $this->post('/projects', self::PROJECT)->assertSessionHasNoErrors();
        $this->assertSame(15, (int) Project::query()->sole()->budget['total']);
    }

    #[Test]
    public function required_hidden_and_label_changes_apply_to_create_and_edit(): void
    {
        $this->saveForm([
            'city' => ['required' => true, 'label' => 'المحافظة'], 'budget.fees' => ['required' => true], 'budget.honorarium' => ['visible' => false],
            'name' => ['visible' => false, 'required' => false], 'code' => ['visible' => false],
        ]);
        $this->post('/projects', ['budget' => []] + self::PROJECT)->assertSessionHasErrors(['city' => 'حقل المحافظة مطلوب', 'budget.fees' => 'حقل الرسوم مطلوب'])
            ->assertSessionDoesntHaveErrors(['budget.honorarium', 'code']);
        $this->post('/projects', ['name' => ''] + self::PROJECT)->assertSessionHasErrors('name');
        $this->post('/projects', self::PROJECT + ['city' => 'القاهرة'])->assertSessionHasNoErrors();
        $project = Project::query()->sole();
        $this->put("/projects/{$project->id}", self::PROJECT + ['code' => $project->code])->assertSessionHasErrors('city');
        $this->get("/projects/{$project->id}?edit=1")->assertInertia(fn ($p) => $p->where('project.labels.city', 'المحافظة')->has('project_form.definition.fields'));
    }

    #[Test]
    public function custom_fields_are_validated_saved_and_never_wiped(): void
    {
        $this->saveForm([], ['c_floors' => ['label' => 'الأدوار', 'type' => 'number', 'required' => true], 'c_lift' => ['label' => 'أسانسير', 'type' => 'switch']]);
        $this->post('/projects', self::PROJECT)->assertSessionHasErrors(['custom_fields.c_floors' => 'حقل الأدوار مطلوب']);
        $this->post('/projects', self::PROJECT + ['custom_fields' => ['c_floors' => 'x']])->assertSessionHasErrors('custom_fields.c_floors');
        // FormData يرسل نعم/لا كنص
        $this->post('/projects', self::PROJECT + ['custom_fields' => ['c_floors' => '7', 'c_lift' => '1', 'c_unknown' => 'x']])->assertSessionHasNoErrors();
        $project = Project::query()->sole();
        $this->assertSame(['c_floors' => '7', 'c_lift' => '1'], $project->custom_fields);

        $this->saveForm([], ['c_lift' => ['label' => 'أسانسير', 'type' => 'switch']]);
        $this->put("/projects/{$project->id}", self::PROJECT + ['code' => $project->code, 'custom_fields' => ['c_lift' => '0']])->assertSessionHasNoErrors();
        $this->assertSame(['c_floors' => '7', 'c_lift' => '0'], $project->fresh()->custom_fields);
        $this->get("/projects/{$project->id}")->assertInertia(fn ($p) => $p->where('project.custom_values', [['key' => 'c_lift', 'label' => 'أسانسير', 'value' => 'لا']]));
    }

    #[Test]
    public function work_type_options_are_editable_per_company(): void
    {
        $this->saveForm(['work_type' => ['options' => ['واجهات', 'حدائق']]]);
        $this->post('/projects', self::PROJECT + ['work_type' => 'تشطيب'])->assertSessionHasErrors('work_type');
        $this->post('/projects', self::PROJECT + ['work_type' => 'واجهات'])->assertSessionHasNoErrors();
        $form = ProjectForm::normalize([]);
        $form['fields'] = array_map(fn ($f) => $f['key'] === 'work_type' ? ['options' => []] + $f : $f, $form['fields']);
        $this->put(self::URL, $form)->assertSessionHasErrors();
    }
}
