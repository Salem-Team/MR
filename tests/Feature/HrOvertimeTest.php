<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\ModuleSetting;
use App\Models\OvertimeRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Salary;
use App\Models\User;
use App\Services\HR\PayrollCalculationService;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Finance\FinanceAuditTestCase;

class HrOvertimeTest extends FinanceAuditTestCase
{
    private User $manager;

    private User $employee;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-05 10:00:00');
        $this->manager = $this->userWith(['hr.overtime.view']);
        $this->employee = $this->userWith(['hr.overtime.view'], ['manager_id' => $this->manager->id]);
        $this->hr = $this->userWith(['hr.overtime.view', 'hr.overtime.approve', 'hr.salaries.view_all']);
        $this->attend('2026-10-05', 360);
        $this->attend('2026-10-06', 240);
    }

    private function userWith(array $slugs, array $attributes = []): User
    {
        $role = Role::create(['name' => 'r', 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
        $user = User::factory()->create($attributes + ['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant, 'salary' => 2400]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function attend(string $date, int $minutes): void
    {
        Attendance::create(['user_id' => $this->employee->id, 'date' => $date, 'status' => 'present', 'overtime_minutes' => $minutes]);
    }

    private function generate(): OvertimeRequest
    {
        $this->actingAs($this->hr)->post('/hr/overtime/generate', ['month' => 10, 'year' => 2026])->assertSessionHasNoErrors()->assertRedirect();

        return OvertimeRequest::where('user_id', $this->employee->id)->firstOrFail();
    }

    private function payroll(?float $manual = null): array
    {
        return app(PayrollCalculationService::class)->calculateForUser($this->employee->id, 2026, 10, overrideOvertime: $manual);
    }

    public function test_generation_is_idempotent_and_frozen_after_manager_approval(): void
    {
        $row = $this->generate();
        $this->assertSame(600, $row->minutes);
        $this->assertEquals(100, (float) $row->amount); // 2400 / 30 / 8 = 10 للساعة

        $this->attend('2026-10-07', 60);
        $this->assertEquals(110, (float) $this->generate()->amount);
        $this->assertSame(1, OvertimeRequest::count());

        $this->actingAs($this->manager)->post("/hr/overtime/{$row->id}/manager-approve")->assertSessionHasNoErrors();
        $this->attend('2026-10-08', 60);
        $this->assertSame(660, $this->generate()->minutes);
    }

    public function test_setting_rate_overrides_salary_and_unfinished_month_is_refused(): void
    {
        ModuleSetting::set('hr.basic_hour_rate', 25.0);
        $this->assertEquals(250, (float) $this->generate()->amount);

        $this->actingAs($this->hr)->post('/hr/overtime/generate', ['month' => 11, 'year' => 2026])->assertSessionHas('error');
        OvertimeRequest::query()->delete();
        $this->actingAs($this->manager)->post('/hr/overtime/generate', ['month' => 10, 'year' => 2026]);
        $this->assertSame(0, OvertimeRequest::count()); // middleware الصلاحية يعيد التوجيه
    }

    public function test_only_hr_approved_overtime_enters_payroll_once(): void
    {
        $this->assertEquals(70, $this->payroll(70)['overtime']); // بلا طلب يبقى الإدخال اليدوي
        $row = $this->generate();
        $this->assertEquals(0, $this->payroll(70)['overtime']);
        $this->actingAs($this->hr)->post("/hr/overtime/{$row->id}/approve")->assertSessionHas('error');
        $this->actingAs($this->manager)->post("/hr/overtime/{$row->id}/manager-approve");
        $this->assertEquals(0, $this->payroll()['overtime']);

        $salary = Salary::create(['user_id' => $this->employee->id, 'year' => 2026, 'month' => 10, 'base_salary' => 2400, 'overtime' => 70, 'status' => 'pending']);
        $this->actingAs($this->hr)->post("/hr/overtime/{$row->id}/approve")->assertSessionHasNoErrors();
        $this->assertEquals(100, (float) $salary->fresh()->overtime);
        $this->assertEquals(2500, (float) $salary->fresh()->net_salary);
        $this->assertEquals(100, $this->payroll(70)['overtime']);
    }

    public function test_manager_reject_and_approved_salary_block_hr(): void
    {
        $row = $this->generate();
        $this->actingAs($this->manager)->post("/hr/overtime/{$row->id}/manager-reject", ['rejection_reason' => 'لا']);
        $this->actingAs($this->hr)->post("/hr/overtime/{$row->id}/approve")->assertSessionHas('error');
        $this->assertSame('rejected', $this->generate()->status);

        $row->fresh()->update(['status' => 'pending', 'manager_approved_at' => now()]);
        Salary::create(['user_id' => $this->employee->id, 'year' => 2026, 'month' => 10, 'base_salary' => 2400, 'status' => 'approved']);
        $this->actingAs($this->hr)->post("/hr/overtime/{$row->id}/approve")->assertSessionHas('error');
        $this->assertSame('pending', $row->fresh()->status);
    }

    public function test_amounts_follow_salary_visibility(): void
    {
        $this->generate();

        foreach ([[$this->employee, 100], [$this->manager, null], [$this->hr, 100]] as [$viewer, $amount]) {
            $this->actingAs($viewer)->get('/hr/overtime')->assertInertia(fn (AssertableInertia $page) => $page
                ->has('requests.data', 1)->where('requests.data.0.amount', $amount)->where('requests.data.0.minutes', 600));
        }
    }

    public function test_typed_overtime_is_ignored_once_a_request_exists(): void
    {
        $this->generate();
        $data = ['user_id' => $this->employee->id, 'year' => 2026, 'month' => 10, 'base_salary' => 2400, 'overtime' => 70];

        $this->actingAs($this->admin)->post('/hr/salaries', $data)->assertSessionHasNoErrors();
        $salary = Salary::where('user_id', $this->employee->id)->firstOrFail();
        $this->assertEquals(0, (float) $salary->overtime);
        $this->assertEquals(2400, (float) $salary->net_salary);

        $this->put("/hr/salaries/{$salary->id}", $data)->assertSessionHasNoErrors();
        $this->assertEquals(0, (float) $salary->fresh()->overtime);
        $this->assertEquals(2400, (float) $salary->fresh()->net_salary);
    }

    public function test_rejecting_overtime_recalculates_a_pending_salary(): void
    {
        $row = $this->generate();
        $salary = Salary::create(['user_id' => $this->employee->id, 'year' => 2026, 'month' => 10, 'base_salary' => 2400, 'overtime' => 70, 'status' => 'pending']);

        foreach (['manager-reject' => $this->manager, 'reject' => $this->hr] as $action => $actor) {
            $row->fresh()->update(['status' => 'pending', 'manager_approved_at' => $action === 'reject' ? now() : null]);
            Salary::whereKey($salary->id)->update(['overtime' => 70, 'net_salary' => 2470]);

            $this->actingAs($actor)->post("/hr/overtime/{$row->id}/{$action}", ['rejection_reason' => 'لا'])->assertSessionHas('success');

            $this->assertEquals(0, (float) $salary->fresh()->overtime, $action);
            $this->assertEquals(2400, (float) $salary->fresh()->net_salary, $action);
        }
    }
}
