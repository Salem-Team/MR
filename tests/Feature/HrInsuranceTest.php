<?php

namespace Tests\Feature;

use App\Models\Finance\ChartOfAccount;
use App\Models\MedicalInsurancePlan;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Salary;
use App\Models\User;
use App\Services\HR\PayrollCalculationService;
use Tests\Feature\Finance\FinanceAuditTestCase;

class HrInsuranceTest extends FinanceAuditTestCase
{
    private function userWith(array $slugs): User
    {
        $role = Role::create(['name' => uniqid('r'), 'slug' => uniqid('r'), 'is_active' => true]);
        foreach ($slugs as $slug) {
            $permission = Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'module' => 'hr', 'is_active' => true]);
            $role->permissions()->attach($permission->id);
        }
        $user = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function employee(array $attributes = []): User
    {
        return User::factory()->create($attributes + ['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant, 'salary' => 10000]);
    }

    private function payload(User $employee, array $extra): array
    {
        return $extra + [
            'name' => $employee->name, 'email' => $employee->email, 'role' => 'employee', 'status' => 'active',
            'phone' => '0100000000', 'date_of_birth' => '1990-01-01', 'experience_years' => 3,
            'marital_status' => User::MARITAL_STATUSES[0], 'gender' => 'male',
        ];
    }

    private function calculate(User $user): Salary
    {
        $salary = new Salary(['user_id' => $user->id, 'year' => 2026, 'month' => 11, 'status' => 'pending', 'tenant_id' => $this->tenant]);
        $service = app(PayrollCalculationService::class);
        $service->applyToSalary($salary, $service->calculateForUser($user->id, 2026, 11));
        $salary->save();

        return $salary->fresh();
    }

    public function test_wage_is_validated_against_the_limits(): void
    {
        Role::firstOrCreate(['slug' => 'employee'], ['name' => 'employee', 'is_active' => true]);
        $employee = $this->employee();

        $this->actingAs($this->admin)
            ->put(route('hr.employees.update', $employee), $this->payload($employee, ['social_insured' => true, 'social_insurable_wage' => 3000]))
            ->assertSessionHasErrors('social_insurable_wage');
        $this->actingAs($this->admin)
            ->put(route('hr.employees.update', $employee), $this->payload($employee, ['social_insured' => true, 'social_insurable_wage' => 5000]))
            ->assertSessionHasNoErrors();

        $this->assertEquals(5000, $employee->fresh()->social_insurable_wage);
    }

    public function test_payslip_line_recalculation_and_uninsured_unchanged(): void
    {
        $plan = MedicalInsurancePlan::create(['tenant_id' => $this->tenant, 'name' => 'أ', 'monthly_cost' => 500, 'employee_share' => 100]);
        $insured = $this->employee(['social_insured' => true, 'social_insurable_wage' => 5000, 'medical_insured' => true, 'medical_plan_id' => $plan->id]);
        $plain = $this->employee();

        $salary = $this->calculate($insured);
        $line = collect($salary->breakdown)->firstWhere('key', 'deduction_insurance');
        $this->assertEquals(650, $line['value']); // 11% * 5000 + 100
        $this->assertEquals(1337.5, (float) $salary->employer_insurance); // 18.75% * 5000 + 400
        $this->assertEquals(9350, (float) $salary->net_salary);

        $service = app(PayrollCalculationService::class);
        $service->applyToSalary($salary, $service->calculateForUser($insured->id, 2026, 11));
        $salary->save();
        $this->assertEquals(650, (float) $salary->fresh()->deductions);
        $this->assertEquals(9350, (float) $salary->fresh()->net_salary);

        $other = $this->calculate($plain);
        $this->assertNotContains('deduction_insurance', array_column($other->breakdown, 'key'));
        $this->assertEquals(0, (float) $other->employer_insurance);
        $this->assertEquals(10000, (float) $other->net_salary);
    }

    public function test_paid_salary_posts_a_balanced_entry_with_both_shares(): void
    {
        foreach ([['2400', 'liabilities', 'Credit'], ['5800', 'expenses', 'Debit']] as [$code, $type, $normal]) {
            ChartOfAccount::withoutGlobalScopes()->firstOrCreate(
                ['tenant_id' => $this->tenant, 'account_code' => $code],
                ['account_name' => $code, 'account_type' => $type, 'normal_balance' => $normal, 'is_active' => true],
            );
        }
        $salary = $this->calculate($this->employee(['social_insured' => true, 'social_insurable_wage' => 5000]));

        $this->actingAs($this->admin);
        ChartOfAccount::where('account_code', '1100')->firstOrFail()->update(['opening_balance' => 100000]);
        $salary->update(['status' => 'paid', 'payment_date' => now()]);

        $lines = $salary->journalEntries()->with('lines.account')->firstOrFail()->lines;
        $this->assertEquals($lines->sum('debit_amount'), $lines->sum('credit_amount'));
        $byCode = $lines->groupBy('account.account_code');
        $this->assertEquals(10000, $byCode['5100']->sum('debit_amount'));
        $this->assertEquals(937.5, $byCode['5800']->sum('debit_amount'));
        $this->assertEquals(1487.5, $byCode['2400']->sum('credit_amount'));
    }

    public function test_unauthorized_users_are_blocked_and_hr_settings_permission_manages_plans(): void
    {
        $nobody = $this->userWith(['dashboard.view']);
        $this->actingAs($nobody)->getJson('/hr/insurance')->assertForbidden();
        $this->actingAs($nobody)->postJson('/hr/insurance-plans', ['name' => 'أ', 'monthly_cost' => 1, 'employee_share' => 0])->assertForbidden();

        $settings = $this->userWith(['hr.settings.manage']);
        $this->actingAs($settings)->post('/hr/insurance-plans', ['name' => 'أ', 'monthly_cost' => 300, 'employee_share' => 50])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('medical_insurance_plans', ['name' => 'أ', 'tenant_id' => $this->tenant]);

        $viewer = $this->userWith(['hr.employees.view']);
        $this->employee(['social_insured' => true, 'social_insurable_wage' => 5000]);
        $this->actingAs($viewer)->get('/hr/insurance')->assertOk()
            ->assertInertia(fn ($page) => $page->component('HR/Insurance/Index')->where('totals', null)->where('counts.social', 1));
    }
}
