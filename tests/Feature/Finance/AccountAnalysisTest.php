<?php

namespace Tests\Feature\Finance;

use App\Models\Custody;
use App\Models\CustodyExpense;
use App\Models\Finance\AccountAnalysis;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\JournalEntry;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Finance\ReportService;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AccountAnalysisTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);
        $this->fundCash();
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

    #[Test]
    public function expense_and_custody_expense_carry_account_and_analysis_to_the_ledger(): void
    {
        $account = ChartOfAccount::where('account_type', 'expenses')->where('account_code', 'not like', '5200%')->firstOrFail();
        $analysis = AccountAnalysis::create(['tenant_id' => $account->tenant_id, 'account_id' => $account->id, 'name' => 'السباكة']);
        $other = ChartOfAccount::whereKeyNot($account->id)->firstOrFail();

        $data = [
            'category' => 'أخرى', 'description' => 'مصروف', 'amount' => 50, 'currency' => 'EGP',
            'expense_date' => now()->toDateString(), 'status' => 'approved', 'analysis_id' => $analysis->id, 'payment_method' => 'cash',
        ];
        $this->post('/finance/expenses', $data + ['account_id' => $other->id])->assertSessionHasErrors('analysis_id');
        $this->post('/finance/expenses', $data + ['account_id' => $account->id])->assertSessionHasNoErrors();
        $expense = Expense::firstOrFail();
        $this->assertDatabaseHas('journal_entry_lines', ['account_id' => $account->id, 'analysis_id' => $analysis->id, 'debit_amount' => 50]);

        $custody = Custody::create([
            'tenant_id' => $account->tenant_id, 'employee_id' => auth()->id(), 'amount' => 500, 'initial_amount' => 500,
            'status' => Custody::STATUS_APPROVED, 'created_by' => auth()->id(), 'given_at' => now(),
        ]);
        $item = CustodyExpense::create([
            'custody_id' => $custody->id, 'type' => 'expenses', 'expense_category' => 'other', 'amount' => 70,
            'description' => 'مواسير', 'expense_date' => now()->toDateString(), 'status' => 'pending',
            'account_id' => $account->id, 'analysis_id' => $analysis->id, 'created_by' => auth()->id(),
        ]);
        $this->post("/custodies/{$custody->id}/expenses/{$item->id}/approve")->assertSessionHasNoErrors();
        $this->assertDatabaseHas('journal_entry_lines', ['account_id' => $account->id, 'analysis_id' => $analysis->id, 'debit_amount' => 70]);

        $this->get("/custodies/{$custody->id}")->assertOk();
        $this->get("/finance/expenses/{$expense->id}")->assertOk();
        $this->delete("/finance/chart-of-accounts/{$account->id}/analyses/{$analysis->id}")->assertSessionHasErrors('analysis');
    }

    #[Test]
    public function general_ledger_of_a_parent_account_includes_its_children(): void
    {
        [$parent, $child, $other] = ChartOfAccount::where('account_type', 'expenses')->orderBy('account_code')->take(3)->get()->all();
        $child->update(['parent_account_id' => $parent->id]);
        $this->post('/finance/journal-entries', ['entry_date' => now()->toDateString(), 'description' => 'قيد', 'lines' => [
            ['account_id' => $child->id, 'debit_amount' => 25],
            ['account_id' => $other->id, 'credit_amount' => 25],
        ]])->assertSessionHasNoErrors();
        JournalEntry::latest('id')->first()->update(['status' => 'posted']);

        $ledger = app(ReportService::class)->getGeneralLedger($parent->id, null, now()->startOfDay(), now()->endOfDay());
        $this->assertSame(25.0, $ledger['total_debit']);
    }

    #[Test]
    public function migration_adds_the_custody_and_expense_accounts_once(): void
    {
        ChartOfAccount::withoutGlobalScopes()->whereIn('account_code', ['1300', '5200'])->forceDelete();
        $migration = require database_path('migrations/2026_12_30_120000_add_custody_and_general_expense_accounts.php');
        $migration->up();
        $migration->up();

        $this->assertSame(1, ChartOfAccount::withoutGlobalScopes()->where('account_code', '1300')->count());
        $this->assertSame(1, ChartOfAccount::withoutGlobalScopes()->where('account_code', '5200')->count());
    }

    #[Test]
    public function general_ledger_filters_by_analysis_and_keeps_the_chosen_dates(): void
    {
        [$a, $b] = ChartOfAccount::where('account_type', 'expenses')->orderBy('account_code')->take(2)->get()->all();
        $general = AccountAnalysis::create(['tenant_id' => $a->tenant_id, 'account_id' => $a->id, 'name' => 'السباكة']);
        $special = AccountAnalysis::create(['tenant_id' => $a->tenant_id, 'account_id' => $a->id, 'parent_id' => $general->id, 'name' => 'تركيب']);
        $post = function (int $amount, ?int $analysis, $date) use ($a, $b) {
            $this->post('/finance/journal-entries', ['entry_date' => $date->toDateString(), 'description' => 'قيد', 'lines' => [
                ['account_id' => $a->id, 'debit_amount' => $amount, 'analysis_id' => $analysis],
                ['account_id' => $b->id, 'credit_amount' => $amount],
            ]])->assertSessionHasNoErrors();
            JournalEntry::latest('id')->first()->update(['status' => 'posted']);
        };
        $today = now()->startOfMonth()->addDays(10);
        $post(10, $general->id, $today);
        $post(20, $special->id, $today);
        $post(40, null, $today);
        $post(5, $special->id, $today->copy()->subDays(5));

        $reports = app(ReportService::class);
        $from = $today->copy();
        $to = $today->copy()->endOfDay();

        $all = $reports->getGeneralLedger($a->id, null, $from, $to);
        $this->assertSame($from->toDateString(), $all['start_date']);
        $this->assertSame(70.0, $all['total_debit']);

        $byGeneral = $reports->getGeneralLedger($a->id, null, $from, $to, $general->id);
        $this->assertSame(30.0, $byGeneral['total_debit']);
        $this->assertSame(5.0, $byGeneral['opening_balance']);
        $this->assertSame(35.0, $byGeneral['closing_balance']);
        $this->assertSame(20.0, $reports->getGeneralLedger($a->id, null, $from, $to, $special->id)['total_debit']);

        $query = http_build_query(['account_id' => $a->id, 'analysis_id' => $special->id, 'start_date' => $from->toDateString(), 'end_date' => $to->toDateString()]);
        $this->get('/finance/reports/general-ledger?'.$query)->assertOk();
        foreach (['pdf', 'xlsx'] as $format) {
            $this->get("/finance/reports/export-download/general-ledger?{$query}&format={$format}")->assertOk();
        }
    }

    #[Test]
    public function analysis_report_merges_the_same_general_name_across_accounts(): void
    {
        [$a, $b] = ChartOfAccount::where('account_type', 'expenses')->orderBy('account_code')->take(2)->get()->all();
        $make = fn ($account, $name, $parent = null) => AccountAnalysis::create(['tenant_id' => $account->tenant_id, 'account_id' => $account->id, 'name' => $name, 'parent_id' => $parent]);
        $first = $make($a, 'السباكة');
        $install = $make($a, 'تركيب', $first->id);
        $second = $make($b, 'السباكة');
        $cash = ChartOfAccount::where('account_type', 'assets')->firstOrFail();

        foreach ([[$a, $install, 100, 'posted'], [$b, $second, 40, 'posted'], [$b, $second, 999, 'draft']] as [$account, $analysis, $amount, $status]) {
            $this->post('/finance/journal-entries', ['entry_date' => now()->toDateString(), 'description' => 'قيد', 'lines' => [
                ['account_id' => $account->id, 'debit_amount' => $amount, 'analysis_id' => $analysis->id],
                ['account_id' => $cash->id, 'credit_amount' => $amount],
            ]])->assertSessionHasNoErrors();
            JournalEntry::latest('id')->first()->update(['status' => $status]);
        }

        $this->get('/finance/reports/analyses?general='.urlencode('السباكة'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Finance/Reports/Analyses')
                ->has('groups', 1)->has('groups.0.rows', 2)->where('totals.net', 140));

        $this->get('/finance/reports/analyses/export?format=xlsx')->assertOk()->assertDownload();
        $pdf = $this->get('/finance/reports/analyses/export?format=pdf')->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    #[Test]
    public function boq_guide_import_adds_sub_statements_and_expense_types_once(): void
    {
        $account = ChartOfAccount::where('account_type', 'expenses')->firstOrFail();
        $url = "/finance/chart-of-accounts/{$account->id}/analyses/from-boq";
        $trade = 'اعمال السباكة و العزل';

        $this->post($url, ['trade' => 'غير موجود'])->assertSessionHasErrors('trade');
        $this->post($url, ['trade' => $trade])->assertSessionHasNoErrors();
        $this->post($url, ['trade' => $trade])->assertSessionHasNoErrors();

        $generals = AccountAnalysis::where('account_id', $account->id)->whereNull('parent_id')->get();
        $this->assertContains('اعمال تأسيس سباكة', $generals->pluck('name'));
        $this->assertCount(7, $generals);
        $this->assertSame(35, AccountAnalysis::where('account_id', $account->id)->whereNotNull('parent_id')->count());
    }

    #[Test]
    public function boq_accounts_are_created_once_and_an_existing_name_is_reused(): void
    {
        $existing = ChartOfAccount::where('account_type', 'expenses')->firstOrFail();
        $existing->update(['account_name' => 'أعمال السباكة و العزل']);
        $before = ChartOfAccount::count();
        $trades = count(\App\Http\Controllers\Finance\AccountAnalysisController::boqTrades());

        $this->post('/finance/chart-of-accounts/boq-accounts')->assertSessionHasNoErrors()->assertRedirect();

        // حساب لكل حساب مقايسة (ما عدا الموجود) + الحساب الأب
        $this->assertSame($before + $trades, ChartOfAccount::count());
        $this->assertSame(7, AccountAnalysis::where('account_id', $existing->id)->whereNull('parent_id')->count());
        $analyses = AccountAnalysis::count();

        $this->post('/finance/chart-of-accounts/boq-accounts')->assertSessionHasNoErrors();
        $this->assertSame($before + $trades, ChartOfAccount::count());
        $this->assertSame($analyses, AccountAnalysis::count());
    }
}
