<?php

namespace App\Services\Finance;

use App\Models\Custody;
use App\Models\Finance\BankAccount;
use App\Models\Finance\Expense;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\Payment;
use App\Services\CustodyService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * AI CFO Agent — Financial Intelligence Service.
 *
 * Provides: real-time analysis, automated auditing, P&L breakdown,
 * predictions, smart alerts, and dashboard data for enterprise financial oversight.
 */
class AICfoService
{
    public const DASHBOARD_CACHE_KEY = 'ai_cfo_dashboard_data';

    public const DASHBOARD_CACHE_TTL_SECONDS = 300; // 5 minutes

    public function __construct(
        protected ReportService $reportService,
        protected CustodyService $custodyService
    ) {}

    /**
     * Phase 1 — System Financial Intelligence: structured understanding of financial data.
     */
    public function getFinancialStructure(): array
    {
        $accountTypes = ['assets', 'liabilities', 'equity', 'revenue', 'expenses'];
        $accountCounts = DB::table('chart_of_accounts')
            ->whereNull('deleted_at')->where('is_active', true)
            ->selectRaw('account_type, count(*) as cnt')
            ->groupBy('account_type')
            ->pluck('cnt', 'account_type')
            ->toArray();

        return [
            'entities' => [
                'chart_of_accounts' => array_sum($accountCounts),
                'journal_entries' => JournalEntry::count(),
                'invoices' => Invoice::count(),
                'payments' => Payment::count(),
                'expenses' => Expense::count(),
                'custodies' => $this->custodyService->getIndexStats()['total'],
                'bank_accounts' => BankAccount::where('status', 'active')->count(),
            ],
            'account_types' => $accountTypes,
            'account_counts_by_type' => $accountCounts,
            'metrics_tracked' => [
                'total_revenue',
                'total_expenses',
                'net_profit_loss',
                'cash_flow',
                'outstanding_payments',
                'employee_expense_totals',
                'custody_balances',
            ],
        ];
    }

    /**
     * Phase 2 — Real-time financial analysis.
     */
    public function getRealTimeAnalysis(): array
    {
        $totalRevenue = (float) Invoice::where('status', 'paid')->sum(DB::raw('total * exchange_rate'));
        $totalExpenses = (float) Expense::whereIn('status', ['paid', 'approved'])->sum(DB::raw('amount * exchange_rate'));
        $netProfitLoss = $totalRevenue - $totalExpenses;
        $totalBankBalance = (float) BankAccount::where('status', 'active')->sum('balance');

        // Outstanding: unpaid invoice amounts
        $outstandingInvoices = Invoice::whereIn('status', ['sent', 'partially_paid', 'overdue'])
            ->withSum('payments as paid_total', 'amount')
            ->withCredited()
            ->get();
        $outstandingPayments = 0.0;
        foreach ($outstandingInvoices as $inv) {
            $paid = (float) ($inv->paid_total ?? 0);
            $outstandingPayments += $inv->toEgp((float) $inv->total - (float) $inv->credited_total - $paid);
        }

        // Employee expense totals (standalone expenses by creator)
        $employeeExpenseTotals = Expense::whereIn('status', ['paid', 'approved'])
            ->selectRaw('created_by, SUM(amount * exchange_rate) as total')
            ->groupBy('created_by')
            ->with('creator:id,name')
            ->get()
            ->map(fn ($r) => [
                'user_id' => $r->created_by,
                'user_name' => $r->creator?->name ?? '—',
                'total' => (float) $r->total,
            ])
            ->values()
            ->all();

        // Custody balances: total approved/outstanding custody
        $custodyTotal = (float) Custody::whereIn('status', ['approved', 'closed'])->sum('amount');
        $custodySpent = (float) Custody::whereIn('status', ['approved', 'closed'])->sum('total_expenses');
        $custodyBalances = [
            'total_disbursed' => $custodyTotal,
            'total_spent' => $custodySpent,
            'total_remaining' => $custodyTotal - $custodySpent,
        ];

        return [
            'total_revenue' => $totalRevenue,
            'total_expenses' => $totalExpenses,
            'net_profit_loss' => $netProfitLoss,
            'cash_balance' => $totalBankBalance,
            'outstanding_payments' => $outstandingPayments,
            'employee_expense_totals' => $employeeExpenseTotals,
            'custody_balances' => $custodyBalances,
            'as_of' => now()->toIso8601String(),
        ];
    }

    /**
     * Phase 3 — Automated financial auditing: detect issues for admin review.
     */
    public function runAudit(): array
    {
        $findings = [];

        // Unbalanced posted entries
        $unbalanced = JournalEntry::where('status', 'posted')
            ->whereRaw('ABS(COALESCE(total_debit,0) - COALESCE(total_credit,0)) >= 0.01')
            ->get(['id', 'entry_number', 'total_debit', 'total_credit']);
        foreach ($unbalanced as $e) {
            $findings[] = [
                'type' => 'unbalanced_entry',
                'severity' => 'critical',
                'title' => 'قيد غير متوازن',
                'message' => "القيد {$e->entry_number} (مدين: {$e->total_debit}, دائن: {$e->total_credit})",
                'reference_type' => 'journal_entry',
                'reference_id' => $e->id,
            ];
        }

        // Entry lines sum vs header totals mismatch
        $entries = JournalEntry::where('status', 'posted')->with('lines')->get();
        foreach ($entries as $entry) {
            $sumD = $entry->lines->sum('debit_amount');
            $sumC = $entry->lines->sum('credit_amount');
            if (abs($sumD - (float) $entry->total_debit) >= 0.01 || abs($sumC - (float) $entry->total_credit) >= 0.01) {
                $findings[] = [
                    'type' => 'line_totals_mismatch',
                    'severity' => 'critical',
                    'title' => 'اختلاف مجاميع القيد',
                    'message' => "القيد {$entry->entry_number}: مجاميع الأسطر لا تطابق إجمالي القيد",
                    'reference_type' => 'journal_entry',
                    'reference_id' => $entry->id,
                ];
            }
        }

        // Duplicate-like transactions: same amount, same day (payments)
        $dupePayments = Payment::where('status', 'completed')
            ->selectRaw('amount, DATE(payment_date) as d, COUNT(*) as cnt')
            ->groupBy('amount', 'd')
            ->havingRaw('COUNT(*) > 1')
            ->get();
        foreach ($dupePayments as $p) {
            $findings[] = [
                'type' => 'possible_duplicate',
                'severity' => 'warning',
                'title' => 'مدفوعات مكررة محتملة',
                'message' => "عدد {$p->cnt} مدفوعة بنفس المبلغ في نفس اليوم: ".(float) $p->amount,
                'reference_type' => 'payment',
                'reference_id' => null,
            ];
        }

        // Suspicious expenses: single expense > 2x average
        $avgExpense = Expense::whereIn('status', ['paid', 'approved'])->avg(DB::raw('amount * exchange_rate'));
        if ($avgExpense && $avgExpense > 0) {
            $threshold = (float) $avgExpense * 2;
            $suspicious = Expense::whereIn('status', ['paid', 'approved'])
                ->where(DB::raw('amount * exchange_rate'), '>=', $threshold)
                ->get(['id', 'expense_number', 'amount', 'exchange_rate', 'category', 'expense_date']);
            foreach ($suspicious as $e) {
                $findings[] = [
                    'type' => 'suspicious_expense',
                    'severity' => 'warning',
                    'title' => 'مصروف غير اعتيادي',
                    'message' => "مصروف {$e->expense_number} بمبلغ ".$e->toEgp($e->amount).' (أعلى من ضعف المتوسط)',
                    'reference_type' => 'expense',
                    'reference_id' => $e->id,
                ];
            }
        }

        // Unusual spending: current month expense total >> previous month (e.g. > 150%)
        $thisMonthStart = now()->startOfMonth();
        $lastMonthStart = now()->subMonth()->startOfMonth();
        $thisMonthExp = (float) Expense::whereIn('status', ['paid', 'approved'])
            ->whereBetween('expense_date', [$thisMonthStart, now()])->sum(DB::raw('amount * exchange_rate'));
        $lastMonthExp = (float) Expense::whereIn('status', ['paid', 'approved'])
            ->whereBetween('expense_date', [$lastMonthStart, $thisMonthStart->copy()->subDay()])->sum(DB::raw('amount * exchange_rate'));
        if ($lastMonthExp > 0 && $thisMonthExp > $lastMonthExp * 1.5) {
            $findings[] = [
                'type' => 'expense_spike',
                'severity' => 'warning',
                'title' => 'ارتفاع المصروفات',
                'message' => 'مصروفات الشهر الحالي أعلى بكثير من الشهر السابق (حوالي '.round($thisMonthExp / $lastMonthExp, 1).'x)',
                'reference_type' => null,
                'reference_id' => null,
            ];
        }

        // Missing: invoices without fiscal_period when paid
        $missingPeriod = Invoice::where('status', 'paid')->whereNull('fiscal_period_id')->count();
        if ($missingPeriod > 0) {
            $findings[] = [
                'type' => 'missing_fiscal_period',
                'severity' => 'info',
                'title' => 'فواتير بدون فترة مالية',
                'message' => "{$missingPeriod} فاتورة مدفوعة بدون ربط بفترة مالية",
                'reference_type' => 'invoice',
                'reference_id' => null,
            ];
        }

        return [
            'findings' => $findings,
            'run_at' => now()->toIso8601String(),
            'critical_count' => collect($findings)->where('severity', 'critical')->count(),
            'warning_count' => collect($findings)->where('severity', 'warning')->count(),
        ];
    }

    /**
     * Phase 4 — Profit & Loss analysis: revenue streams, expense categories, department, employee.
     */
    public function getProfitLossAnalysis(?Carbon $startDate = null, ?Carbon $endDate = null): array
    {
        $startDate = $startDate ?? now()->subMonths(11)->startOfMonth();
        $endDate = $endDate ?? now()->endOfMonth();

        // Revenue streams: by client (from paid invoices in date range)
        $revenueByClient = Invoice::where('status', 'paid')
            ->whereNotNull('paid_date')
            ->whereBetween('paid_date', [$startDate, $endDate])
            ->selectRaw('client_id, SUM(total * exchange_rate) as total')
            ->groupBy('client_id')
            ->with('client:id,name')
            ->get()
            ->map(fn ($r) => [
                'source' => $r->client?->name ?? '—',
                'client_id' => $r->client_id,
                'amount' => (float) $r->total,
            ])
            ->values()
            ->all();

        $totalRevenue = array_sum(array_column($revenueByClient, 'amount'));

        // Expense categories
        $expenseByCategory = Expense::whereIn('status', ['paid', 'approved'])
            ->whereBetween('expense_date', [$startDate, $endDate])
            ->selectRaw('category, SUM(amount * exchange_rate) as total')
            ->groupBy('category')
            ->get()
            ->map(fn ($r) => ['category' => $r->category ?: '—', 'amount' => (float) $r->total])
            ->values()
            ->all();

        // Department spending
        $expenseByDepartment = Expense::whereIn('status', ['paid', 'approved'])
            ->whereBetween('expense_date', [$startDate, $endDate])
            ->whereNotNull('department_id')
            ->selectRaw('department_id, SUM(amount * exchange_rate) as total')
            ->groupBy('department_id')
            ->with('department:id,name')
            ->get()
            ->map(fn ($r) => [
                'department_name' => $r->department?->name ?? '—',
                'department_id' => $r->department_id,
                'amount' => (float) $r->total,
            ])
            ->values()
            ->all();

        // Employee spending (creator of expense)
        $expenseByEmployee = Expense::whereIn('status', ['paid', 'approved'])
            ->whereBetween('expense_date', [$startDate, $endDate])
            ->selectRaw('created_by, SUM(amount * exchange_rate) as total')
            ->groupBy('created_by')
            ->with('creator:id,name')
            ->get()
            ->map(fn ($r) => [
                'employee_name' => $r->creator?->name ?? '—',
                'user_id' => $r->created_by,
                'amount' => (float) $r->total,
            ])
            ->values()
            ->all();

        $totalExpenses = array_sum(array_column($expenseByCategory, 'amount'));
        $netIncome = $totalRevenue - $totalExpenses;

        return [
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'revenue_streams' => $revenueByClient,
            'total_revenue' => $totalRevenue,
            'expense_by_category' => $expenseByCategory,
            'expense_by_department' => $expenseByDepartment,
            'expense_by_employee' => $expenseByEmployee,
            'total_expenses' => $totalExpenses,
            'net_income' => $netIncome,
        ];
    }

    /**
     * Phase 5 — Financial predictions (simple trend from last N months).
     */
    public function getPredictions(int $monthsHistory = 6): array
    {
        $revenueMonthly = [];
        $expenseMonthly = [];
        for ($i = $monthsHistory - 1; $i >= 0; $i--) {
            $start = Carbon::now()->subMonths($i)->startOfMonth();
            $end = Carbon::now()->subMonths($i)->endOfMonth();
            $revenueMonthly[] = (float) Invoice::where('status', 'paid')
                ->whereBetween('paid_date', [$start, $end])
                ->sum(DB::raw('total * exchange_rate'));
            $expenseMonthly[] = (float) Expense::whereIn('status', ['paid', 'approved'])
                ->whereBetween('expense_date', [$start, $end])
                ->sum(DB::raw('amount * exchange_rate'));
        }

        $avgRevenue = count($revenueMonthly) ? array_sum($revenueMonthly) / count($revenueMonthly) : 0;
        $avgExpense = count($expenseMonthly) ? array_sum($expenseMonthly) / count($expenseMonthly) : 0;
        $nextMonthRevenue = $avgRevenue; // simple: use average as next month estimate
        $nextMonthExpense = $avgExpense;
        $nextMonthProfit = $nextMonthRevenue - $nextMonthExpense;

        // Simple trend: compare last month to previous
        $lastRev = $revenueMonthly[$monthsHistory - 1] ?? 0;
        $prevRev = $revenueMonthly[$monthsHistory - 2] ?? $lastRev;
        $revenueTrend = $prevRev != 0 ? (($lastRev - $prevRev) / $prevRev) * 100 : 0;
        $lastExp = $expenseMonthly[$monthsHistory - 1] ?? 0;
        $prevExp = $expenseMonthly[$monthsHistory - 2] ?? $lastExp;
        $expenseTrend = $prevExp != 0 ? (($lastExp - $prevExp) / $prevExp) * 100 : 0;

        return [
            'next_month_expected_revenue' => round($nextMonthRevenue, 2),
            'next_month_expected_expenses' => round($nextMonthExpense, 2),
            'next_month_expected_profit' => round($nextMonthProfit, 2),
            'revenue_trend_pct' => round($revenueTrend, 1),
            'expense_trend_pct' => round($expenseTrend, 1),
            'historical_revenue_monthly' => $revenueMonthly,
            'historical_expense_monthly' => $expenseMonthly,
            'based_on_months' => $monthsHistory,
        ];
    }

    /**
     * Phase 6 — Smart alerts for admin dashboard.
     */
    public function evaluateAlerts(): array
    {
        $alerts = [];

        // Expense spike (this month vs last)
        $thisMonth = now()->startOfMonth();
        $lastMonth = now()->subMonth()->startOfMonth();
        $thisMonthExp = (float) Expense::whereIn('status', ['paid', 'approved'])
            ->where('expense_date', '>=', $thisMonth)->sum(DB::raw('amount * exchange_rate'));
        $lastMonthExp = (float) Expense::whereIn('status', ['paid', 'approved'])
            ->whereBetween('expense_date', [$lastMonth, $thisMonth->copy()->subDay()])->sum(DB::raw('amount * exchange_rate'));
        if ($lastMonthExp > 0 && $thisMonthExp > $lastMonthExp * 1.5) {
            $alerts[] = [
                'code' => 'expense_spike',
                'severity' => 'warning',
                'title' => 'ارتفاع حاد في المصروفات',
                'message' => 'مصروفات الشهر الحالي أعلى بكثير من الشهر السابق.',
                'action_url' => route('finance.reports.expense-report'),
                'action_label' => 'تقرير المصروفات',
            ];
        }

        // Large employee spending (e.g. any single user > 30% of total expenses)
        $totalExp = (float) Expense::whereIn('status', ['paid', 'approved'])->sum(DB::raw('amount * exchange_rate'));
        if ($totalExp > 0) {
            $byUser = Expense::whereIn('status', ['paid', 'approved'])
                ->selectRaw('created_by, SUM(amount * exchange_rate) as total')
                ->groupBy('created_by')
                ->havingRaw('SUM(amount * exchange_rate) > ?', [$totalExp * 0.3])
                ->with('creator:id,name')
                ->get();
            foreach ($byUser as $r) {
                $alerts[] = [
                    'code' => 'large_employee_spending',
                    'severity' => 'info',
                    'title' => 'إنفاق موظف مرتفع',
                    'message' => ($r->creator?->name ?? 'موظف').' تجاوز إنفاقه حصة كبيرة من إجمالي المصروفات.',
                    'action_url' => route('finance.expenses.index'),
                    'action_label' => 'عرض المصروفات',
                ];
            }
        }

        // Low cash balance (e.g. < 10% of monthly expenses)
        $cash = (float) BankAccount::where('status', 'active')->sum('balance');
        $monthlyExp = (float) Expense::whereIn('status', ['paid', 'approved'])
            ->where('expense_date', '>=', now()->startOfMonth())->sum(DB::raw('amount * exchange_rate'));
        if ($monthlyExp > 0 && $cash < $monthlyExp * 0.1) {
            $alerts[] = [
                'code' => 'low_cash_balance',
                'severity' => 'warning',
                'title' => 'رصيد نقدي منخفض',
                'message' => 'الرصيد النقدي أقل من 10% من مصروفات الشهر الحالي.',
                'action_url' => route('finance.bank-accounts.index'),
                'action_label' => 'الحسابات البنكية',
            ];
        }

        // Unpaid / overdue invoices
        $overdueCount = Invoice::where('status', 'overdue')->count();
        $overdueAmount = (float) Invoice::where('status', 'overdue')
            ->withSum('payments as paid_total', 'amount')
            ->withCredited()
            ->get()
            ->sum(fn ($i) => $i->toEgp((float) $i->total - (float) $i->credited_total - (float) ($i->paid_total ?? 0)));
        if ($overdueCount > 0) {
            $alerts[] = [
                'code' => 'unpaid_invoices',
                'severity' => 'warning',
                'title' => 'فواتير متأخرة السداد',
                'message' => "يوجد {$overdueCount} فاتورة متأخرة بإجمالي ".number_format($overdueAmount, 0).' ج.م',
                'action_url' => route('finance.invoices.index'),
                'action_label' => 'عرض الفواتير',
            ];
        }

        // Abnormal: trial balance not balanced (if period exists)
        try {
            $period = \App\Models\Finance\FiscalPeriod::getCurrentPeriod();
            if ($period) {
                $tb = $this->reportService->getTrialBalance($period, null, null);
                if (! ($tb['is_balanced'] ?? true)) {
                    $alerts[] = [
                        'code' => 'trial_balance_unbalanced',
                        'severity' => 'error',
                        'title' => 'ميزان المراجعة غير متوازن',
                        'message' => 'إجمالي المدين لا يساوي إجمالي الدائن في الفترة الحالية.',
                        'action_url' => route('finance.reports.trial-balance'),
                        'action_label' => 'ميزان المراجعة',
                    ];
                }
            }
        } catch (\Throwable $e) {
            // skip
        }

        return $alerts;
    }

    /**
     * Phase 7 — Full dashboard data (analysis + P&L summary + predictions + alerts + charts).
     * Cached for performance (Phase 9).
     */
    public function getDashboardData(bool $bypassCache = false): array
    {
        if (! $bypassCache) {
            $cached = Cache::get(self::DASHBOARD_CACHE_KEY);
            if ($cached !== null) {
                return $cached;
            }
        }

        $analysis = $this->getRealTimeAnalysis();
        $audit = $this->runAudit();
        $pl = $this->getProfitLossAnalysis(now()->subMonths(5)->startOfMonth(), now());
        $predictions = $this->getPredictions(6);
        $alerts = $this->evaluateAlerts();

        // Monthly performance for chart (last 6 months)
        $monthlyPerformance = [];
        for ($i = 5; $i >= 0; $i--) {
            $start = Carbon::now()->subMonths($i)->startOfMonth();
            $end = Carbon::now()->subMonths($i)->endOfMonth();
            $rev = (float) Invoice::where('status', 'paid')->whereBetween('paid_date', [$start, $end])->sum(DB::raw('total * exchange_rate'));
            $exp = (float) Expense::whereIn('status', ['paid', 'approved'])->whereBetween('expense_date', [$start, $end])->sum(DB::raw('amount * exchange_rate'));
            $monthlyPerformance[] = [
                'month' => $start->locale('ar')->translatedFormat('F Y'),
                'revenue' => $rev,
                'expenses' => $exp,
                'profit' => $rev - $exp,
            ];
        }

        // Top spending categories (from P&L)
        $topSpendingCategories = collect($pl['expense_by_category'] ?? [])
            ->sortByDesc('amount')
            ->take(8)
            ->values()
            ->all();

        // Employee expense tracking (top 10)
        $employeeExpenseTracking = collect($analysis['employee_expense_totals'] ?? [])
            ->sortByDesc('total')
            ->take(10)
            ->values()
            ->all();

        // Custody distribution: by status (single cached query via CustodyService)
        $custodyStats = $this->custodyService->getIndexStats();
        $custodyDistribution = [
            'approved' => $custodyStats['approved'],
            'closed' => $custodyStats['closed'],
            'settled' => $custodyStats['settled'],
            'pending' => $custodyStats['pending_accountant'] + $custodyStats['pending_admin'],
        ];

        $data = [
            'analysis' => $analysis,
            'audit' => [
                'findings_count' => count($audit['findings']),
                'critical_count' => $audit['critical_count'],
                'warning_count' => $audit['warning_count'],
                'findings' => array_slice($audit['findings'], 0, 15),
            ],
            'profit_loss_summary' => [
                'total_revenue' => $pl['total_revenue'] ?? 0,
                'total_expenses' => $pl['total_expenses'] ?? 0,
                'net_income' => $pl['net_income'] ?? 0,
                'expense_by_category' => $topSpendingCategories,
                'expense_by_employee' => array_slice($pl['expense_by_employee'] ?? [], 0, 10),
            ],
            'predictions' => $predictions,
            'alerts' => $alerts,
            'charts' => [
                'monthly_performance' => $monthlyPerformance,
                'revenue_vs_expenses' => $monthlyPerformance, // same data, different chart type
                'top_spending_categories' => $topSpendingCategories,
                'employee_expense_tracking' => $employeeExpenseTracking,
                'custody_distribution' => $custodyDistribution,
            ],
            'generated_at' => now()->toIso8601String(),
        ];

        Cache::put(self::DASHBOARD_CACHE_KEY, $data, self::DASHBOARD_CACHE_TTL_SECONDS);

        return $data;
    }

    /**
     * Clear dashboard cache (e.g. after data changes).
     */
    public function clearDashboardCache(): void
    {
        Cache::forget(self::DASHBOARD_CACHE_KEY);
    }
}
