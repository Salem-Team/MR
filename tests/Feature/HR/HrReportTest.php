<?php

namespace Tests\Feature\HR;

use App\Http\Controllers\HR\HrReportController;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Salary;
use App\Models\User;
use App\Services\PermissionRegistryService;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Finance\FinanceAuditTestCase;

class HrReportTest extends FinanceAuditTestCase
{
    private function holder(array $slugs): User
    {
        PermissionRegistryService::syncDefinitionsToPermissions();
        $role = Role::create(['name' => 'r'.uniqid(), 'slug' => 'r'.uniqid(), 'is_active' => true]);
        $role->permissions()->sync(Permission::withoutGlobalScopes()->whereIn('slug', $slugs)->pluck('id'));
        $user = User::createTrusted(['name' => 'مدير', 'email' => uniqid().'@t.test', 'password' => 'x', 'role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $user->roles()->attach($role->id);
        PermissionRegistryService::forgetPermissionCaches();

        return $user->fresh();
    }

    private function fixture(): User
    {
        $department = Department::create(['tenant_id' => $this->tenant, 'name' => 'التنفيذ', 'code' => 'EX'.uniqid()]);
        $worker = User::createTrusted(['name' => 'عامل', 'email' => uniqid().'@t.test', 'password' => 'x', 'role' => 'employee', 'status' => 'active',
            'tenant_id' => $this->tenant, 'department_id' => $department->id, 'joining_date' => '2026-11-01']);
        foreach ([[1, 'present', 480, 0], [2, 'late', 390, 90], [3, 'absent', 0, 0]] as [$day, $status, $minutes, $late]) {
            Attendance::create(['tenant_id' => $this->tenant, 'user_id' => $worker->id, 'date' => "2026-11-0{$day}", 'status' => $status])
                ->forceFill(['total_hours' => $minutes, 'is_late' => $late > 0, 'late_minutes' => $late])->save();
        }
        Salary::create(['tenant_id' => $this->tenant, 'user_id' => $worker->id, 'year' => 2026, 'month' => 11,
            'base_salary' => 9000, 'bonuses' => 0, 'deductions' => 500, 'overtime' => 0, 'net_salary' => 8500, 'status' => 'pending']);

        return $worker;
    }

    public function test_reports_need_permission_and_money_needs_salary_permission(): void
    {
        $worker = $this->fixture();

        $this->actingAs($this->holder([]))->getJson('/hr/reports')->assertForbidden();
        $this->actingAs($this->holder([]))->getJson('/hr/reports/export?report=attendance')->assertForbidden();

        $this->actingAs($this->holder(['hr.reports.view']));
        $this->get('/hr/reports')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('HR/Reports/Index')
            ->missing('reports.salaries')->where('dash.net', null));
        foreach (HrReportController::MONEY_REPORTS as $report) {
            $this->getJson("/hr/reports?report={$report}")->assertForbidden();
            $this->getJson("/hr/reports/export?report={$report}")->assertForbidden();
        }

        $this->get('/hr/reports?report=attendance&from=2026-11-01&to=2026-11-30&employee_id='.$worker->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->has('rows.data', 1)
                ->where('rows.data.0.present', 2)->where('rows.data.0.late', 1)->where('rows.data.0.late_minutes', 90)
                ->where('rows.data.0.absent', 1)->where('rows.data.0.hours', 14.5));
        $this->get('/hr/reports?report=attendance&from=2026-12-01')->assertInertia(fn (AssertableInertia $p) => $p->has('rows.data', 0));
        $this->assertStringContainsString('عامل', $this->get('/hr/reports/export?report=employees')->assertOk()->getContent());
    }

    public function test_every_report_loads_and_money_numbers_are_right(): void
    {
        $worker = $this->fixture();
        $this->actingAs($this->holder(['hr.reports.view', 'hr.salaries.view_all']));

        foreach (array_keys(HrReportController::REPORTS) as $report) {
            $this->get("/hr/reports?report={$report}&from=2026-01-01&to=2026-12-31")->assertOk();
            $this->get("/hr/reports/export?report={$report}")->assertOk();
        }

        $this->get('/hr/reports?report=salaries&employee_id='.$worker->id)
            ->assertInertia(fn (AssertableInertia $p) => $p->has('rows.data', 1)->where('rows.data.0.net', 8500)->where('rows.data.0.deductions', 500));
        $this->get('/hr/reports?report=salary_cost&employee_id='.$worker->id)
            ->assertInertia(fn (AssertableInertia $p) => $p->where('rows.data.0.amount', 8500)->where('rows.data.0.employees', 1));
        $this->get('/hr/reports?from=2026-11-01&to=2026-11-30')
            ->assertInertia(fn (AssertableInertia $p) => $p->where('dash.net', 8500)->where('dash.late', 1));
    }
}
