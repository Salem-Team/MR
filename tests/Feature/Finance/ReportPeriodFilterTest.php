<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\ChartOfAccount;
use App\Services\Finance\ReportService;

/** حسابات بلا مستأجر (كما تُزرع على السيرفر) يجب أن تظهر في التقارير. */
class ReportPeriodFilterTest extends FinanceAuditTestCase
{
    public function test_date_filter_changes_results_with_inclusive_boundaries(): void
    {
        [$a, $b] = ChartOfAccount::whereIn('account_code', ['1100', '4100'])->orderBy('account_code')->pluck('id')->all();
        foreach (['2026-01-31' => 1, '2026-02-01' => 20, '2026-02-28' => 300, '2026-03-01' => 4000] as $date => $amount) {
            if (! str_ends_with($date, '-02-28')) {
                $this->period(\Carbon\Carbon::parse($date), 'Open');
            }
            $this->post('/finance/journal-entries', ['entry_date' => $date, 'description' => 'قيد', 'narration' => null, 'lines' => [
                ['account_id' => $a, 'debit_amount' => $amount], ['account_id' => $b, 'credit_amount' => $amount],
            ]])->assertSessionHasNoErrors();
        }
        \App\Models\Finance\JournalEntry::query()->get()->each->post($this->admin->id);
        $is = fn (string $path, string $prop, float $expected) => $this->get($path)->assertOk()
            ->assertInertia(fn ($p) => $p->where($prop, fn ($v) => (float) $v === $expected));
        $feb = 'start_date=2026-02-01&end_date=2026-02-28';

        $is("/finance?{$feb}", 'ledger.revenue.value', 320);
        $is("/finance?{$feb}", 'ledger.revenue.previous', 1);
        $is("/finance/reports?{$feb}", 'ledger.revenue.value', 320);
        $is("/finance/reports/trial-balance?{$feb}", 'data.total_debit', 320);
        $is("/finance/reports/income-statement?{$feb}", 'data.revenue.total', 320);
        $is("/finance/reports/balance-sheet?{$feb}", 'data.assets.total', 321);
        $is('/finance/reports/balance-sheet?date=2026-01-31', 'data.assets.total', 1);
        $is('/finance/reports/balance-sheet?end_date=2026-03-01', 'data.assets.total', 4321);
        $is("/finance/reports/custom?report_type=balance_sheet&{$feb}", 'data.assets.total', 321);
        $this->get('/finance/reports/accounts-payable?date=2026-02-28')->assertOk();
    }

    public function test_shared_accounts_without_tenant_appear_in_reports(): void
    {
        ChartOfAccount::query()->withoutGlobalScopes()->update(['tenant_id' => null]);
        [$a, $b] = ChartOfAccount::whereIn('account_code', ['1100', '4100'])->orderBy('account_code')->pluck('id')->all();
        $this->post('/finance/journal-entries', ['entry_date' => now()->toDateString(), 'description' => 'قيد', 'narration' => null, 'lines' => [
            ['account_id' => $a, 'debit_amount' => 3562.5], ['account_id' => $b, 'credit_amount' => 3562.5],
        ]])->assertSessionHasNoErrors();
        \App\Models\Finance\JournalEntry::query()->sole()->post($this->admin->id);

        $reports = app(ReportService::class);
        $this->assertSame(3562.5, (float) $reports->getTrialBalance(null, now()->startOfMonth(), now()->endOfMonth())['total_debit']);
        $this->assertSame(3562.5, (float) $reports->getTrialBalance()['total_debit']);
        $this->assertSame(3562.5, (float) $reports->getIncomeStatement(null, now()->startOfMonth(), now()->endOfMonth())['revenue']['total']);
        $this->assertSame(3562.5, (float) $reports->getBalanceSheet(null, now())['assets']['total']);
        $this->get("/finance/chart-of-accounts/{$a}")->assertInertia(fn ($p) => $p->where('balanceSummary.total_debits', fn ($v) => (float) $v === 3562.5));
    }
}
