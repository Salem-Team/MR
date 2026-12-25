<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\FiscalPeriod;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** مستأجر بدليل حسابات وأدمن وفترة مفتوحة للشهر الحالي. */
abstract class FinanceAuditTestCase extends TestCase
{
    protected int $tenant;

    protected User $admin;

    protected FiscalPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);
        Cache::forget('app_permission_slugs');
        $this->tenant = Tenant::query()->value('id');
        ChartOfAccount::query()->withoutGlobalScopes()->update(['tenant_id' => $this->tenant]);
        $this->admin = User::factory()->create(['role' => 'superadmin', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $this->admin->syncRoles([Role::where('slug', 'superadmin')->value('id')]);
        $this->actingAs($this->admin, 'web');
        FiscalPeriod::query()->withoutGlobalScopes()->delete();
        $this->period = $this->period(now(), 'Open');
    }

    protected function period(\Carbon\Carbon $month, string $status): FiscalPeriod
    {
        return FiscalPeriod::create([
            'tenant_id' => $this->tenant, 'period_name' => $month->format('Y-m'), 'start_date' => $month->copy()->startOfMonth(),
            'end_date' => $month->copy()->endOfMonth(), 'fiscal_year' => $month->year, 'period_number' => $month->month, 'status' => $status,
        ]);
    }

    /** كل صلاحيات المالية عدا إذن الفترة المغلقة. */
    protected function accountant(): User
    {
        $role = Role::create(['name' => 'محاسب', 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::where(fn ($q) => $q->where('slug', 'like', 'finance.%')->orWhere('slug', 'like', 'warehouses.%'))
            ->where('slug', '!=', 'finance.fiscal_periods.post_closed')
            ->where('slug', '!=', 'finance.figures.hidden')->pluck('id'));
        $user = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }
}
