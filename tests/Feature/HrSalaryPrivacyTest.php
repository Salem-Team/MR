<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Salary;
use App\Models\User;
use App\Services\Finance\FinanceOverviewService;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Feature\Finance\FinanceAuditTestCase;

class HrSalaryPrivacyTest extends FinanceAuditTestCase
{
    private User $me;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->me = $this->userWith(['hr.salaries.view', 'hr.salaries.edit', 'hr.salaries.create', 'hr.employees.view', 'hr.employees.edit', 'reports.view', 'users.view']);
        $this->other = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant, 'salary' => 9000]);
        Salary::create([
            'user_id' => $this->other->id, 'year' => now()->year, 'month' => now()->month,
            'base_salary' => 9000, 'net_salary' => 9000, 'status' => 'pending',
        ]);
    }

    private function userWith(array $slugs): User
    {
        $role = Role::create(['name' => 'r', 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
        $user = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant, 'salary' => 5000]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    public function test_salary_history_is_self_only_without_view_all(): void
    {
        $this->actingAs($this->me)->getJson("/hr/salaries/user/{$this->other->id}/history")->assertForbidden();
        $this->actingAs($this->me)->getJson("/hr/salaries/user/{$this->me->id}/history")->assertOk();
        $this->actingAs($this->admin)->getJson("/hr/salaries/user/{$this->other->id}/history")->assertOk();
    }

    public function test_salary_edit_and_preview_of_others_are_forbidden(): void
    {
        $salary = Salary::where('user_id', $this->other->id)->first();
        $this->actingAs($this->me)->get("/hr/salaries/{$salary->id}/edit")->assertForbidden();
        $this->actingAs($this->me)->postJson('/hr/salaries/calculate-preview', [
            'user_id' => $this->other->id, 'year' => now()->year, 'month' => now()->month,
        ])->assertForbidden();
    }

    public function test_employee_pages_hide_other_salary(): void
    {
        $this->actingAs($this->me)->get("/hr/employees/{$this->other->id}")->assertOk()
            ->assertInertia(fn (Page $p) => $p
                ->missing('employee.salary')
                ->missing('employee.salaries')
                ->where('payrollPreview', null)
                ->where('attendanceLateSummary.total_late_deduction', null));
        $this->actingAs($this->me)->get("/hr/employees/{$this->other->id}/edit")->assertOk()
            ->assertInertia(fn (Page $p) => $p->missing('employee.salary'));
        $this->actingAs($this->me)->get('/hr/employees')->assertOk()
            ->assertInertia(fn (Page $p) => $p->missing('employees.data.0.salary'));
        $this->actingAs($this->me)->get("/user/{$this->other->id}")->assertOk()
            ->assertInertia(fn (Page $p) => $p->where('user.salary', null)->where('stats.salary', null));
    }

    public function test_employee_pages_keep_salary_for_self_and_view_all(): void
    {
        $this->actingAs($this->me)->get("/hr/employees/{$this->me->id}")->assertOk()
            ->assertInertia(fn (Page $p) => $p->where('employee.salary', '5000.00')->has('payrollPreview.net_salary'));
        $this->actingAs($this->admin)->get("/hr/employees/{$this->other->id}")->assertOk()
            ->assertInertia(fn (Page $p) => $p->where('employee.salary', '9000.00')->has('employee.salaries', 1));
        $this->actingAs($this->admin)->get("/hr/employees/{$this->other->id}/edit")->assertOk()
            ->assertInertia(fn (Page $p) => $p->where('employee.salary', '9000.00'));
    }

    public function test_employee_update_without_salary_access_keeps_salary(): void
    {
        $this->actingAs($this->me)->put("/hr/employees/{$this->other->id}", [
            'name' => 'Renamed', 'email' => $this->other->email, 'role' => 'employee', 'status' => 'active', 'phone' => '01000000000', 'date_of_birth' => '1990-01-01', 'experience_years' => 3, 'marital_status' => 'single', 'gender' => 'male', 'salary' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Renamed', $this->other->fresh()->name);
        $this->assertEquals(9000, $this->other->fresh()->salary);
    }

    public function test_salary_report_needs_view_all(): void
    {
        $this->actingAs($this->me)->getJson('/reports/hr/salary')->assertForbidden();
        $this->actingAs($this->admin)->get('/reports/hr/salary')->assertOk();
    }

    public function test_staff_role_does_not_get_salary_rights(): void
    {
        $slugs = Role::where('slug', 'staff')->first()->permissions()->pluck('slug');
        $this->assertContains('hr.salaries.view', $slugs);
        foreach (['view_all', 'create', 'edit', 'approve'] as $action) {
            $this->assertNotContains("hr.salaries.{$action}", $slugs);
        }
    }

    private function payload(array $extra = []): array
    {
        return array_merge(['name' => 'N', 'email' => uniqid().'@t.test', 'role' => 'employee', 'status' => 'active', 'phone' => '01000000000', 'date_of_birth' => '1990-01-01', 'experience_years' => 3, 'marital_status' => 'single', 'gender' => 'male'], $extra);
    }

    public function test_salary_writes_need_view_all_and_edit(): void
    {
        $viewer = $this->userWith(['hr.salaries.view', 'hr.salaries.view_all', 'hr.employees.view', 'hr.employees.edit']);

        foreach ([$this->me, $viewer] as $actor) {
            $this->actingAs($actor)->put("/hr/employees/{$actor->id}", $this->payload(['email' => $actor->email, 'salary' => 1, 'payroll_mode' => 'custom']))
                ->assertSessionHasNoErrors();
            $this->assertEquals(5000, $actor->fresh()->salary);
            $this->assertNotSame('custom', $actor->fresh()->payroll_mode);
        }

        $this->actingAs($this->admin)->put("/hr/employees/{$this->other->id}", $this->payload(['email' => $this->other->email, 'salary' => 9100]))
            ->assertSessionHasNoErrors();
        $this->assertEquals(9100, $this->other->fresh()->salary);
    }

    public function test_employee_store_ignores_salary_without_salary_rights(): void
    {
        $actor = $this->userWith(['hr.employees.view', 'hr.employees.create', 'hr.salaries.edit']);
        $data = $this->payload(['salary' => 7000, 'password' => 'Secret-12345', 'password_confirmation' => 'Secret-12345']);

        $this->actingAs($actor)->post('/hr/employees', $data)->assertSessionHasNoErrors();

        $this->assertEquals(0, (float) User::where('email', $data['email'])->firstOrFail()->salary);
    }

    public function test_salary_record_writes_are_forbidden_without_view_all(): void
    {
        $salary = Salary::where('user_id', $this->other->id)->first();
        $period = ['year' => now()->year, 'month' => now()->month];

        foreach ([$this->me, $this->other] as $target) {
            $this->actingAs($this->me)->postJson('/hr/salaries', ['user_id' => $target->id, 'base_salary' => 1] + $period)->assertForbidden();
            $this->actingAs($this->me)->postJson('/hr/salaries/calculate', ['user_id' => $target->id] + $period)->assertForbidden();
            $this->actingAs($this->me)->postJson('/hr/salaries/bulk-calculate', ['user_ids' => [$target->id]] + $period)->assertForbidden();
        }
        $this->actingAs($this->me)->putJson("/hr/salaries/{$salary->id}", ['base_salary' => 1])->assertForbidden();

        $this->assertSame(1, Salary::count());
        $this->assertEquals(9000, $salary->fresh()->base_salary);
    }

    public function test_finance_overview_salary_totals_need_view_all(): void
    {
        $overview = app(FinanceOverviewService::class);
        $hrefs = fn (User $u) => array_column([...$overview->actions($u), ...$overview->modules('month', $u)], 'href');

        $this->assertEmpty(preg_grep('#^/hr/salaries#', $hrefs($this->me)));
        $this->assertCount(2, preg_grep('#^/hr/salaries#', $hrefs($this->admin)));
    }

    public function test_migration_revokes_salary_rights_from_staff_only(): void
    {
        $ids = Permission::whereIn('slug', ['hr.salaries.view', 'hr.salaries.view_all', 'hr.salaries.create', 'hr.salaries.edit', 'hr.salaries.approve'])->pluck('id');
        $staff = Role::where('slug', 'staff')->first();
        $manager = Role::where('slug', 'manager')->first();
        $staff->permissions()->syncWithoutDetaching($ids);
        $manager->permissions()->syncWithoutDetaching($ids);
        $before = $staff->permissions()->count();

        (require database_path('migrations/2026_12_29_100000_revoke_staff_salary_permissions.php'))->up();

        $this->assertSame($before - 4, $staff->permissions()->count());
        $this->assertSame(['hr.salaries.view'], $staff->permissions()->whereIn('permissions.id', $ids)->pluck('slug')->all());
        $this->assertSame(5, $manager->permissions()->whereIn('permissions.id', $ids)->count());
    }
}
