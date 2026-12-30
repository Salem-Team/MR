<?php

namespace Tests\Feature\HR;

use App\Models\Attendance;
use App\Models\Finance\CostCenter;
use App\Models\OvertimeRequest;
use App\Models\Project;
use App\Models\Role;
use App\Models\Salary;
use App\Models\Timesheet;
use App\Models\User;
use App\Services\Finance\JournalEntryService;
use App\Services\HR\OvertimeService;
use App\Services\HR\PayrollCalculationService;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Finance\FinanceAuditTestCase;

class AttendancePayTypeTest extends FinanceAuditTestCase
{
    private function worker(string $type, float $rate): User
    {
        return User::createTrusted([
            'name' => 'عامل', 'email' => $type.uniqid().'@t.test', 'password' => 'x', 'role' => 'employee', 'status' => 'active',
            'tenant_id' => $this->tenant, 'pay_type' => $type, 'salary' => $rate, 'joining_date' => '2026-01-01',
        ]);
    }

    /** نوفمبر 2026: يوم 8 ساعات، يوم 6.5، نصف يوم 4، يوم بلا انصراف، إجازة وغياب. */
    private function attend(User $user): void
    {
        $rows = [[1, 'present', '09:00', '17:00', 480], [2, 'late', '10:30', '17:00', 390], [3, 'half_day', '09:00', '13:00', 240],
            [4, 'incomplete', '09:00', null, 0], [5, 'on_leave', null, null, 0], [8, 'absent', null, null, 0]];
        foreach ($rows as [$day, $status, $in, $out, $minutes]) {
            Attendance::create(['tenant_id' => $this->tenant, 'user_id' => $user->id, 'date' => "2026-11-0{$day}", 'status' => $status, 'check_in' => $in, 'check_out' => $out])
                ->forceFill(['total_hours' => $minutes, 'overtime_minutes' => $day === 1 ? 120 : 0, 'is_late' => $status === 'late', 'late_minutes' => $status === 'late' ? 90 : 0])->save();
        }
    }

    private function calc(User $user): array
    {
        return app(PayrollCalculationService::class)->calculateForUser($user->id, 2026, 11);
    }

    public function test_monthly_payroll_includes_on_leave_and_skips_terminated(): void
    {
        $this->travelTo('2026-12-05 12:00');
        [$leave, $gone] = [$this->worker('monthly', 9000), $this->worker('monthly', 9000)];
        $leave->update(['status' => 'on_leave']);
        $gone->update(['status' => 'terminated']);

        $this->artisan('hr:generate-monthly-salaries', ['--year' => 2026, '--month' => 11])->assertSuccessful();
        $this->assertEquals(9000, Salary::where('user_id', $leave->id)->where('month', 11)->sole()->base_salary);
        $this->assertFalse(Salary::where('user_id', $gone->id)->exists());
    }

    public function test_daily_and_hourly_salaries_come_from_attendance(): void
    {
        $this->travelTo('2026-12-05 12:00');
        \App\Models\ModuleSetting::set('hr.deduct_absence', true);
        [$daily, $hourly, $monthly] = [$this->worker('daily', 300), $this->worker('hourly', 50), $this->worker('monthly', 9000)];
        foreach ([$daily, $hourly, $monthly] as $user) {
            $user->update(['payroll_mode' => 'custom', 'payroll_custom_json' => ['late_deduction_type' => 'per_minute', 'late_deduction_value' => 1]]);
            $this->attend($user);
        }

        $day = $this->calc($daily);
        $this->assertEquals(1050, $day['base_salary']); // 3.5 يوم × 300
        $this->assertSame('3.5 يوم × 300 ج.م', $day['pay_basis']);
        $this->assertEquals([0, 90], [$day['deduction_absence'], $day['deduction_late']]);

        $hour = $this->calc($hourly);
        $this->assertEquals(925, $hour['base_salary']); // 18.5 ساعة × 50
        $this->assertSame('18.5 ساعة × 50 ج.م (لم يُحسب 1 يوم بلا انصراف)', $hour['pay_basis']);
        $this->assertEquals([0, 0], [$hour['deduction_absence'], $hour['deduction_late']]);

        $this->assertEquals(9000, $this->calc($monthly)['base_salary']);
        $this->assertNull($this->calc($monthly)['pay_basis']);

        // إعادة الحساب تلتقط الحضور الجديد ولا تثبت على الراتب المحفوظ
        $this->postJson('/hr/salaries/calculate', ['user_id' => $daily->id, 'year' => 2026, 'month' => 11])->assertOk();
        $salary = Salary::where('user_id', $daily->id)->sole();
        $this->get("/hr/salaries/{$salary->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('pay_basis', '3.5 يوم × 300 ج.م')->where('cost_split.basis', 'days'));
        Attendance::create(['tenant_id' => $this->tenant, 'user_id' => $daily->id, 'date' => '2026-11-09', 'status' => 'present', 'check_in' => '09:00']);
        $this->get("/hr/salaries/{$salary->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('pay_basis', null));
        $this->postJson('/hr/salaries/calculate', ['user_id' => $daily->id, 'year' => 2026, 'month' => 11])->assertOk();
        $this->assertEquals(1350, $salary->fresh()->base_salary);

        // الإضافي: بالساعة مدفوع أصلاً، وباليومية سعر الساعة = 300 / 8
        app(OvertimeService::class)->generate($this->tenant, 2026, 11);
        $this->assertFalse(OvertimeRequest::where('user_id', $hourly->id)->exists());
        $this->assertEquals(75, OvertimeRequest::where('user_id', $daily->id)->value('amount'));
    }

    public function test_pay_type_drives_the_project_split(): void
    {
        $hourly = $this->worker('hourly', 50);
        $hourly->update(['project_cost_basis' => 'days']); // اختيار قديم قبل التحويل للساعة
        $this->attend($hourly);
        $project = Project::create(['tenant_id' => $this->tenant, 'name' => 'أ', 'code' => 'PA', 'start_date' => '2026-01-01']);
        Timesheet::create(['tenant_id' => $this->tenant, 'user_id' => $hourly->id, 'project_id' => $project->id, 'date' => '2026-11-01', 'hours' => 8, 'status' => 'approved']);
        $salary = Salary::create(['tenant_id' => $this->tenant, 'user_id' => $hourly->id, 'year' => 2026, 'month' => 11, 'base_salary' => 925, 'status' => 'pending', 'processed_by' => $this->admin->id]);

        $this->assertEquals([CostCenter::idForProject($project->id) => 400, 0 => 525], app(JournalEntryService::class)->salaryCostSplit($salary, 925));
    }

    public function test_only_salary_editors_set_pay_type_and_rate_is_required(): void
    {
        $user = $this->worker('monthly', 8000);
        $payload = ['name' => $user->name, 'email' => $user->email, 'role' => 'employee', 'status' => 'active', 'phone' => '01000000000', 'date_of_birth' => '1990-01-01', 'experience_years' => 3, 'marital_status' => 'single', 'gender' => 'male'];
        $url = "/hr/employees/{$user->id}";

        $this->put($url, $payload + ['pay_type' => 'weekly'])->assertSessionHasErrors('pay_type');
        $this->put($url, $payload + ['pay_type' => 'daily', 'salary' => 0])->assertSessionHasErrors('salary');
        $this->put($url, $payload + ['pay_type' => 'daily'])->assertSessionHasErrors('salary');
        $this->assertSame('monthly', $user->fresh()->pay_type);
        $this->put($url, $payload + ['pay_type' => 'daily', 'salary' => 300])->assertSessionHasNoErrors();
        $this->assertSame(['daily', '300.00'], [$user->fresh()->pay_type, $user->fresh()->salary]);

        $hr = User::factory()->create(['tenant_id' => $this->tenant, 'status' => 'active', 'role' => 'employee', 'permissions' => ['hr.employees.view', 'hr.employees.edit']]);
        $hr->syncRoles([Role::where('slug', 'employee')->value('id')]);
        $this->assertFalse($hr->fresh()->canEditSalaries());
        $this->actingAs($hr->fresh())->put($url, ['name' => 'اسم جديد'] + $payload + ['pay_type' => 'hourly'])->assertSessionHasNoErrors();
        $this->assertSame(['اسم جديد', 'daily', '300.00'], [$user->fresh()->name, $user->fresh()->pay_type, $user->fresh()->salary]);
    }
}
