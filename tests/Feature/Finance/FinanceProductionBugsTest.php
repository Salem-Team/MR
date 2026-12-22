<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\JournalEntry;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** أخطاء ظهرت على السيرفر: كل اختبار يثبّت إصلاح واحد منها. */
class FinanceProductionBugsTest extends TestCase
{
    private int $tenant;

    private User $admin;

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
        FiscalPeriod::create([
            'tenant_id' => $this->tenant, 'period_name' => 'الحالية', 'start_date' => now()->startOfMonth(),
            'end_date' => now()->endOfMonth(), 'fiscal_year' => now()->year, 'period_number' => now()->month, 'status' => 'Open',
        ]);
    }

    #[Test]
    public function manual_journal_entry_is_saved_with_its_creator(): void
    {
        // narration غير مرسلة: كانت ستسبب 500 أيضاً
        $this->post('/finance/journal-entries', [
            'entry_date' => now()->toDateString(), 'description' => 'قيد يدوي',
            'lines' => [
                ['account_id' => ChartOfAccount::where('account_code', '5200')->value('id'), 'debit_amount' => 10, 'credit_amount' => 0],
                ['account_id' => ChartOfAccount::where('account_code', '1100')->value('id'), 'debit_amount' => 0, 'credit_amount' => 10],
            ],
        ])->assertRedirect(route('finance.journal-entries.index'))->assertSessionHasNoErrors();

        $this->assertSame($this->admin->id, JournalEntry::where('description', 'قيد يدوي')->sole()->created_by);
    }
}
