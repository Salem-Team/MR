<?php

namespace Tests\Feature;

use App\Models\AttendanceLog;
use App\Models\AuditLog;
use App\Models\Finance\JournalEntry;
use App\Models\Leave;
use App\Models\LeaveType;
use App\Models\Project;
use App\Models\Salary;
use App\Models\SalaryAdvanceRequest;
use App\Models\Timesheet;
use App\Models\User;
use App\Models\WorkSite;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Finance\FinanceAuditTestCase;

class HrWorkSiteAndSalaryLogTest extends FinanceAuditTestCase
{
    private function site(array $extra = []): WorkSite
    {
        return WorkSite::create($extra + ['name' => 'موقع التجمع', 'lat' => 30.0300, 'lng' => 31.4700, 'radius' => 100]);
    }

    private function punch(string $way, ?float $lat, float $accuracy = 0)
    {
        return $this->postJson("/hr/attendance/check-{$way}", ['location' => 'x', 'accuracy' => $accuracy] + ($lat === null ? [] : ['lat' => $lat, 'lng' => 31.4700]));
    }

    public function test_assigned_employee_checks_in_and_out_only_inside_the_site(): void
    {
        $this->admin->update(['work_site_id' => $this->site()->id]);

        // 0.01 درجة عرض ≈ 1112 متر؛ ودقة مزعومة كبيرة لا توسّع النطاق
        $this->punch('in', 30.0400, 100000)->assertUnprocessable()->assertJsonValidationErrors('error');
        $this->assertSame(0, AttendanceLog::count());
        $this->punch('in', 30.0305)->assertOk();
        // 111 متر: خارج النطاق إلا بسماح خطأ القراءة
        $this->punch('out', 30.0400)->assertUnprocessable();
        $this->punch('out', null)->assertUnprocessable();
        $this->assertNull(AttendanceLog::first()->check_out_at);
        $this->punch('out', 30.0310, 20)->assertOk();
    }

    public function test_site_attendance_becomes_project_hours_and_splits_the_salary(): void
    {
        $project = Project::create(['tenant_id' => $this->tenant, 'name' => 'فيلا التجمع', 'code' => 'V9', 'start_date' => now()]);
        $this->site(['project_id' => $project->id]);
        $this->site(['name' => 'المكتب', 'lat' => 30.2000]);
        $this->travelTo(now()->startOfMonth()->addDays(9)->setTime(8, 0));

        // 6 ساعات في المشروع: معتمدة تلقائياً
        $this->punch('in', 30.0301)->assertOk();
        $this->travel(6)->hours();
        $this->punch('out', 30.0302)->assertOk();
        $sheet = Timesheet::sole();
        $this->assertSame([$project->id, 'approved', 6.0], [(int) $sheet->project_id, $sheet->status, (float) $sheet->hours]);

        // ساعتان في المكتب: بلا مشروع
        $this->punch('in', 30.2000)->assertOk();
        $this->travel(2)->hours();
        $this->punch('out', 30.2000)->assertOk();
        $this->assertSame(1, Timesheet::count());

        $salary = Salary::create(['tenant_id' => $this->tenant, 'user_id' => $this->admin->id, 'year' => now()->year, 'month' => now()->month, 'base_salary' => 8000, 'status' => 'pending', 'processed_by' => $this->admin->id]);
        $split = app(\App\Services\Finance\JournalEntryService::class)->salaryCostSplit($salary, 8000);
        $std = (8 * collect(\Carbon\CarbonPeriod::create(now()->startOfMonth(), now()->endOfMonth()))->reject(fn ($d) => $d->isFriday() || $d->isSaturday())->count());
        $part = round(8000 * 6 / $std, 2);
        $this->assertEquals([\App\Models\Finance\CostCenter::idForProject($project->id) => $part, 0 => 8000 - $part], $split);

        // انصرف من خارج الموقع: تنتظر المدير ولا تدخل التكلفة
        $this->travel(12)->hours();
        $this->punch('in', 30.0301)->assertOk();
        $this->travel(3)->hours();
        $this->punch('out', 30.1000)->assertOk();
        $this->assertSame('pending', Timesheet::latest('id')->first()->status);

        // نسي الانصراف وكتبته الموارد البشرية
        $this->travelTo(now()->addDay()->setTime(9, 0));
        $this->punch('in', 30.0301)->assertOk();
        $attendance = \App\Models\Attendance::whereDate('date', now())->sole();
        $this->put("/hr/attendance/{$attendance->id}", ['notes' => 'x']);
        $this->assertSame(2, Timesheet::count());
        $this->travelTo(now()->setTime(18, 0));
        $this->putJson("/hr/attendance/{$attendance->id}", ['check_in' => '09:00', 'check_out' => '14:00'])->assertOk();
        $last = Timesheet::latest('id')->first();
        $this->assertSame([3, 'approved', 5.0], [Timesheet::count(), $last->status, (float) $last->hours]);
        $this->punch('out', 30.0301)->assertUnprocessable();
    }

    public function test_manager_picks_hours_or_days_as_the_project_cost_basis(): void
    {
        [$a, $b] = [Project::create(['tenant_id' => $this->tenant, 'name' => 'أ', 'code' => 'PA', 'start_date' => now()]), Project::create(['tenant_id' => $this->tenant, 'name' => 'ب', 'code' => 'PB', 'start_date' => now()])];
        $user = User::factory()->create(['tenant_id' => $this->tenant, 'status' => 'active', 'role' => 'employee']);
        $this->assertSame('hours', $user->fresh()->project_cost_basis);
        $day = fn (int $d) => now()->startOfMonth()->addDays($d)->toDateString();
        $sheet = fn (Project $p, int $d, float $h) => Timesheet::create(['tenant_id' => $this->tenant, 'user_id' => $user->id, 'project_id' => $p->id, 'date' => $day($d), 'hours' => $h, 'status' => 'approved']);
        // يوم 0: أ 3 ساعات + ساعة مكتب، يوم 1: أ 6 + ب 2، يوم 2: مكتب 8
        $sheet($a, 0, 3);
        $sheet($a, 1, 6);
        $sheet($b, 1, 2);
        foreach ([240, 480, 480] as $d => $minutes) {
            \App\Models\Attendance::create(['tenant_id' => $this->tenant, 'user_id' => $user->id, 'date' => $day($d), 'status' => 'present'])->forceFill(['total_hours' => $minutes])->save();
        }
        $salary = Salary::create(['tenant_id' => $this->tenant, 'user_id' => $user->id, 'year' => now()->year, 'month' => now()->month, 'base_salary' => 6000, 'status' => 'pending', 'processed_by' => $this->admin->id]);
        $split = fn () => app(\App\Services\Finance\JournalEntryService::class)->salaryCostSplit($salary, 6000);
        $center = fn (Project $p) => \App\Models\Finance\CostCenter::idForProject($p->id);

        $std = (8 * collect(\Carbon\CarbonPeriod::create(now()->startOfMonth(), now()->endOfMonth()))->reject(fn ($d) => $d->isFriday() || $d->isSaturday())->count());
        $rows = fn (float $first, float $second, int $units) => [$center($a) => $x = round(6000 * $first / $units, 2), $center($b) => $y = round(6000 * $second / $units, 2), 0 => round(6000 - $x - $y, 2)];
        $this->assertEquals($rows(9, 2, $std), $split()); // 9 و2 من ساعات الشهر القياسية

        $payload = ['name' => $user->name, 'email' => $user->email, 'role' => 'employee', 'status' => 'active', 'phone' => '01000000000', 'date_of_birth' => '1990-01-01', 'experience_years' => 3, 'marital_status' => 'single', 'gender' => 'male'];
        $this->put("/hr/employees/{$user->id}", $payload + ['project_cost_basis' => 'weeks'])->assertSessionHasErrors('project_cost_basis');
        $this->put("/hr/employees/{$user->id}", $payload + ['project_cost_basis' => 'days'])->assertSessionDoesntHaveErrors('project_cost_basis');
        $this->assertSame('days', $user->fresh()->project_cost_basis);
        $this->assertEquals($rows(1.75, 0.25, $std / 8), $split()); // 1.75 و0.25 من أيام الشهر القياسية
        $this->get("/hr/salaries/{$salary->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('cost_split.basis', 'days'));
    }

    public function test_employee_without_a_site_checks_in_anywhere(): void
    {
        $this->site();
        $this->punch('in', 25.0)->assertOk();
    }

    public function test_sites_are_managed_by_employee_editors_and_kept_while_in_use(): void
    {
        $this->post('/hr/work-sites', ['name' => 'المكتب', 'lat' => 30.1, 'lng' => 31.2, 'radius' => 150])->assertSessionHasNoErrors();
        $this->post('/hr/work-sites', ['name' => 'خطأ', 'lat' => 30.1, 'lng' => 31.2, 'radius' => 150, 'project_id' => 999999])->assertSessionHasErrors('project_id');
        $site = WorkSite::firstWhere('name', 'المكتب');
        $this->assertSame($this->tenant, (int) $site->tenant_id);
        $this->admin->update(['work_site_id' => $site->id]);
        $this->get('/hr/work-sites')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('sites.0.employees_count', 1));

        $this->delete("/hr/work-sites/{$site->id}")->assertSessionHas('error');
        $this->assertModelExists($site);
        $this->admin->update(['work_site_id' => null]);
        $this->delete("/hr/work-sites/{$site->id}")->assertSessionHas('success');
        $this->assertSoftDeleted($site);

        $this->actingAs(User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant]))
            ->getJson('/hr/work-sites')->assertForbidden();
    }

    public function test_salary_edit_is_logged_and_still_repays_the_advance(): void
    {
        $this->fundCash();
        $user = User::factory()->create(['tenant_id' => $this->tenant, 'status' => 'active']);
        $advance = SalaryAdvanceRequest::create(['tenant_id' => $this->tenant, 'user_id' => $user->id, 'amount' => 300,
            'remaining_balance' => 300, 'reason' => 'x', 'status' => 'disbursed', 'monthly_deduction' => 300]);
        $salary = Salary::create(['tenant_id' => $this->tenant, 'user_id' => $user->id, 'year' => now()->year, 'month' => now()->month, 'base_salary' => 5000,
            'deductions' => 300, 'status' => 'pending', 'processed_by' => $this->admin->id, 'payment_method' => 'cash',
            'breakdown' => [['key' => 'deduction_advance', 'label' => 'خصم سلف', 'value' => 300, 'type' => 'deduction']]]);

        // ما يرسله النموذج فعلاً: الاسم العربي في key
        $this->put(route('hr.salaries.update', $salary), ['base_salary' => 5000, 'bonuses' => 200, 'deductions' => 300, 'overtime' => 0, 'payment_method' => 'cash',
            'change_reason' => 'مكافأة إنجاز', 'breakdown' => [['key' => 'خصم سلف', 'value' => 300, 'type' => 'deduction']]])->assertSessionHasNoErrors();

        $log = AuditLog::where('model_type', Salary::class)->where('model_id', $salary->id)->where('action', 'updated')->sole();
        $this->assertEquals([4700, 4900, 'مكافأة إنجاز'], [$log->old_values['net_salary'], $log->new_values['net_salary'], $log->description]);
        $this->get(route('hr.salaries.show', $salary))->assertInertia(fn (AssertableInertia $p) => $p->where('changes.0.reason', 'مكافأة إنجاز'));

        $this->post(route('hr.salaries.approve', $salary))->assertSessionHasNoErrors();
        $this->post(route('hr.salaries.mark-as-paid', $salary))->assertSessionHasNoErrors();
        $this->assertEquals(0, $advance->fresh()->remaining_balance);
        $this->assertEquals(5200, JournalEntry::where('reference_type', 'salary')->where('reference_id', $salary->id)->sole()->total_debit);
    }

    public function test_first_leave_request_opens_the_yearly_balance(): void
    {
        $type = LeaveType::create(['name' => 'Annual', 'name_ar' => 'سنوية', 'code' => 'ANN'.uniqid(), 'max_days_per_year' => 5, 'is_active' => true, 'is_paid' => true]);
        $leave = fn (int $days) => new Leave(['user_id' => $this->admin->id, 'leave_type_id' => $type->id, 'start_date' => now(), 'end_date' => now(), 'total_days' => $days]);

        $this->assertTrue($leave(5)->hasSufficientBalance());
        $this->assertFalse($leave(6)->hasSufficientBalance());
    }
}
