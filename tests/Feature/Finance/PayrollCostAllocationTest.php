<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CostCenter;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\JournalEntry;
use App\Models\Permission;
use App\Models\Project;
use App\Models\Role;
use App\Models\Salary;
use App\Models\Tenant;
use App\Models\Timesheet;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PayrollCostAllocationTest extends TestCase
{
    private int $tenant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);
        $this->fundCash();
        Cache::forget('app_permission_slugs');
        $this->tenant = Tenant::query()->value('id');
        ChartOfAccount::query()->withoutGlobalScopes()->update(['tenant_id' => $this->tenant]);
        $this->admin = User::factory()->create(['role' => 'superadmin', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $this->admin->syncRoles([Role::where('slug', 'superadmin')->value('id')]);
        $this->actingAs($this->admin, 'web');
        FiscalPeriod::query()->withoutGlobalScopes()->delete();
        FiscalPeriod::create([
            'tenant_id' => $this->tenant, 'period_name' => 'الحالية', 'start_date' => now()->startOfMonth(),
            'end_date' => now()->endOfMonth(), 'fiscal_year' => now()->year, 'period_number' => now()->month, 'status' => 'Open',
        ]);
    }

    /** ساعات العمل القياسية للشهر الحالي: غير الجمعة والسبت × 8. */
    private function std(): int
    {
        return 8 * collect(\Carbon\CarbonPeriod::create(now()->startOfMonth(), now()->endOfMonth()))
            ->reject(fn ($d) => $d->isFriday() || $d->isSaturday())->count();
    }

    private function project(string $name, string $code): int
    {
        return Project::create(['tenant_id' => $this->tenant, 'name' => $name, 'code' => $code, 'start_date' => now()])->id;
    }

    private function hours(User $u, ?int $projectId, float $h): void
    {
        Timesheet::create([
            'tenant_id' => $this->tenant, 'user_id' => $u->id, 'project_id' => $projectId, 'date' => now()->toDateString(),
            'start_time' => '08:00', 'hours' => $h, 'status' => 'approved',
        ]);
    }

    /** @return array<int|string, float> مركز => مدين المصروف */
    private function paidSalary(User $u, float $base): array
    {
        $salary = Salary::create([
            'tenant_id' => $this->tenant, 'user_id' => $u->id, 'year' => now()->year, 'month' => now()->month,
            'base_salary' => $base, 'status' => 'paid', 'payment_date' => now(), 'processed_by' => $this->admin->id,
        ]);
        $lines = JournalEntry::where('reference_type', 'salary')->where('reference_id', $salary->id)->firstOrFail()->lines;
        $this->assertEqualsWithDelta($base, (float) $lines->sum('credit_amount'), 0.001);
        $this->assertEqualsWithDelta($base, (float) $lines->sum('debit_amount'), 0.001);

        return $lines->where('debit_amount', '>', 0)->mapWithKeys(fn ($l) => [$l->cost_center_id ?? 'none' => (float) $l->debit_amount])->all();
    }

    private function employee(array $attrs = []): User
    {
        return User::factory()->create($attrs + ['status' => 'active', 'tenant_id' => $this->tenant]);
    }

    #[Test]
    public function salary_is_split_by_approved_project_hours_and_sums_exactly(): void
    {
        $a = $this->project('أ', 'PA');
        $b = $this->project('ب', 'PB');
        $u = $this->employee();
        $this->hours($u, $a, 1);
        $this->hours($u, $b, 2);

        // المشروع يحمل ساعاته من الشهر القياسي فقط والباقي مصاريف عامة
        $split = $this->paidSalary($u, $this->std() * 3);

        $this->assertSame([CostCenter::idForProject($a), CostCenter::idForProject($b), 'none'], array_keys($split));
        $this->assertEqualsWithDelta(3, $split[CostCenter::idForProject($a)], 0.001);
        $this->assertEqualsWithDelta(6, $split[CostCenter::idForProject($b)], 0.001);
    }

    #[Test]
    public function hours_without_project_and_no_hours_fall_back_to_default_center_then_none(): void
    {
        $general = CostCenter::create(['code' => 'ADM', 'name' => 'الإدارة']);
        $p = $this->project('أ', 'PA');

        $mixed = $this->employee(['default_cost_center_id' => $general->id]);
        $this->hours($mixed, $p, 1);
        $this->hours($mixed, null, 1);
        $split = $this->paidSalary($mixed, $this->std() * 2);
        $this->assertEqualsWithDelta($this->std() * 2 - 2, $split[$general->id], 0.001);
        $this->assertEqualsWithDelta(2, $split[CostCenter::idForProject($p)], 0.001);

        $this->assertSame([$general->id => 800.0], $this->paidSalary($this->employee(['default_cost_center_id' => $general->id]), 800));
        $this->assertSame(['none' => 700.0], $this->paidSalary($this->employee(), 700));
    }

    #[Test]
    public function cost_center_report_shows_project_salary_cost(): void
    {
        $p = $this->project('برج النيل', 'PN');
        $u = $this->employee();
        $this->hours($u, $p, 5);
        $this->paidSalary($u, $this->std() * 240);

        $this->get('/finance/reports/cost-centers')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('rows', fn ($rows) => collect($rows)->firstWhere('name', 'برج النيل')['expense'] == 1200));
    }

    #[Test]
    public function calculating_payroll_notifies_salary_approvers_once_and_not_on_recalculation(): void
    {
        $role = Role::create(['name' => 'Finance', 'slug' => 'fin-pay', 'is_active' => true, 'tenant_id' => $this->tenant]);
        $role->permissions()->sync([Permission::where('slug', 'hr.salaries.approve')->value('id')]);
        $finance = $this->employee(['role' => 'fin-pay']);
        $finance->syncRoles([$role->id]);
        $other = $this->employee(['role' => 'employee']);
        $staff = $this->employee(['salary' => 5000]);

        $post = fn () => $this->post('/hr/salaries/bulk-calculate', ['year' => now()->year, 'month' => now()->month, 'user_ids' => [$staff->id]]);
        $post();
        $post();

        $this->assertSame(1, $finance->notifications()->count());
        $this->assertSame(0, $other->notifications()->count());
        $this->assertSame(0, $this->admin->notifications()->count());
    }
}
