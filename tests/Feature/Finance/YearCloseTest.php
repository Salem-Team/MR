<?php

namespace Tests\Feature\Finance;

use App\Models\Branch;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CostCenter;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\JournalEntry;
use App\Services\Finance\JournalEntryService;
use App\Services\Finance\ReportService;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;

/** الفترات المالية والحسابات الختامية: إقفال السنة في الأرباح المرحلة وإلغاؤه. */
class YearCloseTest extends FinanceAuditTestCase
{
    private int $year;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::create(2027, 3, 10));
        FiscalPeriod::query()->delete();
        foreach ([2025, 2026, 2027] as $year) {
            FiscalPeriod::createPeriodsForYear($year);
        }
        $this->year = 2026;
    }

    private function acc(string $code): int
    {
        return (int) ChartOfAccount::where('account_code', $code)->value('id');
    }

    private function entry(string $date, string $dr, string $cr, float $amount, bool $post = true, ?int $branch = null, ?int $center = null): JournalEntry
    {
        $service = app(JournalEntryService::class);
        $line = fn (string $code, float $debit, float $credit, int $order) => ['account_id' => $this->acc($code), 'debit_amount' => $debit, 'credit_amount' => $credit, 'line_order' => $order, 'description' => 'x', 'branch_id' => $branch, 'cost_center_id' => $center];
        $entry = $service->createEntry(['entry_date' => $date, 'description' => 'x', 'created_by' => $this->admin->id, 'entry_type' => 'Manual', 'status' => 'draft'], [$line($dr, $amount, 0, 1), $line($cr, 0, $amount, 2)]);
        if ($post) {
            $service->postEntry($entry, $this->admin->id);
        }

        return $entry;
    }

    private function closeYear(int $year = 2026)
    {
        return $this->post(route('finance.fiscal-years.close', $year));
    }

    private function net(string $code): float
    {
        return (float) JournalEntry::where('status', 'posted')->join('journal_entry_lines as l', 'l.journal_entry_id', '=', 'journal_entries.id')
            ->where('l.account_id', $this->acc($code))->selectRaw('COALESCE(SUM(l.debit_amount - l.credit_amount), 0) as net')->value('net');
    }

    #[Test]
    public function closing_moves_the_result_to_retained_earnings_and_reports_stay_right(): void
    {
        $this->entry('2026-02-01', '1200', '4100', 1000);
        $this->entry('2026-05-01', '5200', '1200', 300);
        $this->entry('2027-01-05', '1200', '4100', 50);
        $reports = app(ReportService::class);
        $before = $reports->getBalanceSheet(null, Carbon::parse('2027-03-01'));

        $this->closeYear()->assertSessionHasNoErrors();

        $entry = JournalEntry::where('entry_type', 'Closing')->sole();
        $this->assertSame('2026-12-31', $entry->entry_date->toDateString());
        $this->assertSame('posted', $entry->status);
        $this->assertEquals(-700.0, $this->net('3200'));
        $this->assertEquals(-50.0, $this->net('4100')); // نتيجة السنة الجديدة وحدها
        $this->assertEquals(0.0, $this->net('5200'));
        $this->assertSame(0, FiscalPeriod::where('fiscal_year', 2026)->where('status', 'Open')->count());

        // قائمة الدخل والاتجاه الشهري وربح الفرع لا تتأثر، والميزانية متوازنة بنفس الإجمالي
        $income = $reports->getIncomeStatement(null, Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));
        $this->assertEquals([1000.0, 300.0, 700.0], [$income['revenue']['total'], $income['expenses']['total'], $income['net_income']]);
        $this->assertEquals(700.0, collect($income['monthly_trend'])->sum('net'));
        $sheet = $reports->getBalanceSheet(null, Carbon::parse('2027-03-01'));
        $this->assertTrue($sheet['is_balanced']);
        $this->assertEquals($before['equity']['total'], $sheet['equity']['total']);
        $this->assertEquals(50.0, $sheet['equity']['retained_earnings']);
        $this->assertTrue($reports->getTrialBalance(null, Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'))['is_balanced']);

        $this->get(route('finance.fiscal-periods.index'))->assertInertia(fn ($page) => $page
            ->where('years.1.fiscal_year', 2026)->where('years.1.net_income', 700)->where('years.1.can_undo', true)->where('years.1.can_close', false));
    }

    #[Test]
    public function a_losing_year_and_contra_balances_close_correctly(): void
    {
        $this->entry('2026-02-01', '1200', '4100', 100);
        $this->entry('2026-02-02', '5200', '1200', 400);
        $this->entry('2026-02-03', '1200', '5300', 50); // مصروف رصيده دائن
        $this->closeYear()->assertSessionHasNoErrors();
        $this->assertEquals([250.0, 0.0, 0.0, 0.0], [$this->net('3200'), $this->net('4100'), $this->net('5200'), $this->net('5300')]);
    }

    #[Test]
    public function closing_keeps_branch_and_cost_center_of_each_balance(): void
    {
        [$a, $b] = [Branch::create(['name' => 'أ', 'tenant_id' => $this->tenant]), Branch::create(['name' => 'ب', 'tenant_id' => $this->tenant])];
        $center = CostCenter::create(['tenant_id' => $this->tenant, 'code' => 'CC9', 'name' => 'مركز', 'is_active' => true]);
        ChartOfAccount::whereKey($this->acc('5200'))->update(['cost_center_policy' => 'required']);
        $this->entry('2026-02-01', '1200', '4100', 1000, true, $a->id);
        $this->entry('2026-02-01', '5200', '1200', 200, true, $b->id, $center->id);
        // حركة قديمة بلا مركز على حساب صار المركز إلزامياً عليه لا تمنع الإقفال
        \DB::table('journal_entry_lines')->where('account_id', $this->acc('5200'))->update(['cost_center_id' => null]);

        $this->closeYear()->assertSessionHasNoErrors();

        $retained = JournalEntry::where('entry_type', 'Closing')->sole()->lines->where('account_id', $this->acc('3200'))->keyBy('branch_id');
        $this->assertEquals([1000.0, 200.0], [(float) $retained[$a->id]->credit_amount, (float) $retained[$b->id]->debit_amount]);
        foreach ([$a->id, $b->id] as $branch) {
            $sheet = app(ReportService::class)->forBranch($branch)->getBalanceSheet(null, Carbon::parse('2026-12-31'));
            $this->assertEquals(0.0, $sheet['equity']['retained_earnings']);
            $this->assertEquals($branch === $a->id ? 1000.0 : -200.0, $sheet['equity']['total']);
        }
        $performance = app(ReportService::class)->getBranchPerformance(Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));
        $this->assertEquals([1000.0, 200.0, 800.0], [$performance['total']['revenue'], $performance['total']['expenses'], $performance['total']['net']]);
    }

    #[Test]
    public function a_closed_year_is_locked_for_everyone_until_the_close_is_undone(): void
    {
        $this->entry('2026-02-01', '1200', '4100', 1000);
        $this->closeYear()->assertSessionHasNoErrors();
        $closing = JournalEntry::where('entry_type', 'Closing')->sole();
        $march = FiscalPeriod::where('fiscal_year', 2026)->where('period_number', 3)->sole();

        // حتى مدير النظام
        $payload = ['entry_date' => '2026-03-05', 'description' => 'x', 'lines' => [['account_id' => $this->acc('1200'), 'debit_amount' => 5], ['account_id' => $this->acc('4100'), 'credit_amount' => 5]]];
        $this->post(route('finance.journal-entries.store'), $payload)->assertSessionHasErrors();
        $this->post(route('finance.fiscal-periods.reopen', $march))->assertSessionHasErrors();
        $this->post(route('finance.journal-entries.reverse', $closing), ['reason' => 'x'])->assertSessionHasErrors('reverse');
        $this->closeYear()->assertSessionHasErrors();

        $this->post(route('finance.fiscal-years.undo-close', 2026))->assertSessionHasNoErrors();
        $this->assertEquals([0.0, -1000.0], [$this->net('3200'), $this->net('4100')]);
        $this->assertSame(['2026-12-31'], JournalEntry::where('entry_type', 'Closing')->get()->map(fn ($e) => $e->entry_date->toDateString())->unique()->all());
        $this->post(route('finance.fiscal-periods.reopen', $march))->assertSessionHasNoErrors();
        $this->post(route('finance.journal-entries.store'), $payload)->assertSessionHasNoErrors();
        $this->post(route('finance.journal-entries.post', JournalEntry::where('status', 'draft')->sole()))->assertSessionHasNoErrors();

        // إقفال ثانٍ يشمل التصحيح
        $this->closeYear()->assertSessionHasNoErrors();
        $this->assertEquals([-1005.0, 0.0], [$this->net('3200'), $this->net('4100')]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'year_closed']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'year_reopened']);
    }

    #[Test]
    public function years_close_in_order_and_undo_newest_first(): void
    {
        $this->entry('2025-06-01', '1200', '4100', 100);
        $this->entry('2026-06-01', '1200', '4100', 200);
        $this->closeYear(2026)->assertSessionHasErrors();
        $this->closeYear(2025)->assertSessionHasNoErrors();
        $this->closeYear(2026)->assertSessionHasNoErrors();
        $this->assertEquals(200.0, (float) JournalEntry::where('entry_type', 'Closing')->where('reference_id', 2026)->value('total_debit'));
        $this->post(route('finance.fiscal-years.undo-close', 2025))->assertSessionHasErrors();
        $this->post(route('finance.fiscal-years.undo-close', 2026))->assertSessionHasNoErrors();
        $this->post(route('finance.fiscal-years.undo-close', 2025))->assertSessionHasNoErrors();
        $this->assertEquals(0.0, $this->net('3200'));
    }

    #[Test]
    public function closing_is_refused_when_the_year_is_not_ready(): void
    {
        $this->closeYear(2026)->assertSessionHasErrors(); // بلا حركة
        $this->closeYear(2027)->assertSessionHasErrors(); // لم تنته
        $this->closeYear(2030)->assertSessionHasErrors(); // بلا فترات
        $this->entry('2026-06-01', '1200', '4100', 200);
        $draft = $this->entry('2026-07-01', '1200', '4100', 1, false);
        $this->closeYear()->assertSessionHasErrors();
        $draft->delete();
        $this->assertSame(0, JournalEntry::where('entry_type', 'Closing')->count());

        // الفترات مغلقة شهرياً من قبل: الإقفال السنوي يعمل
        FiscalPeriod::where('fiscal_year', 2026)->get()->each->close($this->admin);
        $this->closeYear()->assertSessionHasNoErrors();
    }

    #[Test]
    public function permissions_and_branch_limits_are_enforced(): void
    {
        $this->entry('2026-06-01', '1200', '4100', 200);
        $accountant = $this->accountant();
        $this->actingAs($accountant, 'web');
        $this->closeYear()->assertSessionHasNoErrors(); // معه إغلاق الفترات
        $this->post(route('finance.fiscal-years.undo-close', 2026)); // وليس معه فتح المغلق
        $this->assertSame('2026-12-31', FiscalPeriod::closedThrough());

        $this->actingAs($this->admin, 'web');
        $this->post(route('finance.fiscal-years.undo-close', 2026))->assertSessionHasNoErrors();
        $branch = Branch::create(['name' => 'فرع', 'tenant_id' => $this->tenant]);
        $limited = $this->accountant();
        $limited->update(['branch_id' => $branch->id]);
        $limited->roles->first()->permissions()->detach(\App\Models\Permission::where('slug', 'finance.branches.view_all')->value('id'));
        $limited->clearPermissionSlugsCache();
        $this->actingAs($limited->fresh(), 'web');
        $this->closeYear()->assertSessionHasErrors();
        $this->get(route('finance.fiscal-periods.index'))->assertInertia(fn ($page) => $page->where('years', []));
    }

    #[Test]
    public function periods_cannot_overlap_or_close_over_drafts(): void
    {
        $store = fn (array $data) => $this->post(route('finance.fiscal-periods.store'), $data + ['period_name' => 'x', 'fiscal_year' => 2028, 'period_number' => 1]);
        $store(['start_date' => '2027-12-15', 'end_date' => '2028-01-31'])->assertSessionHasErrors('start_date');
        $store(['start_date' => '2028-01-01', 'end_date' => '2028-01-31'])->assertSessionHasNoErrors();
        $store(['start_date' => '2028-02-01', 'end_date' => '2028-02-28'])->assertSessionHasErrors('period_number');

        $this->entry('2027-01-20', '1200', '4100', 5, false);
        $january = FiscalPeriod::where('fiscal_year', 2027)->where('period_number', 1)->sole();
        $this->post(route('finance.fiscal-periods.close', $january))->assertSessionHasErrors();
        $this->put(route('finance.fiscal-periods.update', $january), ['period_name' => 'x', 'start_date' => '2027-01-01', 'end_date' => '2027-01-10'])->assertSessionHasErrors('start_date');
        $this->put(route('finance.fiscal-periods.update', $january), ['period_name' => 'x', 'start_date' => '2027-01-01', 'end_date' => '2027-02-02'])->assertSessionHasErrors('start_date');
        $this->put(route('finance.fiscal-periods.update', $january), ['period_name' => 'يناير', 'start_date' => '2027-01-01', 'end_date' => '2027-01-31'])->assertSessionHasNoErrors();
    }

    #[Test]
    public function an_expense_with_a_credit_balance_raises_income_in_both_statements(): void
    {
        $this->entry('2027-03-01', '1200', '4100', 1000);
        $this->entry('2027-03-01', '1400', '5200', 100);
        $income = app(ReportService::class)->getIncomeStatement(null, Carbon::parse('2027-01-01'), Carbon::parse('2027-12-31'));
        $this->assertEquals(1100.0, $income['net_income']);
        $this->assertEquals(1100.0, collect($income['monthly_trend'])->sum('net'));
        $this->assertEquals(1100.0, app(ReportService::class)->getBalanceSheet(null, Carbon::parse('2027-12-31'))['equity']['retained_earnings']);
    }

    #[Test]
    public function entry_numbers_continue_after_9999(): void
    {
        $this->entry('2027-03-01', '1200', '4100', 10)->forceFill(['entry_number' => 'JE-'.date('Ym').'-9999'])->save();
        $this->entry('2027-03-01', '1200', '4100', 10);
        $this->assertStringEndsWith('-10001', $this->entry('2027-03-01', '1200', '4100', 10)->entry_number);
    }
}
