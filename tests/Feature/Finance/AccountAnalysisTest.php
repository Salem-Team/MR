<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\AccountAnalysis;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\JournalEntry;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AccountAnalysisTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);
        Cache::forget('app_permission_slugs');
        $tenant = Tenant::query()->value('id');
        ChartOfAccount::query()->withoutGlobalScopes()->update(['tenant_id' => $tenant]);
        $admin = User::factory()->create(['role' => 'superadmin', 'status' => 'active', 'tenant_id' => $tenant]);
        $admin->syncRoles([Role::where('slug', 'superadmin')->value('id')]);
        $this->actingAs($admin, 'web');
        FiscalPeriod::query()->withoutGlobalScopes()->delete();
        FiscalPeriod::create([
            'tenant_id' => $tenant, 'period_name' => 'الحالية', 'start_date' => now()->startOfMonth(),
            'end_date' => now()->endOfMonth(), 'fiscal_year' => now()->year, 'period_number' => now()->month, 'status' => 'Open',
        ]);
    }

    #[Test]
    public function general_and_special_analysis_are_saved_on_the_line_and_guarded(): void
    {
        [$a, $b] = ChartOfAccount::orderBy('account_code')->take(2)->get()->all();
        $url = "/finance/chart-of-accounts/{$a->id}/analyses";

        $this->post($url, ['name' => 'السباكة'])->assertSessionHasNoErrors();
        $general = AccountAnalysis::firstOrFail();
        $this->post($url, ['name' => 'أعمال تركيب', 'parent_id' => $general->id])->assertSessionHasNoErrors();
        $special = AccountAnalysis::whereNotNull('parent_id')->firstOrFail();
        $this->assertSame('السباكة › أعمال تركيب', $special->label);

        // لا مستوى ثالث
        $this->post($url, ['name' => 'x', 'parent_id' => $special->id])->assertStatus(422);

        $entry = fn (int $first, int $second) => [
            'entry_date' => now()->toDateString(), 'description' => 'قيد',
            'lines' => [
                ['account_id' => $first, 'debit_amount' => 100, 'analysis_id' => $special->id],
                ['account_id' => $second, 'credit_amount' => 100],
            ],
        ];

        // تحليل حساب آخر مرفوض
        $this->post('/finance/journal-entries', $entry($b->id, $a->id))->assertSessionHasErrors('lines');
        $this->assertSame(0, JournalEntry::count());

        $this->post('/finance/journal-entries', $entry($a->id, $b->id))->assertSessionHasNoErrors();
        $saved = JournalEntry::firstOrFail();
        $this->assertSame($special->id, (int) $saved->lines()->where('account_id', $a->id)->value('analysis_id'));
        $this->get("/finance/journal-entries/{$saved->id}")->assertOk();
        $this->get("/finance/chart-of-accounts/{$a->id}")->assertOk();

        // المستخدم في قيد لا يُحذف، ولو عن طريق عامّه
        $this->delete("{$url}/{$general->id}")->assertSessionHasErrors('analysis');
        $this->assertSame(2, AccountAnalysis::count());
    }
}
