<?php

namespace Tests\Feature;

use App\Models\AwardType;
use App\Models\Department;
use App\Models\Designation;
use App\Models\LeaveType;
use App\Models\ModuleSetting;
use App\Models\PayrollSchema;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkSite;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Finance\FinanceAuditTestCase;

class HrSettingsPermissionTest extends FinanceAuditTestCase
{
    private function userWith(array $slugs): User
    {
        $role = Role::create(['name' => 'r', 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
        $user = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function hrPayload(array $extra = []): array
    {
        $values = collect(config('module_settings.hr.fields'))
            ->mapWithKeys(fn ($f) => [substr(strrchr($f['key'], '.'), 1) => ModuleSetting::get($f['key'])])->all();

        return $extra + $values;
    }

    public function test_holder_saves_each_hr_settings_area(): void
    {
        $this->actingAs($this->userWith(['hr.settings.manage']));
        $ok = fn ($response) => $response->assertSessionHasNoErrors()->assertRedirect();

        // HR module settings
        $this->get('/system/settings/modules/hr')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('canEdit', true));
        $prefix = ModuleSetting::get('projects.project_prefix');
        $ok($this->put('/system/settings/modules/hr', $this->hrPayload(['attendance_edit_days' => 3, 'project_prefix' => 'HACK-'])));
        $this->assertSame(3, ModuleSetting::get('hr.attendance_edit_days'));
        $this->assertSame($prefix, ModuleSetting::get('projects.project_prefix'));

        $this->get('/hr/leave-types')->assertOk();
        $ok($this->post('/hr/leave-types', ['name_ar' => 'دراسية', 'max_days_per_year' => 5, 'is_paid' => true, 'requires_attachment' => false, 'is_active' => true]));
        $type = LeaveType::where('name_ar', 'دراسية')->sole();
        $ok($this->put("/hr/leave-types/{$type->id}", ['name_ar' => 'دراسية', 'max_days_per_year' => 6, 'is_paid' => true, 'requires_attachment' => false, 'is_active' => true]));

        $this->get('/hr/departments')->assertOk();
        $ok($this->post('/hr/departments', ['name' => 'D1', 'code' => 'D1', 'description' => null, 'color' => '#000000', 'icon' => 'tabler-building', 'is_active' => true]));
        $department = Department::where('name', 'D1')->sole();
        $ok($this->put("/hr/departments/{$department->id}", ['name' => 'D2', 'code' => 'D1', 'description' => null, 'color' => '#000000', 'icon' => 'tabler-building', 'is_active' => true]));
        $this->deleteJson("/hr/departments/{$department->id}")->assertForbidden();

        $title = ['name' => 'T1', 'name_ar' => null, 'description' => null, 'level' => 'junior', 'parent_id' => null, 'responsibilities' => null, 'requirements' => null, 'min_salary' => null, 'max_salary' => null, 'is_active' => true];
        $this->get('/hr/designations')->assertOk();
        $ok($this->post('/hr/designations', $title));
        $designation = Designation::where('name', 'T1')->sole();
        $ok($this->put("/hr/designations/{$designation->id}", ['name' => 'T2'] + $title));
        $this->deleteJson("/hr/designations/{$designation->id}")->assertForbidden();

        $shiftData = ['name' => 'S1', 'name_ar' => null, 'shift_type' => 'regular', 'start_time' => '09:00', 'end_time' => '17:00', 'duration_minutes' => 480, 'break_start_time' => null, 'break_end_time' => null, 'break_duration_minutes' => 0, 'working_days' => ['sunday'], 'color' => '#000000', 'description' => null, 'is_active' => true];
        $this->get('/hr/shifts')->assertOk();
        $ok($this->post('/hr/shifts', $shiftData));
        $shift = Shift::where('name', 'S1')->sole();
        $ok($this->put("/hr/shifts/{$shift->id}", ['name' => 'S2'] + $shiftData));
        $this->deleteJson("/hr/shifts/{$shift->id}")->assertForbidden();
        $this->postJson("/hr/shifts/{$shift->id}/assign-employee", [])->assertForbidden();
        $this->postJson("/hr/shifts/{$shift->id}/remove-employee", [])->assertForbidden();
        $this->getJson("/hr/shifts/{$shift->id}/assignments")->assertForbidden();
        $this->getJson("/hr/shifts/{$shift->id}/available-employees")->assertForbidden();
        $member = $this->userWith([]);
        $shift->employees()->attach($member->id, ['effective_from' => now()->toDateString(), 'is_active' => true]);
        $this->get("/hr/shifts/{$shift->id}")->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('shift.employees', []));

        $site = ['name' => 'W1', 'lat' => 30, 'lng' => 31, 'radius' => 100, 'project_id' => null];
        $this->get('/hr/work-sites')->assertOk();
        $ok($this->post('/hr/work-sites', $site));
        $workSite = WorkSite::where('name', 'W1')->sole();
        $ok($this->put("/hr/work-sites/{$workSite->id}", ['name' => 'W2'] + $site));
        $ok($this->delete("/hr/work-sites/{$workSite->id}"));
        $this->assertNull(WorkSite::find($workSite->id));

        $award = ['name' => 'A1', 'name_ar' => null, 'description' => null, 'type' => 'gift', 'default_amount' => 0, 'is_active' => true];
        $this->get('/hr/award-types')->assertOk();
        $ok($this->post('/hr/award-types', $award));
        $awardType = AwardType::where('name', 'A1')->sole();
        $ok($this->put("/hr/award-types/{$awardType->id}", ['name' => 'A2'] + $award));
        $ok($this->delete("/hr/award-types/{$awardType->id}"));
        $this->assertNull(AwardType::find($awardType->id));

        $schema = ['name' => 'P1', 'name_ar' => 'ق', 'late_deduction_type' => 'per_minute', 'late_deduction_value' => 1];
        $this->get('/hr/payroll-schema')->assertOk();
        $ok($this->post('/hr/payroll-schema', $schema));
        $ok($this->post('/hr/payroll-schema', ['name' => 'P2'] + $schema));
        $second = PayrollSchema::where('name', 'P2')->sole();
        $ok($this->put("/hr/payroll-schema/{$second->id}", ['name' => 'P3'] + $schema));
        $ok($this->post("/hr/payroll-schema/{$second->id}/set-default"));
        $ok($this->delete('/hr/payroll-schema/'.PayrollSchema::where('name', 'P1')->sole()->id));
    }

    public function test_holder_gets_nothing_beyond_hr_settings(): void
    {
        $holder = $this->userWith(['hr.settings.manage']);
        $this->actingAs($holder);

        foreach (['/system/settings', '/system/settings/general', '/system/settings/modules/crm', '/system/settings/modules/projects',
            '/hr/employees', '/hr/salaries', '/hr/appreciations'] as $url) {
            $this->getJson($url)->assertForbidden();
        }
        $this->putJson('/system/settings/modules/projects', ['project_prefix' => 'X-'])->assertForbidden();
        $this->putJson('/system/settings/modules/crm', [])->assertForbidden();
        $this->putJson('/system/settings', [])->assertForbidden();

        $this->assertSame(['hr.settings.manage'], $holder->getPermissionSlugs());
        foreach (['settings.system.view', 'hr.employees.edit', 'hr.salaries.view_all', 'hr.shifts.edit'] as $slug) {
            $this->assertFalse($holder->can($slug), $slug);
        }
    }

    public function test_user_without_the_permission_is_refused(): void
    {
        $this->actingAs($this->userWith([]));

        foreach (['/system/settings/modules/hr', '/hr/leave-types', '/hr/departments', '/hr/shifts', '/hr/work-sites', '/hr/award-types', '/hr/payroll-schema'] as $url) {
            $this->getJson($url)->assertForbidden();
        }
        foreach (['/hr/leave-types', '/hr/departments', '/hr/designations', '/hr/shifts', '/hr/work-sites', '/hr/award-types', '/hr/payroll-schema'] as $url) {
            $this->postJson($url, [])->assertForbidden();
        }
        $this->putJson('/system/settings/modules/hr', $this->hrPayload())->assertForbidden();
    }
}
