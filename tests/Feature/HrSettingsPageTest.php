<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\ModuleSetting;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Finance\FinanceAuditTestCase;

class HrSettingsPageTest extends FinanceAuditTestCase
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

    public function test_holder_sees_tabs_data_and_others_are_refused(): void
    {
        $this->actingAs($this->userWith([]))->get('/hr/settings')->assertForbidden();

        Department::create(['name' => 'الإدارة', 'code' => 'ADM']);
        $this->actingAs($this->userWith(['hr.settings.manage']))->get('/hr/settings?category=organization')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('HR/Settings')
                ->where('category', 'organization')
                ->where('data.departments.0.code', 'ADM')
                ->where('access.departments.delete', false)
                ->has('fields'));

        foreach (['leaves', 'attendance', 'salaries', 'insurance'] as $category) {
            $this->get("/hr/settings?category=$category")->assertOk()
                ->assertInertia(fn (Assert $p) => $p->where('category', $category));
        }
    }

    public function test_saving_one_tab_keeps_the_others_and_stays_on_the_page(): void
    {
        ModuleSetting::set('hr.weekend_days', ['sun']);
        ModuleSetting::set('hr.deduct_absence', true);
        $page = url('/hr/settings?category=salaries');

        $this->actingAs($this->userWith(['hr.settings.manage']))->from($page)
            ->put('/system/settings/modules/hr', ['_partial' => true, 'salary_day_divisor' => 26, 'basic_hour_rate' => null])
            ->assertSessionHasNoErrors()->assertRedirect($page);

        $this->assertSame(26, ModuleSetting::get('hr.salary_day_divisor'));
        $this->assertSame(['sun'], ModuleSetting::get('hr.weekend_days'));
        $this->assertTrue((bool) ModuleSetting::get('hr.deduct_absence'));

        $this->from($page)->post('/hr/departments', ['name' => 'المالية', 'code' => 'FIN', 'is_active' => true])
            ->assertRedirect($page);
    }

    public function test_bare_url_shows_the_system_settings_hr_section(): void
    {
        $this->actingAs($this->userWith(['hr.settings.manage']))->get('/hr/settings')->assertOk()
            ->assertInertia(fn ($page) => $page->component('SystemSettings/Module')->where('module.slug', 'hr'));
    }
}
