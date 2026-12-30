<?php

namespace App\Services\Finance;

use App\Models\Client;
use App\Models\ClientFileInvoice;
use App\Models\ClientFileInvoicePayment;
use App\Models\Finance\AccountAnalysis;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CreditNote;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Invoice;
use App\Models\Custody;
use App\Models\CustodyExpense;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\Payment;
use App\Support\FinanceBranch;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ReportService
{
    /** @var array<string, mixed>|null  نتائج محفوظة لصفحة تقرأ عدة تقارير دفعة واحدة؛ null بلا حفظ */
    private ?array $memo = null;

    /** نسخة لا تعيد نفس الاستعلام مرتين؛ للقراءة فقط داخل صفحة واحدة. */
    public function remembering(): static
    {
        $copy = clone $this;
        $copy->memo = [];

        return $copy;
    }

    private ?int $branchId = null;

    /** نفس التقارير لفرع واحد؛ null = كل الفروع مجمعة. */
    public function forBranch(?int $branchId): static
    {
        $copy = clone $this;
        $copy->branchId = $branchId;
        $copy->memo = $this->memo === null ? null : [];

        return $copy;
    }

    private function remember(string $key, \Closure $load): mixed
    {
        return $this->memo === null ? $load() : ($this->memo[$key] ??= $load());
    }

    /**
     * Shared-DB SaaS: when a user/session tenant is present, journal-based reports must not mix other tenants' posted lines.
     * Console (non-test) returns null so `finance:audit` still scans the full ledger.
     */
    protected function currentReportTenantId(): ?int
    {
        $tid = request()->attributes->get('tenant_id');
        if ($tid !== null && $tid !== '') {
            return (int) $tid;
        }
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return null;
        }
        $user = auth()->user();
        if ($user && isset($user->tenant_id)) {
            return (int) $user->tenant_id;
        }

        return null;
    }

    protected function constrainJournalEntryRelationForReport(Builder $journalEntryQuery): void
    {
        $tenantId = $this->currentReportTenantId();
        if ($tenantId === null) {
            return;
        }
        $journalEntryQuery->where('journal_entries.tenant_id', $tenantId);
    }

    protected function applyChartOfAccountTenantScope(Builder $query): void
    {
        $tenantId = $this->currentReportTenantId();
        if ($tenantId === null) {
            return;
        }
        // الدليل المشترك (بلا مستأجر) جزء من دليل كل مستأجر، كما في ChartOfAccount::scopeForFinanceContext
        $column = (new ChartOfAccount)->getTable().'.tenant_id';
        $query->where(fn ($q) => $q->where($column, $tenantId)->orWhereNull($column));
    }

    protected function chartOfAccountsQuery(): Builder
    {
        $query = ChartOfAccount::query();
        $this->applyChartOfAccountTenantScope($query);

        return $query;
    }

    public const INTER_BRANCH = 'جاري الفروع (مستحق بين الفروع)';

    /**
     * Generate Trial Balance report
     */
    public function getTrialBalance(?FiscalPeriod $period = null, ?Carbon $startDate = null, ?Carbon $endDate = null): array
    {
        // تاريخان صريحان لهما الأولوية على الفترة الحالية
        if (! $startDate || ! $endDate) {
            $period = $period ?? FiscalPeriod::getCurrentPeriod();
        }

        if (! $period && (! $startDate || ! $endDate)) {
            return [
                'period' => null,
                'start_date' => null,
                'end_date' => null,
                'accounts' => [],
                'total_debit' => 0,
                'total_credit' => 0,
                'is_balanced' => true,
            ];
        }

        $accounts = $this->activeAccounts();
        $trialBalance = [];
        // من القيود دائماً: لقطة account_balances لا تتحدث عند الترحيل
        $from = ($period ? $period->start_date : $startDate)->copy()->startOfDay();
        $to = ($period ? $period->end_date : $endDate)->copy()->endOfDay();

        $movement = $this->ledgerSums($from, $to);
        $before = $this->ledgerSums(null, $from->copy()->subDay());

        foreach ($accounts as $account) {
            $debitBalance = $movement[$account->id]['debit'] ?? 0.0;
            $creditBalance = $movement[$account->id]['credit'] ?? 0.0;

            $netBalance = $this->movementOf($account, $movement);
            $opening = $this->balanceOf($account, $before);

            if (abs($netBalance) > 0.01 || abs($opening) > 0.01) { // Only include accounts with balance
                $trialBalance[] = [
                    'account_code' => $account->account_code,
                    'account_name' => $account->account_name,
                    'account_type' => $account->account_type,
                    'opening_balance' => $opening,
                    'debit_balance' => $debitBalance,
                    'credit_balance' => $creditBalance,
                    'net_balance' => round($opening + $netBalance, 2),
                ];
            }
        }

        $totalDebit = round(collect($trialBalance)->sum('debit_balance'), 2);
        $totalCredit = round(collect($trialBalance)->sum('credit_balance'), 2);
        // عملية بين فرعين يقع طرفاها في فرعين: الفرق مستحق بين الفروع ويتلاشى في المجمع
        if ($this->branchId && abs($gap = round($totalDebit - $totalCredit, 2)) >= 0.01) {
            $trialBalance[] = [
                'account_code' => '', 'account_name' => self::INTER_BRANCH, 'account_type' => 'liabilities', 'opening_balance' => 0.0,
                'debit_balance' => max(-$gap, 0.0), 'credit_balance' => max($gap, 0.0), 'net_balance' => $gap,
            ];
            $totalDebit = $totalCredit = max($totalDebit, $totalCredit);
        }

        return [
            'period' => $period,
            'start_date' => $startDate?->toDateString(),
            'end_date' => $endDate?->toDateString(),
            'accounts' => $trialBalance,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'is_balanced' => abs($totalDebit - $totalCredit) < 0.01,
        ];
    }

    /**
     * Generate Balance Sheet
     */
    public function getBalanceSheet(?FiscalPeriod $period = null, ?Carbon $date = null): array
    {
        $period = $period ?? ($date ? null : FiscalPeriod::getCurrentPeriod());
        $date = $date ?? ($period ? $period->end_date : now());

        // الميزانية تراكمية: كل القيود المرحّلة حتى التاريخ
        // Assets
        $sums = $this->ledgerSums(null, $date);
        $assets = $this->getAccountsByType('assets', $sums);
        $currentAssets = array_filter($assets, fn ($a) => preg_match('/^1[1-4]|^10|نقد|بنك|صندوق|عملاء|ذمم|عهد|سلف|مخزون/u', $a['account_code'].' ') || preg_match('/نقد|بنك|صندوق|عملاء|ذمم|عهد|سلف|مخزون/u', $a['account_name']));
        $fixedAssets = array_filter($assets, fn ($a) => ! in_array($a, $currentAssets));

        // Liabilities
        $liabilities = $this->getAccountsByType('liabilities', $sums);
        $currentLiabilities = $liabilities; // Simplified

        // Equity
        $equity = $this->getAccountsByType('equity', $sums);

        // Calculate retained earnings (Revenue - Expenses)
        $revenue = $this->getAccountsByType('revenue', $sums);
        $expenses = $this->getAccountsByType('expenses', $sums);

        // إيراد/مصروف أثره «حقوق الملكية» يظهر باسمه ضمنها ولا يدخل الأرباح المحتجزة
        $direct = fn (array $a) => $a['statement_impact'] === 'equity_changes';
        foreach (array_filter($revenue, $direct) as $a) {
            $equity[] = $a;
        }
        foreach (array_filter($expenses, $direct) as $a) {
            $equity[] = ['net_balance' => -$a['net_balance']] + $a;
        }
        $revenue = array_filter($revenue, fn ($a) => ! $direct($a));
        $expenses = array_filter($expenses, fn ($a) => ! $direct($a));

        // تقرير الفرع يغطيه سطر جاري الفروع
        $difference = $this->branchId ? 0.0 : $this->openingBalanceDifference();
        if (abs($difference) > 0.01) {
            $equity[] = ['account_code' => '', 'account_name' => 'فرق الأرصدة الافتتاحية', 'net_balance' => $difference, 'statement_impact' => 'balance_sheet'];
        }

        $totalRevenue = collect($revenue)->sum('net_balance');
        $totalExpenses = collect($expenses)->sum('net_balance');
        $netIncome = $totalRevenue - $totalExpenses;

        $totalAssets = collect($assets)->sum('net_balance');
        $totalLiabilities = collect($liabilities)->sum('net_balance');
        $totalEquity = collect($equity)->sum('net_balance') + $netIncome;
        if ($this->branchId && abs($gap = round($totalAssets - $totalLiabilities - $totalEquity, 2)) >= 0.01) {
            $equity[] = ['account_code' => '', 'account_name' => self::INTER_BRANCH, 'net_balance' => $gap, 'statement_impact' => 'balance_sheet'];
            $totalEquity += $gap;
        }

        return [
            'date' => $date->toDateString(),
            'period' => $period,
            'assets' => [
                'current' => array_values($currentAssets),
                'fixed' => array_values($fixedAssets),
                'total' => $totalAssets,
            ],
            'liabilities' => [
                'current' => array_values($currentLiabilities),
                'total' => $totalLiabilities,
            ],
            'equity' => [
                'accounts' => $equity,
                'retained_earnings' => $netIncome,
                'total' => $totalEquity,
            ],
            'total_liabilities_equity' => $totalLiabilities + $totalEquity,
            'is_balanced' => abs($totalAssets - ($totalLiabilities + $totalEquity)) < 0.01,
        ];
    }

    /**
     * Generate Income Statement
     */
    public function getIncomeStatement(?FiscalPeriod $period = null, ?Carbon $startDate = null, ?Carbon $endDate = null, bool $withTrend = true): array
    {
        // تاريخان صريحان لهما الأولوية على الفترة
        if (! $startDate || ! $endDate) {
            $period = $period ?? FiscalPeriod::getCurrentPeriod();
            // شركة لم تُنشئ فترات محاسبية بعد: الشهر الحالي
            $startDate = $period?->start_date ?? now()->startOfMonth();
            $endDate = $period?->end_date ?? now()->endOfMonth();
        }

        $inIncome = fn ($a) => $a->statement_impact !== 'equity_changes';

        $revenueAccounts = $this->activeAccounts()->filter(fn ($a) => ($a->account_type === 'revenue' || $a->category === 'Revenue') && $inIncome($a));

        $sums = $this->ledgerSums($startDate, $endDate, false);
        $revenue = [];
        $totalRevenue = 0;

        foreach ($revenueAccounts as $account) {
            $balance = $this->movementOf($account, $sums);
            if (abs($balance) > 0.01) {
                $revenue[] = [
                    'account_code' => $account->account_code,
                    'account_name' => $account->account_name,
                    'amount' => $balance,
                ];
                $totalRevenue += $balance;
            }
        }

        // Expenses
        $expenseAccounts = $this->activeAccounts()->filter(fn ($a) => ($a->account_type === 'expenses' || $a->category === 'Expense') && $inIncome($a));

        $expenses = [];
        $totalExpenses = 0;

        foreach ($expenseAccounts as $account) {
            $balance = $this->movementOf($account, $sums);
            if (abs($balance) > 0.01) {
                $expenses[] = [
                    'account_code' => $account->account_code,
                    'account_name' => $account->account_name,
                    'amount' => $balance, // السالب مصروف رصيده دائن (عكس أو زيادة جرد): يخفض المصروفات
                ];
                $totalExpenses += $balance;
            }
        }

        $netIncome = $totalRevenue - $totalExpenses;

        return [
            'period' => $period,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'revenue' => [
                'items' => $revenue,
                'total' => $totalRevenue,
            ],
            'expenses' => [
                'items' => $expenses,
                'total' => $totalExpenses,
            ],
            'net_income' => $netIncome,
            'gross_profit' => $totalRevenue,
            'operating_income' => $netIncome,
            /** Posted journal activity by calendar month (same sign rules as line balances); may differ slightly from period snapshot totals when a fiscal period is used. */
            'monthly_trend' => $withTrend ? $this->buildIncomeStatementMonthlyTrend($revenueAccounts, $expenseAccounts, $startDate->copy(), $endDate->copy()) : [],
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, ChartOfAccount>  $revenueAccounts
     * @param  \Illuminate\Support\Collection<int, ChartOfAccount>  $expenseAccounts
     * @return list<array{month: string, label: string, revenue: float, expenses: float, net: float}>
     */
    protected function buildIncomeStatementMonthlyTrend($revenueAccounts, $expenseAccounts, Carbon $startDate, Carbon $endDate): array
    {
        $revIds = $revenueAccounts->pluck('id')->all();
        $expIds = $expenseAccounts->pluck('id')->all();
        $allIds = array_values(array_unique(array_merge($revIds, $expIds)));

        if ($allIds === []) {
            return [];
        }

        $accounts = $revenueAccounts->concat($expenseAccounts)->unique('id')->keyBy('id');
        $rows = $this->monthlySums($startDate, $endDate, false)->whereIn('account_id', $allIds);
        $buckets = [];
        foreach ($rows as $row) {
            $net = $this->journalLineNetAmount($accounts[$row->account_id], (float) $row->debit, (float) $row->credit);
            foreach (['revenue' => $revIds, 'expenses' => $expIds] as $side => $ids) {
                if (in_array($row->account_id, $ids)) {
                    $buckets[$row->ym][$side] = ($buckets[$row->ym][$side] ?? 0) + $net;
                }
            }
        }

        $trend = [];
        $cursor = $startDate->copy()->startOfMonth();
        $endMonth = $endDate->copy()->endOfMonth();

        while ($cursor->lte($endMonth)) {
            $ym = $cursor->format('Y-m');
            $rev = round((float) ($buckets[$ym]['revenue'] ?? 0), 2);
            $exp = round((float) ($buckets[$ym]['expenses'] ?? 0), 2);
            $trend[] = [
                'month' => $ym,
                'label' => $cursor->format('m/Y'),
                'revenue' => $rev,
                'expenses' => $exp,
                'net' => round($rev - $exp, 2),
            ];
            $cursor->addMonth();
        }

        return $trend;
    }

    protected function journalLineNetAmount(ChartOfAccount $account, float $debit, float $credit): float
    {
        if ($account->normal_balance === 'Debit') {
            return $debit - $credit;
        }

        return $credit - $debit;
    }

    /**
     * Generate Cash Flow Statement
     */
    public function getCashFlow(?FiscalPeriod $period = null, ?Carbon $startDate = null, ?Carbon $endDate = null): array
    {
        // تاريخان صريحان لهما الأولوية على الفترة
        if (! $startDate || ! $endDate) {
            $period = $period ?? FiscalPeriod::getCurrentPeriod();
            // شركة لم تُنشئ فترات محاسبية بعد: الشهر الحالي
            $startDate = $period?->start_date ?? now()->startOfMonth();
            $endDate = $period?->end_date ?? now()->endOfMonth();
        }

        // Investing Activities
        $investingActivities = $this->getCashFlowInvesting($startDate, $endDate);

        // Financing Activities
        $financingActivities = $this->getCashFlowFinancing($startDate, $endDate);

        $otherNet = (float) $this->activityMovements('other', $startDate, $endDate)->sum('amount');

        // الختامي = رصيد النقدية الفعلي، والتشغيل = التغير ناقص الاستثمار والتمويل والأخرى
        $openingBalance = $this->cashBalance($startDate->copy()->subDay());
        $closingBalance = $this->cashBalance($endDate);
        $netIncome = $this->getIncomeStatement($period, $startDate, $endDate, false)['net_income'];
        $operating = $closingBalance - $openingBalance - $investingActivities['net'] - $financingActivities['net'] - $otherNet;
        $operatingActivities = [
            'net_income' => $netIncome,
            'adjustments' => [],
            'net' => $operating,
        ];

        return [
            'period' => $period,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'opening_balance' => $openingBalance,
            'operating_activities' => $operatingActivities,
            'investing_activities' => $investingActivities,
            'financing_activities' => $financingActivities,
            'other_activities' => ['net' => $otherNet],
            'net_change' => $closingBalance - $openingBalance,
            'closing_balance' => $closingBalance,
        ];
    }

    /**
     * أداء كل فرع والمركز المالي المجمع: النشاط من حركة الفترة، والأرصدة في نهايتها.
     *
     * @return array{rows: list<array<string, mixed>>, total: array<string, float>}
     */
    public function getBranchPerformance(Carbon $startDate, Carbon $endDate): array
    {
        $accounts = $this->activeAccounts()->keyBy('id');
        $cash = array_flip($this->cashAccounts()->modelKeys());
        $figures = ['revenue' => 0.0, 'expenses' => 0.0, 'net' => 0.0, 'cash' => 0.0, 'receivable' => 0.0, 'payable' => 0.0];
        $rows = [];
        $add = function (?int $branch, string $key, float $amount) use (&$rows, $figures) {
            $rows[$branch ?? 0] ??= $figures;
            $rows[$branch ?? 0][$key] += $amount;
        };
        $balanceKey = fn (ChartOfAccount $a) => match (true) {
            isset($cash[$a->id]) => 'cash',
            $a->account_type === 'assets' && str_starts_with($a->account_code, '1200') => 'receivable',
            $a->account_type === 'liabilities' && str_starts_with($a->account_code, '2100') => 'payable',
            default => null,
        };
        $byBranch = fn (?Carbon $from) => $this->postedLines($from, $endDate, $from === null)->groupBy('l.branch_id', 'l.account_id')
            ->selectRaw('l.branch_id, l.account_id, SUM(l.debit_amount) as debit, SUM(l.credit_amount) as credit')->get();

        foreach ($byBranch($startDate) as $r) {
            $account = $accounts->get($r->account_id);
            if ($account && in_array($account->account_type, ['revenue', 'expenses'], true) && $account->statement_impact !== 'equity_changes') {
                $add($r->branch_id, $account->account_type, $this->journalLineNetAmount($account, (float) $r->debit, (float) $r->credit));
            }
        }
        foreach ($byBranch(null) as $r) {
            $account = $accounts->get($r->account_id);
            if ($account && $key = $balanceKey($account)) {
                $add($r->branch_id, $key, $this->journalLineNetAmount($account, (float) $r->debit, (float) $r->credit));
            }
        }
        foreach ($accounts as $account) {
            if ((float) $account->opening_balance && $key = $balanceKey($account)) {
                $branch = FinanceBranch::ofMoneyAccount($account->id);
                if (! $this->branchId || $branch === $this->branchId) {
                    $add($branch, $key, (float) $account->opening_balance);
                }
            }
        }

        $names = \App\Models\Branch::query()->when($this->branchId, fn ($q) => $q->whereKey($this->branchId))->orderBy('name')->pluck('name', 'id');
        $result = [];
        foreach ($names->all() + (isset($rows[0]) ? [0 => 'بدون فرع'] : []) + array_fill_keys(array_keys($rows), 'فرع محذوف') as $id => $name) {
            $row = $rows[$id] ?? $figures;
            $row['net'] = $row['revenue'] - $row['expenses'];
            $result[] = ['id' => $id ?: null, 'name' => $name] + array_map(fn ($v) => round($v, 2), $row);
        }

        return ['rows' => $result, 'total' => collect($figures)->map(fn ($v, $key) => round(array_sum(array_column($result, $key)), 2))->all()];
    }

    /**
     * Generate Accounts Receivable Aging Report
     */
    public function getAccountsReceivableAging(?Carbon $date = null): array
    {
        $date = $date ?? now();

        $invoices = Invoice::whereIn('status', ['sent', 'partially_paid', 'overdue'])
            ->whereDate('invoice_date', '<=', $date)
            ->when($this->branchId, fn ($q) => $this->inBranch($q, 'invoice'))
            // shortcut: الفواتير المسددة بالكامل بعد التاريخ تُستبعد بحالتها؛ حساب تاريخي كامل يحتاج سجل حالات
            ->withSum(['payments as paid_total' => fn ($q) => $q->where('status', 'completed')
                ->whereDate('payment_date', '<=', $date)], 'amount')
            ->withCredited($date)
            ->toBase()->get();
        $day = strtotime($date->toDateString().' UTC');

        $aging = [];
        $totalByAge = [
            'not_due' => 0,      // لم يحل موعده
            'current' => 0,      // 0-30 days
            '31_60' => 0,        // 31-60 days
            '61_90' => 0,        // 61-90 days
            'over_90' => 0,      // Over 90 days
        ];

        foreach ($invoices as $invoice) {
            // المبالغ بعملة الفاتورة، والتقرير بالجنيه بسعرها
            $egp = fn ($amount) => round((float) $amount * (float) $invoice->exchange_rate, 2);
            $total = $egp($invoice->total);
            $paid = $egp($invoice->paid_total);
            $credited = $egp($invoice->credited_total);
            $remaining = round($total - $credited - $paid, 2);

            if ($remaining <= 0) {
                continue;
            }

            $due = substr($invoice->due_date, 0, 10);
            $daysPastDue = intdiv($day - strtotime($due.' UTC'), 86400);
            $ageCategory = $daysPastDue < 0 ? 'not_due' : 'current';
            if ($daysPastDue > 90) {
                $ageCategory = 'over_90';
            } elseif ($daysPastDue > 60) {
                $ageCategory = '61_90';
            } elseif ($daysPastDue > 30) {
                $ageCategory = '31_60';
            }

            $aging[] = [
                'invoice_number' => $invoice->invoice_number,
                'client_name' => $invoice->client_name,
                'invoice_date' => substr((string) $invoice->invoice_date, 0, 10),
                'due_date' => $due,
                'total' => $total,
                'credited' => $credited,
                'paid' => $paid,
                'remaining' => $remaining,
                'days_past_due' => $daysPastDue,
                'age_category' => $ageCategory,
            ];

            $totalByAge[$ageCategory] += $remaining;
        }

        return [
            'date' => $date->toDateString(),
            'invoices' => $aging,
            'totals' => $totalByAge,
            'grand_total' => array_sum($totalByAge),
        ];
    }

    /**
     * Generate Accounts Payable Aging Report
     */
    public function getAccountsPayableAging(?Carbon $date = null): array
    {
        return app(InventoryPostingService::class)->payableAging($date ?? now(), $this->branchId);
    }

    /**
     * كشف حساب العميل: فواتير (مدين)، مدفوعات وائتمانات (دائن)، رصيد متراكم
     */
    public function getClientStatement(int $clientId, ?Carbon $startDate = null, ?Carbon $endDate = null): array
    {
        $client = Client::find($clientId);
        if (! $client) {
            throw new \InvalidArgumentException('العميل غير موجود.');
        }

        $startDate = $startDate ?? now()->startOfMonth();
        $endDate = $endDate ?? now()->endOfMonth();

        $transactions = [];

        // فواتير العميل حتى نهاية الفترة (استبعاد الملغاة)
        $invoices = Invoice::where('client_id', $clientId)
            ->whereNotIn('status', ['cancelled', 'draft'])
            ->where('invoice_date', '<=', $endDate)
            ->orderBy('invoice_date')
            ->orderBy('id')
            ->get();

        foreach ($invoices as $inv) {
            $date = $inv->invoice_date?->toDateString() ?? $inv->created_at->toDateString();
            $transactions[] = [
                'date' => $date,
                'type' => 'invoice',
                'reference' => $inv->invoice_number,
                'description' => 'فاتورة رقم '.$inv->invoice_number,
                'debit' => $inv->toEgp($inv->total),
                'credit' => 0.0,
                'balance' => null,
            ];
        }

        // مدفوعات العميل (المكتملة فقط)
        $payments = Payment::with(['counterAccount:id,account_type', 'invoice'])->where('client_id', $clientId)
            ->where('status', 'completed')
            ->where('payment_date', '<=', $endDate)
            ->orderBy('payment_date')
            ->orderBy('id')
            ->get();

        // رسوم يحمّلها workflowCharges على العميل: دفعتها لا يقابلها مدين ثانٍ
        $workflow = app(\App\Services\ClientWorkflowService::class);
        $charged = array_filter([
            'visit-fee-'.$workflow->visitFeeRow($client)?->id,
            'price-3d-'.$workflow->price3dRow($client)?->id,
        ]);

        foreach ($payments as $pay) {
            $date = $pay->payment_date?->toDateString() ?? $pay->created_at->toDateString();
            // دفعة بلا فاتورة (معاينة، عرض 3D) إيراد مباشر: يقابلها مدين حتى لا يظهر العميل دائناً
            // أما ما قُيّد على حساب غير نتائج (ذمة، أمانات) فهو له فعلاً
            $direct = ! $pay->counter_account_id || in_array($pay->counterAccount?->account_type, ['revenue', 'expenses'], true);
            if (! $pay->invoice_id && ! $pay->is_advance && $direct && ! in_array($pay->idempotency_key, $charged, true)) {
                $transactions[] = [
                    'date' => $date,
                    'type' => 'invoice',
                    'reference' => $pay->payment_number,
                    'description' => $pay->description ?: 'خدمة محصلة بدون فاتورة',
                    'debit' => $pay->settledEgp(),
                    'credit' => 0.0,
                    'balance' => null,
                ];
            }
            $transactions[] = [
                'date' => $date,
                'type' => 'payment',
                'reference' => $pay->payment_number,
                'description' => 'مدفوعة رقم '.$pay->payment_number.($pay->invoice_number ? ' - فاتورة '.$pay->invoice_number : (str_starts_with((string) $pay->idempotency_key, 'visit-fee-') || str_starts_with((string) $pay->idempotency_key, 'price-3d-') ? ' - '.$pay->description : '')),
                'debit' => 0.0,
                'credit' => $pay->settledEgp(),
                'balance' => null,
            ];
        }

        // أتعاب ملفات العميل ودفعاتها (جدول مستقل عن فواتير المالية)
        $ofClient = fn ($q) => $q->where('client_id', $clientId);
        foreach (ClientFileInvoice::whereHas('clientFile', $ofClient)->whereNotIn('status', ['cancelled', 'draft'])->get() as $inv) {
            $transactions[] = [
                'date' => ($inv->invoice_date ?? $inv->created_at)->toDateString(),
                'type' => 'invoice',
                'reference' => $inv->invoice_number,
                'description' => 'فاتورة ملف العميل رقم '.$inv->invoice_number,
                'debit' => (float) $inv->total_amount,
                'credit' => 0.0,
                'balance' => null,
            ];
        }
        foreach (ClientFileInvoicePayment::whereHas('clientFile', $ofClient)->get() as $pay) {
            $transactions[] = [
                'date' => ($pay->payment_date ?? $pay->created_at)->toDateString(),
                'type' => 'payment',
                'reference' => $pay->payment_number,
                'description' => 'مدفوعة رقم '.$pay->payment_number.' - ملف العميل',
                'debit' => 0.0,
                'credit' => (float) $pay->amount,
                'balance' => null,
            ];
        }
        array_push($transactions, ...$this->workflowCharges($client, $endDate));

        // إشعارات ائتمان المعتمدة أو المطبقة
        $creditNotes = CreditNote::where('client_id', $clientId)
            ->whereIn('status', ['approved', 'applied'])
            ->where('issue_date', '<=', $endDate)
            ->orderBy('issue_date')
            ->orderBy('id')
            ->get();

        foreach ($creditNotes as $cn) {
            $date = $cn->issue_date?->toDateString() ?? $cn->created_at->toDateString();
            $transactions[] = [
                'date' => $date,
                'type' => 'credit_note',
                'reference' => $cn->credit_note_number,
                'description' => 'إشعار ائتمان '.$cn->credit_note_number.($cn->reason ? ' - '.$cn->reason : ''),
                'debit' => 0.0,
                'credit' => $cn->toEgp($cn->amount),
                'balance' => null,
            ];
        }

        // ترتيب حسب التاريخ ثم حسب النوع (فاتورة قبل مدفوعة في نفس اليوم)
        usort($transactions, function ($a, $b) {
            $c = strcmp($a['date'], $b['date']);
            if ($c !== 0) {
                return $c;
            }
            $order = ['invoice' => 0, 'service' => 0, 'payment' => 1, 'credit_note' => 2];

            return ($order[$a['type']] ?? 3) <=> ($order[$b['type']] ?? 3);
        });

        // رصيد متراكم
        $runningBalance = 0.0;
        foreach ($transactions as &$t) {
            $runningBalance += $t['debit'] - $t['credit'];
            $t['balance'] = round($runningBalance, 2);
        }
        unset($t);

        // الرصيد الافتتاحي = رصيد كل الحركات قبل startDate
        $openingBalance = 0.0;
        foreach ($transactions as $t) {
            if ($t['date'] < $startDate->toDateString()) {
                $openingBalance = $t['balance'];
            } else {
                break;
            }
        }

        // الحركات ضمن الفترة فقط للعرض
        $transactionsInPeriod = array_filter($transactions, function ($t) use ($startDate, $endDate) {
            return $t['date'] >= $startDate->toDateString() && $t['date'] <= $endDate->toDateString();
        });
        $transactionsInPeriod = array_values($transactionsInPeriod);

        $closingBalance = $openingBalance;
        foreach ($transactionsInPeriod as $t) {
            $closingBalance += $t['debit'] - $t['credit'];
        }

        return [
            'client' => [
                'id' => $client->id,
                'name' => $client->name,
                'company' => $client->company,
                'email' => $client->email,
                'phone' => $client->phone,
                'address' => $client->address,
            ],
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'opening_balance' => round($openingBalance, 2),
            'transactions' => $transactionsInPeriod,
            'total_debit' => round(collect($transactionsInPeriod)->sum('debit'), 2),
            'total_credit' => round(collect($transactionsInPeriod)->sum('credit'), 2),
            'closing_balance' => round($closingBalance, 2),
        ];
    }

    /**
     * رسوم المعاينة وعرض سعر 3D: تُسجَّل على العميل بلا فاتورة. تحصيل المعاينة الذي لم يؤكده المحاسب ليست له دفعة بعد فيظهر هنا.
     */
    private function workflowCharges(Client $client, Carbon $endDate): array
    {
        $workflow = app(\App\Services\ClientWorkflowService::class);
        $visit = $workflow->visitFeeRow($client);
        $price = $workflow->price3dRow($client);
        $rows = [];
        $add = function ($row, string $dateKey, string $type, string $description, float $debit, float $credit) use (&$rows, $endDate) {
            $date = $row->meta[$dateKey] ?? $row->assigned_at?->toDateString() ?? $row->created_at->toDateString();
            if ($date <= $endDate->toDateString()) {
                $rows[] = ['date' => $date, 'type' => $type, 'reference' => '', 'description' => $description, 'debit' => $debit, 'credit' => $credit, 'balance' => null];
            }
        };
        if (isset($visit?->meta['fee_amount'])) {
            $fee = (float) $visit->meta['fee_amount'];
            $add($visit, 'fee_at', 'service', 'رسوم معاينة', $fee, 0.0);
            if (empty($visit->meta['fee_confirmed_at'])) {
                $add($visit, 'fee_at', 'payment', 'رسوم معاينة محصّلة مع المهندس - بانتظار تأكيد المحاسب', 0.0, $fee);
            }
        }
        if ($price) {
            $add($price, 'price_at', 'service', 'عرض سعر 3D', (float) $price->meta['price_amount'], 0.0);
        }
        // الدفعة المقدمة دائنة من يوم تحصيلها، وفاتورة المستخلص بعد خصمها: ما استُرد منها يُسوّى هنا
        $claims = \App\Models\Finance\ProgressClaim::where('direction', 'client')->where('client_id', $client->id)->where('status', 'approved')
            ->where('advance_deduction', '>', 0)->whereDate('claim_date', '<=', $endDate)->get();
        foreach ($claims as $claim) {
            $rows[] = ['date' => $claim->claim_date->toDateString(), 'type' => 'service', 'reference' => $claim->number,
                'description' => 'أعمال مسددة من الدفعة المقدمة - مستخلص '.$claim->number, 'debit' => $claim->advance_deduction, 'credit' => 0.0, 'balance' => null];
        }

        return $rows;
    }

    /**
     * General Ledger: lines for one account with date, description, debit, credit, running balance.
     */
    public function getGeneralLedger(
        int $accountId,
        ?FiscalPeriod $period = null,
        ?Carbon $startDate = null,
        ?Carbon $endDate = null,
        ?int $analysisId = null,
        array $filters = []
    ): array {
        $account = $this->chartOfAccountsQuery()->whereKey($accountId)->first();
        if (! $account) {
            throw new \InvalidArgumentException('الحساب غير موجود.');
        }

        // الفترة الحالية افتراضية فقط عند عدم تحديد نطاق تاريخ
        if (! $period && ! ($startDate && $endDate)) {
            $period = FiscalPeriod::getCurrentPeriod();
        }
        if ($period) {
            $startDate = $period->start_date;
            $endDate = $period->end_date;
        }
        if (! $startDate || ! $endDate) {
            throw new \Exception('يجب تحديد فترة محاسبية أو نطاق تاريخ');
        }

        // التحليل العام يشمل ما تحته من تحليل خاص
        $analysis = $analysisId
            ? AccountAnalysis::with('parent')->where('account_id', $accountId)->findOrFail($analysisId)
            : null;
        $analysisIds = $analysis
            ? AccountAnalysis::where('parent_id', $analysis->id)->pluck('id')->push($analysis->id)->all()
            : null;
        // الحساب الرئيسي يشمل كل ما تحته من حسابات
        $children = collect();
        for ($parents = [$accountId]; $parents !== [];) {
            $level = $this->chartOfAccountsQuery()->whereIn('parent_account_id', $parents)->get();
            $children = $children->concat($level);
            $parents = $level->pluck('id')->all();
        }
        $accounts = $children->concat([$account])->keyBy('id');

        $costCenterId = (int) ($filters['cost_center_id'] ?? 0) ?: null;
        $supplierId = (int) ($filters['supplier_id'] ?? 0) ?: null;
        $clientId = (int) ($filters['client_id'] ?? 0) ?: null;
        $accountLines = fn (?Carbon $from, Carbon $to) => $this->postedLines($from, $to)
            ->whereIn('l.account_id', $accounts->keys())
            ->when($analysisIds, fn ($q) => $q->whereIn('l.analysis_id', $analysisIds))
            ->when($costCenterId, fn ($q) => $q->where('l.cost_center_id', $costCenterId))
            // طرف المورد قد يكون على بند آخر في نفس القيد (مصروف أو نقدية)
            ->when($supplierId, fn ($q) => $q->where(fn ($w) => $w->where('l.supplier_id', $supplierId)
                ->orWhere(fn ($o) => $o->whereNull('l.supplier_id')->whereIn('journal_entries.id', DB::table('journal_entry_lines')->where('supplier_id', $supplierId)->select('journal_entry_id')))))
            ->when($clientId, fn ($q) => $this->whereClient($q, $clientId));

        $lines = $accountLines($startDate, $endDate)
            ->orderBy('journal_entries.entry_date')->orderBy('journal_entries.id')->orderBy('l.id')
            ->get(['journal_entries.id as entry_id', 'journal_entries.entry_date', 'journal_entries.entry_number', 'journal_entries.description as entry_description', 'l.description', 'l.debit_amount', 'l.credit_amount', 'l.account_id']);

        $before = $accountLines(null, $startDate->copy()->subDay())->selectRaw('SUM(l.debit_amount) as debit, SUM(l.credit_amount) as credit')->first();
        // رصيد الحساب الافتتاحي غير موزع على التحليلات: مع التحليل يُحسب من قيوده السابقة فقط
        $openingBalance = ($analysis || $costCenterId || $supplierId || $clientId ? 0 : $accounts->sum(
            fn (ChartOfAccount $a) => ($a->normal_balance === $account->normal_balance ? 1 : -1) * $this->openingOf($a)
        ))
            + $this->journalLineNetAmount($account, (float) $before->debit, (float) $before->credit);

        $runningBalance = $openingBalance;
        $entries = [];

        $methods = JournalEntry::paymentMethodLabels($lines->pluck('entry_id'));

        foreach ($lines as $line) {
            $debit = (float) $line->debit_amount;
            $credit = (float) $line->credit_amount;

            if ($account->normal_balance === 'Debit') {
                $runningBalance += $debit - $credit;
            } else {
                $runningBalance += $credit - $debit;
            }

            $entries[] = [
                'entry_id' => $line->entry_id,
                'date' => substr((string) $line->entry_date, 0, 10),
                'entry_number' => $line->entry_number,
                'description' => $line->description ?: $line->entry_description,
                'account' => (int) $line->account_id === $accountId ? null : $accounts[$line->account_id]->account_code.' '.$accounts[$line->account_id]->account_name,
                'payment_method' => $methods[$line->entry_id] ?? null,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => round($runningBalance, 2),
            ];
        }

        return [
            'account' => [
                'id' => $account->id,
                'account_code' => $account->account_code,
                'account_name' => $account->account_name,
                'account_type' => $account->account_type,
                'normal_balance' => $account->normal_balance,
            ],
            'analysis_label' => $analysis?->label,
            'period' => $period,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'opening_balance' => round($openingBalance, 2),
            'entries' => $entries,
            'total_debit' => round(array_sum(array_column($entries, 'debit')), 2),
            'total_credit' => round(array_sum(array_column($entries, 'credit')), 2),
            'closing_balance' => round($runningBalance, 2),
        ];
    }

    /** حركة العميل: بند مسمى باسمه، أو قيد من مستنداته (ومعكوسها)، أو على مركز تكلفة أحد مشاريعه. */
    private function whereClient(\Illuminate\Database\Query\Builder $query, int $clientId): \Illuminate\Database\Query\Builder
    {
        $sources = ['invoice' => 'invoices', 'payment' => 'payments', CreditNote::class => 'credit_notes'];
        $documents = DB::table('journal_entries')->where(function ($q) use ($sources, $clientId) {
            foreach ($sources as $type => $table) {
                $q->orWhere(fn ($w) => $w->where('reference_type', $type)
                    ->whereIn('reference_id', DB::table($table)->select('id')->where('client_id', $clientId)));
            }
        })->pluck('id');
        $documents = $documents->merge(DB::table('journal_entries')->where('reference_type', 'journal_entry_reversal')->whereIn('reference_id', $documents)->pluck('id'));
        $centers = DB::table('cost_centers')->whereIn('project_id', DB::table('projects')->where('client_id', $clientId)->select('id'))->pluck('id');

        return $query->where(fn ($w) => $w->where('l.client_id', $clientId)
            ->orWhereIn('journal_entries.id', $documents)
            ->orWhereIn('l.cost_center_id', $centers));
    }

    /** إجماليات تقرير المصروفات فقط، الأعلى أولاً. */
    public function expensesByCategory(Carbon $startDate, Carbon $endDate): \Illuminate\Support\Collection
    {
        return $this->inBranch($this->expensesIn($startDate, $endDate), 'expense')->toBase()
            ->groupBy('category')->selectRaw('category, COUNT(*) as count, SUM(amount * exchange_rate) as total')->orderByDesc('total')->get();
    }

    private function expensesIn(Carbon $startDate, Carbon $endDate): Builder
    {
        return Expense::whereBetween('expense_date', [$startDate->toDateString(), $endDate->copy()->endOfDay()->toDateTimeString()])
            ->whereIn('status', ['approved', 'paid']);
    }

    /**
     * Generate Expense Report
     */
    public function getExpenseReport(?FiscalPeriod $period = null, ?Carbon $startDate = null, ?Carbon $endDate = null, ?int $projectId = null, ?int $departmentId = null): array
    {
        // تاريخان صريحان لهما الأولوية على الفترة
        if (! $startDate || ! $endDate) {
            $period = $period ?? FiscalPeriod::getCurrentPeriod();
            $startDate = $period?->start_date;
            $endDate = $period?->end_date;
        }

        if (! $startDate || ! $endDate) {
            return [
                'by_category' => [],
                'by_project' => [],
                'by_department' => [],
                'by_payment_method' => [],
                'total' => 0,
            ];
        }

        $query = $this->inBranch($this->expensesIn($startDate, $endDate), 'expense');

        if ($projectId) {
            $query->where('project_id', $projectId);
        }

        if ($departmentId) {
            $query->where('department_id', $departmentId);
        }

        $expenses = $query->with(['account', 'project', 'department'])->get();

        $egp = fn (Expense $e) => $e->toEgp($e->amount);

        // Group by category
        $byCategory = $expenses->groupBy('category')->map(function ($group) use ($egp) {
            return [
                'category' => $group->first()->category,
                'count' => $group->count(),
                'total' => $group->sum($egp),
                'expenses' => $group->map(fn ($e) => [
                    'id' => $e->id,
                    'expense_number' => $e->expense_number,
                    'description' => $e->description,
                    'amount' => $egp($e),
                    'date' => $e->expense_date?->toDateString() ?? '',
                    'payment_method' => $e->payment_method,
                ])->values(),
            ];
        })->values();

        $byPaymentMethod = $expenses->groupBy(fn ($e) => $e->payment_method ?? '')->map(fn ($group) => [
            'payment_method' => $group->first()->payment_method,
            'label' => $group->first()->payment_method ? $group->first()->payment_method_label : 'غير محدد',
            'count' => $group->count(),
            'total' => $group->sum($egp),
        ])->values();

        // Group by project
        $byProject = $expenses->whereNotNull('project_id')
            ->groupBy('project_id')
            ->map(function ($group) use ($egp) {
                $project = $group->first()->project;

                return [
                    'project_id' => $project?->id,
                    'project_name' => $project?->name,
                    'total' => $group->sum($egp),
                    'count' => $group->count(),
                ];
            })->values();

        // Group by department
        $byDepartment = $expenses->whereNotNull('department_id')
            ->groupBy('department_id')
            ->map(function ($group) use ($egp) {
                $department = $group->first()->department;

                return [
                    'department_id' => $department?->id,
                    'department_name' => $department?->name,
                    'total' => $group->sum($egp),
                    'count' => $group->count(),
                ];
            })->values();

        return [
            'period' => $period,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'total_expenses' => $expenses->sum($egp),
            'total_count' => $expenses->count(),
            'by_category' => $byCategory,
            'by_project' => $byProject,
            'by_department' => $byDepartment,
            'by_payment_method' => $byPaymentMethod,
        ];
    }

    private const PROFITABILITY_METHODOLOGY = 'الربحية = المحصّل فعلياً من العميل في الفترة (دفعات كاملة وجزئية ودفعات فواتير ملفات العملاء) − (مصاريف المشروع المعتمدة/المدفوعة + مصروفات العهد + المرتبات + المواد والتكاليف الأخرى المرحّلة على مركز تكلفة المشروع + ضريبة ورسوم الفواتير). الهامش = الربح ÷ صافي الإيراد التشغيلي (قبل الضريبة). «الموازنة» و«فعليها» لمركز تكلفة المشروع عن مدة الموازنة نفسها.';

    private const EXPENSE_PROJECT = 'COALESCE(expenses.project_id, (SELECT cc.project_id FROM cost_centers cc WHERE cc.id = expenses.cost_center_id))';

    private function directExpenseQuery(Carbon $startDate, Carbon $endDate): Builder
    {
        return Expense::query()
            ->whereBetween('expense_date', [$startDate->toDateString(), $endDate->copy()->endOfDay()->toDateTimeString()])
            ->whereIn('status', ['approved', 'paid']);
    }

    /** مصروفات جدول المصروفات لكل مشروع: بمشروعها، وإلا بمشروع مركز تكلفتها (مرة واحدة). */
    private function projectDirectExpenses(Carbon $startDate, Carbon $endDate, ?int $projectId): \Illuminate\Support\Collection
    {
        $project = self::EXPENSE_PROJECT;

        $rows = $this->directExpenseQuery($startDate, $endDate)
            ->selectRaw("{$project} as project_id, amount * exchange_rate as amount")
            ->toBase();

        // grouped from a subquery: MySQL ONLY_FULL_GROUP_BY rejects grouping by the correlated expression itself
        return DB::query()->fromSub($rows, 'e')
            ->whereNotNull('project_id')
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->groupBy('project_id')
            ->selectRaw('project_id, SUM(amount) as expenses')
            ->get()
            ->keyBy('project_id');
    }

    /**
     * التكلفة الفعلية الكلية لكل مشروع (نفس حساب تقرير الربحية): المصروفات + المرحّل على مركز التكلفة
     * (مواد مصروفة صافي المرتجع، عهد، مرتبات).
     *
     * @return \Illuminate\Support\Collection<int, float>
     */
    public function projectCostTotals(): \Illuminate\Support\Collection
    {
        [$from, $to] = [Carbon::create(1900, 1, 1), Carbon::create(9999, 12, 31)];
        $direct = $this->projectDirectExpenses($from, $to, null);
        $ledger = $this->projectLedgerCosts($from, $to, null);

        return $direct->keys()->merge($ledger->keys())->unique()->mapWithKeys(fn ($id) => [
            $id => round((float) ($direct->get($id)->expenses ?? 0) + (float) ($ledger->get($id)->total ?? 0), 2),
        ]);
    }

    /**
     * تكاليف المشاريع المرحّلة على مراكز تكلفتها: عهد ومرتبات ومواد وغيرها.
     * قيود جدول المصروفات مستبعدة لأنها محسوبة من الجدول نفسه.
     */
    private function projectLedgerCosts(Carbon $startDate, Carbon $endDate, ?int $projectId): \Illuminate\Support\Collection
    {
        $reference = self::LEDGER_REFERENCE;
        $net = self::LEDGER_NET;

        return $this->ledgerCostQuery($startDate, $endDate, $projectId)
            ->groupBy('c.project_id')
            ->selectRaw("c.project_id, SUM({$net}) as total")
            ->selectRaw("SUM(CASE WHEN {$reference} IN (?, ?) THEN {$net} ELSE 0 END) as custody", [Custody::class, CustodyExpense::class])
            ->selectRaw("SUM(CASE WHEN {$reference} = 'salary' THEN {$net} ELSE 0 END) as salaries")
            ->toBase()
            ->get()
            ->keyBy('project_id');
    }

    // القيد العكسي يأخذ مرجع القيد الأصلي
    private const LEDGER_REFERENCE = "COALESCE(o.reference_type, journal_entries.reference_type, '')";

    private const LEDGER_NET = 'l.debit_amount - l.credit_amount';

    /** بنود المصروفات المرحّلة على مراكز تكلفة المشاريع. */
    private function ledgerCostQuery(Carbon $startDate, Carbon $endDate, ?int $projectId): Builder
    {
        return JournalEntry::query()
            ->join('journal_entry_lines as l', 'l.journal_entry_id', '=', 'journal_entries.id')
            ->join('chart_of_accounts as a', 'a.id', '=', 'l.account_id')
            ->join('cost_centers as c', 'c.id', '=', 'l.cost_center_id')
            ->leftJoin('journal_entries as o', fn ($j) => $j->on('o.id', '=', 'journal_entries.reference_id')
                ->where('journal_entries.reference_type', '=', 'journal_entry_reversal'))
            ->where('journal_entries.status', 'posted')
            ->where(fn ($q) => $q->whereNull('journal_entries.entry_type')->orWhere('journal_entries.entry_type', '!=', 'Closing'))
            ->whereBetween('journal_entries.entry_date', [$startDate->toDateString(), $endDate->copy()->endOfDay()->toDateTimeString()])
            ->where('a.account_type', 'expenses')
            ->whereNotNull('c.project_id')
            ->when($projectId, fn ($q) => $q->where('c.project_id', $projectId))
            ->whereRaw(self::LEDGER_REFERENCE." != 'expense'");
    }

    private const COST_SOURCES = [
        'expenses' => 'المصروفات', 'materials' => 'الخامات', 'supplier_invoices' => 'فواتير الموردين', 'claims' => 'مستخلصات مقاولي الباطن',
        'salaries' => 'المرتبات', 'trips' => 'الرحلات', 'petty_cash' => 'النثريات', 'custody' => 'العهد', 'manual' => 'قيود يدوية وأخرى',
    ];

    /** تكلفة كل مستخلص مقاول في دفتر المشروع (مصدر claims في التفصيل). @return \Illuminate\Support\Collection<int, float> */
    public function projectClaimCosts(int $projectId): \Illuminate\Support\Collection
    {
        return $this->ledgerCostQuery(Carbon::create(1900, 1, 1), Carbon::create(9999, 12, 31), $projectId)
            ->whereRaw(self::LEDGER_REFERENCE." = 'progress_claim'")
            ->selectRaw('COALESCE(o.reference_id, journal_entries.reference_id) as claim_id, '.self::LEDGER_NET.' as amount')
            ->toBase()->get()->groupBy('claim_id')->map(fn ($g) => round($g->sum('amount'), 2));
    }

    /**
     * تفصيل تكلفة المشروع الفعلية بالمصدر وبنودها؛ من نفس استعلامي projectCostTotals فيتطابق المجموع.
     *
     * @return array{sources: array, lines: array, lines_count: int}
     */
    public function projectCostBreakdown(int $projectId, int $limit = 200): array
    {
        [$from, $to] = [Carbon::create(1900, 1, 1), Carbon::create(9999, 12, 31)];

        $direct = $this->directExpenseQuery($from, $to)->whereRaw(self::EXPENSE_PROJECT.' = ?', [$projectId])
            ->toBase()->get(['expense_date', 'description', DB::raw('amount * exchange_rate as amount')])
            ->map(fn ($e) => ['date' => substr((string) $e->expense_date, 0, 10), 'source' => 'expenses', 'description' => $e->description, 'amount' => (float) $e->amount]);

        $ledger = $this->ledgerCostQuery($from, $to, $projectId)
            ->select(['journal_entries.entry_date', 'journal_entries.description as entry_description', 'l.description'])
            ->selectRaw(self::LEDGER_REFERENCE.' as reference, '.self::LEDGER_NET.' as amount')
            ->toBase()->get()
            ->map(fn ($l) => [
                'date' => substr((string) $l->entry_date, 0, 10),
                'source' => match ($l->reference) {
                    'stock_issue', 'stock_issue_return', 'stock_adjustment' => 'materials',
                    'supplier_invoice' => 'supplier_invoices',
                    'progress_claim' => 'claims',
                    'salary' => 'salaries',
                    'trip' => 'trips',
                    'petty_cash' => 'petty_cash',
                    Custody::class, CustodyExpense::class => 'custody',
                    default => 'manual',
                },
                'description' => $l->description ?: $l->entry_description,
                'amount' => (float) $l->amount,
            ]);

        $lines = $direct->concat($ledger);
        $totals = $lines->groupBy('source')->map(fn ($g) => round($g->sum('amount'), 2));

        return [
            'sources' => collect(self::COST_SOURCES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'amount' => $totals->get($key, 0.0)])->values()->all(),
            'lines' => $lines->sortByDesc('date')->take($limit)
                ->map(fn ($l) => ['source' => self::COST_SOURCES[$l['source']]] + $l)->values()->all(),
            'lines_count' => $lines->count(),
        ];
    }

    /**
     * المحصّل فعلياً لكل مشروع: مدفوعات المالية المكتملة ودفعات فواتير ملفات العملاء بتاريخ الدفع،
     * ثم ما لم تغطه دفعات مسجلة من فاتورة حالتها «مدفوعة» بتاريخها (فلا يتكرر مبلغ).
     */
    private function projectCollections(Carbon $startDate, Carbon $endDate, ?int $projectId): \Illuminate\Support\Collection
    {
        $from = $startDate->toDateString();
        $to = $endDate->toDateString();
        // عميل له مشروع واحد: دفعته بلا مركز تكلفة تُنسب إليه (نفس قاعدة القيد)
        $soleProject = \App\Models\Project::query()->whereNotNull('client_id')->get(['id', 'client_id'])
            ->groupBy('client_id')->filter(fn ($g) => $g->count() === 1)->map(fn ($g) => $g->first()->id);
        $centers = \App\Models\Finance\CostCenter::query()->whereNotNull('project_id')->pluck('project_id', 'id');
        $rows = collect();

        $payments = \App\Models\Finance\Payment::query()->with('invoice')
            ->where('status', 'completed')
            ->whereDate('payment_date', '>=', $from)->whereDate('payment_date', '<=', $to)
            ->get();
        foreach ($payments as $p) {
            $invoice = $p->invoice;
            $amount = $p->toEgp($p->amount);
            $rows->push([
                'project_id' => $invoice?->project_id
                    ?? $centers->get($p->cost_center_id ?? $invoice?->cost_center_id)
                    ?? $soleProject->get($p->client_id),
                'amount' => $amount,
                'tax' => $invoice && (float) $invoice->total > 0 ? $amount * (float) $invoice->tax_amount / (float) $invoice->total : 0,
                'invoice' => $invoice ? 'i'.$invoice->id : null,
            ]);
        }

        $filePayments = \App\Models\ClientFileInvoicePayment::query()->with('clientFile:id,client_id')
            ->whereDate('payment_date', '>=', $from)->whereDate('payment_date', '<=', $to)
            ->get();
        foreach ($filePayments as $p) {
            $rows->push([
                'project_id' => $centers->get($p->cost_center_id) ?? $soleProject->get($p->clientFile?->client_id),
                'amount' => (float) $p->amount,
                'tax' => 0,
                'invoice' => 'f'.$p->client_file_invoice_id,
            ]);
        }

        $invoices = Invoice::query()
            ->whereNotNull('project_id')->where('status', 'paid')
            ->whereDate('invoice_date', '>=', $from)->whereDate('invoice_date', '<=', $to)
            ->withCredited()
            ->get();
        $covered = \App\Models\Finance\Payment::query()->where('status', 'completed')
            ->whereIn('invoice_id', $invoices->pluck('id'))
            ->groupBy('invoice_id')->selectRaw('invoice_id, SUM(amount) as paid')
            ->pluck('paid', 'invoice_id');
        foreach ($invoices as $invoice) {
            $rest = round((float) $invoice->total - (float) $invoice->credited_total - (float) ($covered[$invoice->id] ?? 0), 2);
            if ($rest > 0) {
                $rest = $invoice->toEgp($rest);
                $rows->push([
                    'project_id' => $invoice->project_id,
                    'amount' => $rest,
                    'tax' => (float) $invoice->total > 0 ? $rest * (float) $invoice->tax_amount / (float) $invoice->total : 0,
                    'invoice' => 'i'.$invoice->id,
                ]);
            }
        }

        return $rows->filter(fn ($r) => $r['project_id'] && (! $projectId || (int) $r['project_id'] === $projectId))
            ->groupBy('project_id')
            ->map(fn ($g) => (object) [
                'client_total' => $g->sum('amount'),
                'tax_and_fees' => $g->sum('tax'),
                'invoice_count' => $g->pluck('invoice')->filter()->unique()->count(),
            ]);
    }

    /**
     * موازنة المشروع وفعليها من مركز تكلفته (نفس حساب صفحة الموازنات).
     * موازنة «مشروع» تغني عن موازنات البنود، والسنوية تغني عن أرباع سنتها فلا يتكرر المبلغ.
     *
     * @return array{budget_amount: ?float, budget_actual: ?float}
     */
    private function projectBudget(?\Illuminate\Support\Collection $budgets): array
    {
        if (! $budgets) {
            return ['budget_amount' => null, 'budget_actual' => null];
        }
        $whole = $budgets->where('type', 'project');
        $budgets = $whole->isNotEmpty() ? $whole : $budgets;
        $yearly = $budgets->whereNull('quarter')->pluck('year')->all();
        $budgets = $budgets->reject(fn ($b) => $b->quarter && in_array($b->year, $yearly, true));

        return [
            'budget_amount' => round($budgets->sum('amount'), 2),
            'budget_actual' => round($budgets->sum(fn ($b) => $b->actual()), 2),
        ];
    }

    /**
     * تقرير ربحية الملفات — فواتير مدفوعة (تحصيل + ضريبة) مقابل مصروفات معتمدة/مدفوعة.
     */
    public function getProjectProfitability(
        ?FiscalPeriod $period = null,
        ?Carbon $startDate = null,
        ?Carbon $endDate = null,
        ?int $projectId = null,
    ): array {
        [$period, $startDate, $endDate] = $this->resolveFinanceReportDateRange($period, $startDate, $endDate);

        $invoiceStats = $this->projectCollections($startDate, $endDate, $projectId);

        $expenseStats = $this->projectDirectExpenses($startDate, $endDate, $projectId);
        $ledgerCosts = $this->projectLedgerCosts($startDate, $endDate, $projectId);

        $activeProjectIds = $invoiceStats->keys()
            ->merge($expenseStats->keys())
            ->merge($ledgerCosts->keys())
            ->unique()
            ->values();

        if ($projectId) {
            $activeProjectIds = collect([$projectId]);
        }

        $projectsQuery = \App\Models\Project::query()
            ->when($this->branchId, fn ($q) => $q->where('branch_id', $this->branchId))
            ->with('client:id,name,company')
            ->orderBy('name');

        if ($projectId) {
            $projectsQuery->whereKey($projectId);
        } elseif ($activeProjectIds->isNotEmpty()) {
            $projectsQuery->whereIn('id', $activeProjectIds);
        } else {
            return $this->emptyProjectProfitabilityPayload($period, $startDate, $endDate);
        }

        $profitability = [];
        $budgets = \App\Models\Finance\Budget::query()
            ->whereNotNull('project_id')
            ->whereIn('type', ['project', 'expense', 'salaries'])
            ->whereBetween('year', [$startDate->year, $endDate->year])
            ->get()
            // داخل مدى التقرير فقط (الربع أو السنة كاملة)
            ->filter(function ($b) use ($startDate, $endDate) {
                $from = Carbon::create($b->year, $b->quarter ? $b->quarter * 3 - 2 : 1, 1);

                return $from->lte($endDate) && $from->copy()->addMonths($b->quarter ? 3 : 12)->gt($startDate);
            })
            ->groupBy('project_id');

        foreach ($projectsQuery->get() as $project) {
            $inv = $invoiceStats->get($project->id);
            $exp = $expenseStats->get($project->id);

            $clientTotal = round((float) ($inv->client_total ?? 0), 2);
            $taxAndFees = round((float) ($inv->tax_and_fees ?? 0), 2);
            $netRevenue = round(max(0, $clientTotal - $taxAndFees), 2);
            $ledger = $ledgerCosts->get($project->id);
            $directExpenses = round((float) ($exp->expenses ?? 0), 2);
            $custodyExpenses = round((float) ($ledger->custody ?? 0), 2);
            $salaries = round((float) ($ledger->salaries ?? 0), 2);
            $otherCosts = round((float) ($ledger->total ?? 0) - $custodyExpenses - $salaries, 2);
            $expenses = round($directExpenses + $custodyExpenses + $salaries + $otherCosts, 2);
            $deductions = round($expenses + $taxAndFees, 2);
            $profit = round($clientTotal - $deductions, 2);
            $margin = $netRevenue > 0 ? round(($profit / $netRevenue) * 100, 2) : 0;

            if (! $projectId && abs($clientTotal) < 0.01 && abs($expenses) < 0.01) {
                continue;
            }

            $clientName = $project->client?->company
                ? trim($project->client->name.' ('.$project->client->company.')')
                : ($project->client?->name);

            $profitability[] = [
                'project_id' => $project->id,
                'project_name' => $project->name,
                'client_name' => $clientName,
                'client_total' => $clientTotal,
                'tax_and_fees' => $taxAndFees,
                'net_revenue' => $netRevenue,
                'expenses' => $expenses,
                'direct_expenses' => $directExpenses,
                'custody_expenses' => $custodyExpenses,
                'salaries' => $salaries,
                'other_costs' => $otherCosts,
                'deductions' => $deductions,
                'invoice_count' => (int) ($inv->invoice_count ?? 0),
                ...$this->projectBudget($budgets->get($project->id)),
                'revenue' => $clientTotal,
                'costs' => $expenses,
                'profit' => $profit,
                'margin' => $margin,
            ];
        }

        usort($profitability, fn (array $a, array $b) => $b['profit'] <=> $a['profit']);

        $totalClient = round(collect($profitability)->sum('client_total'), 2);
        $totalTax = round(collect($profitability)->sum('tax_and_fees'), 2);
        $totalNet = round(collect($profitability)->sum('net_revenue'), 2);
        $totalExp = round(collect($profitability)->sum('expenses'), 2);
        $totalDeductions = round($totalExp + $totalTax, 2);
        $totalProfit = round(collect($profitability)->sum('profit'), 2);

        return [
            'period' => $period ? ['id' => $period->id, 'name' => $period->name] : null,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'methodology' => self::PROFITABILITY_METHODOLOGY,
            'total_client_invoiced' => $totalClient,
            'total_tax_and_fees' => $totalTax,
            'total_net_revenue' => $totalNet,
            'total_expenses' => $totalExp,
            'total_direct_expenses' => round(collect($profitability)->sum('direct_expenses'), 2),
            'total_custody_expenses' => round(collect($profitability)->sum('custody_expenses'), 2),
            'total_salaries' => round(collect($profitability)->sum('salaries'), 2),
            'total_other_costs' => round(collect($profitability)->sum('other_costs'), 2),
            'total_deductions' => $totalDeductions,
            'total_budget' => round(collect($profitability)->sum('budget_amount'), 2),
            'total_budget_actual' => round(collect($profitability)->sum('budget_actual'), 2),
            'projects' => $profitability,
            'project_count' => count($profitability),
            'total_revenue' => $totalClient,
            'total_costs' => $totalExp,
            'total_profit' => $totalProfit,
        ];
    }

    /**
     * @return array{0: ?FiscalPeriod, 1: Carbon, 2: Carbon}
     */
    private function resolveFinanceReportDateRange(
        ?FiscalPeriod $period,
        ?Carbon $startDate,
        ?Carbon $endDate,
    ): array {
        if ($startDate && $endDate) {
            return [$period, $startDate->copy()->startOfDay(), $endDate->copy()->endOfDay()];
        }

        $resolvedPeriod = $period ?? FiscalPeriod::getCurrentPeriod();
        if ($resolvedPeriod) {
            return [
                $resolvedPeriod,
                $resolvedPeriod->start_date->copy()->startOfDay(),
                $resolvedPeriod->end_date->copy()->endOfDay(),
            ];
        }

        return [null, now()->startOfMonth(), now()->endOfMonth()];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyProjectProfitabilityPayload(
        ?FiscalPeriod $period,
        Carbon $startDate,
        Carbon $endDate,
    ): array {
        return [
            'period' => $period ? ['id' => $period->id, 'name' => $period->name] : null,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'methodology' => self::PROFITABILITY_METHODOLOGY,
            'total_client_invoiced' => 0,
            'total_tax_and_fees' => 0,
            'total_net_revenue' => 0,
            'total_expenses' => 0,
            'total_deductions' => 0,
            'projects' => [],
            'project_count' => 0,
            'total_revenue' => 0,
            'total_costs' => 0,
            'total_profit' => 0,
        ];
    }

    // Helper methods

    /** @return \Illuminate\Database\Eloquent\Collection<int, ChartOfAccount> */
    protected function activeAccounts(): \Illuminate\Database\Eloquent\Collection
    {
        return $this->remember('accounts', fn () => $this->chartOfAccountsQuery()->active()->get());
    }

    /** @param  array<int, array{debit: float, credit: float}>  $sums */
    protected function getAccountsByType(string $type, array $sums): array
    {
        $accounts = $this->activeAccounts()->filter(fn ($a) => $a->account_type === $type || $a->category === ucfirst($type));

        $result = [];
        foreach ($accounts as $account) {
            $balance = $this->balanceOf($account, $sums);
            if (abs($balance) > 0.01) {
                $result[] = [
                    'account_code' => $account->account_code,
                    'account_name' => $account->account_name,
                    'net_balance' => $balance,
                    'statement_impact' => $account->statement_impact,
                ];
            }
        }

        return $result;
    }

    /** صافي الأرصدة الافتتاحية (مدين − دائن) للحسابات النشطة: ما ينقصه طرف مقابل. */
    protected function openingBalanceDifference(): float
    {
        return round((float) $this->activeAccounts()
            ->sum(fn ($a) => ($a->normal_balance === 'Debit' ? 1 : -1) * (float) $a->opening_balance), 2);
    }

    /** بنود القيود المرحّلة بين تاريخين (الاسم المختصر l)، بمستأجر المستخدم. نتائج الأعمال تُقرأ بلا قيود إقفال السنة. */
    protected function postedLines(?Carbon $from, Carbon $to, bool $withClosing = true): \Illuminate\Database\Query\Builder
    {
        $query = JournalEntry::query()
            ->join('journal_entry_lines as l', 'l.journal_entry_id', '=', 'journal_entries.id')
            ->where('journal_entries.status', 'posted')
            ->whereBetween('journal_entries.entry_date', [$from?->toDateString() ?? '2000-01-01', $to->copy()->endOfDay()->toDateTimeString()]);
        $this->constrainJournalEntryRelationForReport($query);
        $query->when($this->branchId, fn ($q) => $q->where('l.branch_id', $this->branchId));
        $query->when(! $withClosing, fn ($q) => $q->withoutClosing());

        return $query->toBase();
    }

    /**
     * مدين ودائن كل حساب في استعلام واحد.
     *
     * @return array<int, array{debit: float, credit: float}>
     */
    protected function ledgerSums(?Carbon $from, Carbon $to, bool $withClosing = true): array
    {
        $end = $to->toDateString();

        return $this->remember(($withClosing ? '' : 'activity-')."sums:{$from?->toDateString()}:{$end}", function () use ($from, $to, $end, $withClosing) {
            if ($this->memo !== null && $from) {
                return $this->addSums($this->monthlySums($from, $to, $withClosing));
            }
            // فترة تنتهي بنفس التاريخ مقروءة من قبل: يكفي ما قبلها
            foreach ($from ? [] : array_keys($this->memo ?? []) as $key) {
                if (preg_match('/^sums:(\d{4}-\d\d-\d\d):'.$end.'$/', $key, $m)) {
                    $sums = [$this->ledgerSums(null, Carbon::parse($m[1])->subDay()), $this->memo[$key]];

                    return $this->addSums(collect($sums)->flatMap(fn ($part) => collect($part)->map(fn ($s, $id) => (object) ($s + ['account_id' => $id]))->values()));
                }
            }

            return $this->addSums($this->postedLines($from, $to, $withClosing)->groupBy('l.account_id')
                ->selectRaw('l.account_id, SUM(l.debit_amount) as debit, SUM(l.credit_amount) as credit')->get());
        });
    }

    private function monthlySums(Carbon $from, Carbon $to, bool $withClosing = true): \Illuminate\Support\Collection
    {
        return $this->remember(($withClosing ? '' : 'activity-')."months:{$from->toDateString()}:{$to->toDateString()}", fn () => $this->postedLines($from, $to, $withClosing)
            ->groupByRaw('l.account_id, substr(CAST(journal_entries.entry_date AS CHAR(10)), 1, 7)')
            ->selectRaw('l.account_id, substr(CAST(journal_entries.entry_date AS CHAR(10)), 1, 7) as ym, SUM(l.debit_amount) as debit, SUM(l.credit_amount) as credit')
            ->get());
    }

    /** @return array<int, array{debit: float, credit: float}> */
    private function addSums(iterable $rows): array
    {
        $sums = [];
        foreach ($rows as $r) {
            $sums[$r->account_id] = [
                'debit' => round(($sums[$r->account_id]['debit'] ?? 0) + (float) $r->debit, 2),
                'credit' => round(($sums[$r->account_id]['credit'] ?? 0) + (float) $r->credit, 2),
            ];
        }

        return $sums;
    }

    /** صافي حركة الحساب بطبيعته. */
    protected function movementOf(ChartOfAccount $account, array $sums): float
    {
        return round($this->journalLineNetAmount($account, $sums[$account->id]['debit'] ?? 0.0, $sums[$account->id]['credit'] ?? 0.0), 2);
    }

    /** الرصيد: الافتتاحي المسجل في الدليل (سابق لكل القيود) + حركة كل القيود حتى تاريخها. */
    protected function balanceOf(ChartOfAccount $account, array $sums): float
    {
        return round($this->openingOf($account) + $this->movementOf($account, $sums), 2);
    }

    /** الافتتاحي مسجل على الحساب بلا فرع: يدخل تقرير الفرع لحساباته وخزائنه وبنوكه، وغيرها في المجمع فقط. */
    protected function openingOf(ChartOfAccount $account): float
    {
        $opening = (float) $account->opening_balance;

        return $opening && $this->branchId && FinanceBranch::ofAccount($account->id) !== $this->branchId ? 0.0 : $opening;
    }

    /**
     * افتتاحي ومدين ودائن ورصيد كل حساب بطبيعة نوعه، للفرع المختار أو مجمعاً.
     *
     * @return array<int, array{opening: float, debit: float, credit: float, balance: float}>
     */
    public function accountBalances(): array
    {
        $sums = $this->ledgerSums(null, Carbon::create(2999, 12, 31));
        $branches = $this->branchId ? FinanceBranch::ofAccounts() : [];

        return $this->chartOfAccountsQuery()->get()->mapWithKeys(function ($a) use ($sums, $branches) {
            $opening = $this->branchId && ($branches[$a->id] ?? null) !== $this->branchId ? 0.0 : (float) $a->opening_balance;
            ['debit' => $debit, 'credit' => $credit] = $sums[$a->id] ?? ['debit' => 0.0, 'credit' => 0.0];
            $net = in_array($a->account_type, ['assets', 'expenses'], true) ? $debit - $credit : $credit - $debit;

            return [$a->id => ['opening' => $opening, 'debit' => $debit, 'credit' => $credit, 'balance' => round($opening + $net, 2)]];
        })->all();
    }

    /**
     * الأستاذ المساعد: رصيد الحساب موزعاً على العملاء أو الموردين (ذمم)، أو مراكز التكلفة (إيراد ومصروف).
     *
     * @return array{title: string, rows: array<int, array{name: string, amount: float}>}|null
     */
    public function accountSubledger(ChartOfAccount $account): ?array
    {
        $result = in_array($account->account_type, ['revenue', 'expenses'], true);
        if (! $result && (! in_array($account->account_type, ['assets', 'liabilities'], true) || $this->cashAccounts()->contains($account))) {
            return null;
        }
        $lines = $this->postedLines(null, Carbon::create(2999, 12, 31))->where('l.account_id', $account->id);
        $party = 'l.cost_center_id';
        $names = fn ($ids) => DB::table('cost_centers')->whereIn('id', $ids)->pluck('name', 'id');
        if (! $result && (clone $lines)->whereNotNull('l.supplier_id')->exists()) {
            $party = 'l.supplier_id';
            $names = fn ($ids) => DB::table('suppliers')->whereIn('id', $ids)->pluck('name', 'id');
        } elseif (! $result) {
            // عميل القيد التلقائي مسجل على مستنده، وعكسه يشير للقيد الأصلي
            $lines->leftJoin('journal_entries as o', fn ($j) => $j->on('o.id', '=', 'journal_entries.reference_id')->where('journal_entries.reference_type', 'journal_entry_reversal'));
            $columns = ['l.client_id'];
            foreach (['invoice' => 'invoices', 'payment' => 'payments', CreditNote::class => 'credit_notes', 'progress_claim' => 'progress_claims', 'progress_claim_retention' => 'progress_claims'] as $type => $table) {
                $alias = 'd'.count($columns);
                $lines->leftJoin("$table as $alias", fn ($j) => $j->on("$alias.id", '=', DB::raw('COALESCE(o.reference_id, journal_entries.reference_id)'))
                    ->where(DB::raw('COALESCE(o.reference_type, journal_entries.reference_type)'), $type));
                $columns[] = "$alias.client_id";
            }
            $party = 'COALESCE('.implode(', ', $columns).')';
            $names = fn ($ids) => DB::table('clients')->whereIn('id', $ids)->pluck('name', 'id');
        }
        $rows = $lines->groupByRaw($party)->selectRaw("$party as party, SUM(l.debit_amount - l.credit_amount) as net")->get();
        $names = $names($rows->pluck('party')->filter());
        if ($names->isEmpty()) {
            return null;
        }
        $sign = in_array($account->account_type, ['assets', 'expenses'], true) ? 1 : -1;
        $named = $rows->filter(fn ($r) => isset($names[$r->party]))->map(fn ($r) => ['name' => $names[$r->party], 'amount' => round($sign * (float) $r->net, 2)])
            ->filter(fn ($r) => abs($r['amount']) >= 0.01)->sortByDesc('amount')->values();
        $rest = round(($this->accountBalances()[$account->id]['balance'] ?? 0.0) - $named->sum('amount'), 2);

        return [
            'title' => $result ? 'حسب المشروع ومركز التكلفة' : 'الأستاذ المساعد',
            'rows' => $named->when(abs($rest) >= 0.01, fn ($r) => $r->push(['name' => 'رصيد افتتاحي أو غير محدد', 'amount' => $rest]))->all(),
        ];
    }

    /**
     * التحليل العام والخاص للحساب بصافي حركته المرحّلة في طبيعة الحساب.
     *
     * @return array<int, array{id: int, parent_id: int|null, name: string, amount: float}>
     */
    public function accountAnalyses(ChartOfAccount $account): array
    {
        $net = $this->postedLines(null, Carbon::create(2999, 12, 31))->where('l.account_id', $account->id)->whereNotNull('l.analysis_id')
            ->groupBy('l.analysis_id')->selectRaw('l.analysis_id, SUM(l.debit_amount - l.credit_amount) as net')->pluck('net', 'analysis_id');
        $sign = in_array($account->account_type, ['assets', 'expenses'], true) ? 1 : -1;

        return AccountAnalysis::where('account_id', $account->id)->orderBy('name')->get(['id', 'parent_id', 'name'])
            ->map(fn ($a) => $a->toArray() + ['amount' => round($sign * (float) ($net[$a->id] ?? 0), 2)])->all();
    }

    /** مستندات الفرع بفرع قيدها، فتطابق أرقامها القوائم المالية. */
    private function inBranch(Builder $query, string $reference): Builder
    {
        return $query->when($this->branchId, fn ($q) => $q->whereIn('id', JournalEntry::where('reference_type', $reference)->where('branch_id', $this->branchId)->select('reference_id')));
    }

    /**
     * صافي حركة كل حساب غير نقدي من نوع نشاط معيّن (دائن − مدين: الموجب دخول نقدي والسالب خروج).
     *
     * @return \Illuminate\Support\Collection<int, array{type: string, amount: float}>
     */
    protected function activityMovements(string $activity, Carbon $startDate, Carbon $endDate): \Illuminate\Support\Collection
    {
        $accounts = $this->activeAccounts()->where('activity_type', $activity)
            ->whereNotIn('id', $this->cashAccounts()->modelKeys())
            ->pluck('account_type', 'id');

        return $this->postedLines($startDate, $endDate)
            // قيد الإقفال ينقل أرصدة ولا يحرّك نقدية
            ->where(fn ($w) => $w->whereNull('journal_entries.entry_type')->orWhere('journal_entries.entry_type', '!=', 'Closing'))
            ->whereIn('l.account_id', $accounts->keys())
            ->groupBy('l.account_id')
            ->selectRaw('l.account_id, SUM(l.credit_amount - l.debit_amount) as amount')
            ->get()
            ->map(fn ($row) => ['type' => $accounts[$row->account_id], 'amount' => (float) $row->amount]);
    }

    protected function getCashFlowInvesting(Carbon $startDate, Carbon $endDate): array
    {
        $movements = $this->activityMovements('investing', $startDate, $endDate);

        return [
            'purchases' => abs((float) $movements->where('amount', '<', 0)->sum('amount')),
            'sales' => (float) $movements->where('amount', '>', 0)->sum('amount'),
            'net' => (float) $movements->sum('amount'),
        ];
    }

    protected function getCashFlowFinancing(Carbon $startDate, Carbon $endDate): array
    {
        $movements = $this->activityMovements('financing', $startDate, $endDate);
        [$equity, $loans] = $movements->partition(fn ($m) => $m['type'] === 'equity');

        return [
            'loans' => (float) $loans->where('amount', '>', 0)->sum('amount'),
            'repayments' => abs((float) $loans->where('amount', '<', 0)->sum('amount')),
            'equity' => (float) $equity->sum('amount'),
            'net' => (float) $movements->sum('amount'),
        ];
    }

    /** كل حسابات النقدية والبنوك (أصول متداولة نقدية). */
    protected function cashAccounts(): \Illuminate\Database\Eloquent\Collection
    {
        return $this->remember('cash', fn () => $this->chartOfAccountsQuery()
            ->where('account_type', 'assets')
            ->where(function ($q) {
                $q->where('account_code', 'like', '11%')
                    ->orWhere('account_name', 'like', '%نقدية%')
                    ->orWhere('account_name', 'like', '%صندوق%')
                    ->orWhere('account_name', 'like', '%بنك%');
            })
            ->active()
            ->get());
    }

    /** مجموع أرصدة النقدية والبنوك في نهاية اليوم. */
    protected function cashBalance(Carbon $date): float
    {
        $sums = $this->ledgerSums(null, $date);

        return round($this->cashAccounts()->sum(fn ($account) => $this->balanceOf($account, $sums)), 2);
    }
}
