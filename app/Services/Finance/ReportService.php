<?php

namespace App\Services\Finance;

use App\Models\Client;
use App\Models\Finance\AccountAnalysis;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CreditNote;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Invoice;
use App\Models\Custody;
use App\Models\CustodyExpense;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\JournalEntryLine;
use App\Models\Finance\Payment;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReportService
{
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
        if (! Schema::hasColumn((new JournalEntry)->getTable(), 'tenant_id')) {
            return;
        }
        $journalEntryQuery->where('tenant_id', $tenantId);
    }

    protected function applyChartOfAccountTenantScope(Builder $query): void
    {
        $tenantId = $this->currentReportTenantId();
        if ($tenantId === null) {
            return;
        }
        if (! Schema::hasColumn((new ChartOfAccount)->getTable(), 'tenant_id')) {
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

        $accounts = $this->chartOfAccountsQuery()->active()->get();
        $trialBalance = [];
        // من القيود دائماً: لقطة account_balances لا تتحدث عند الترحيل
        $from = ($period ? $period->start_date : $startDate)->copy()->startOfDay();
        $to = ($period ? $period->end_date : $endDate)->copy()->endOfDay();

        foreach ($accounts as $account) {
            $lines = JournalEntryLine::where('account_id', $account->id)
                ->whereHas('journalEntry', function ($q) use ($from, $to) {
                    $q->where('status', 'posted')
                        ->whereBetween('entry_date', [$from->toDateString(), $to->toDateTimeString()]);
                    $this->constrainJournalEntryRelationForReport($q);
                })
                ->get();

            $debitBalance = $lines->sum('debit_amount');
            $creditBalance = $lines->sum('credit_amount');

            // Calculate net balance
            if ($account->normal_balance === 'Debit') {
                $netBalance = $debitBalance - $creditBalance;
            } else {
                $netBalance = $creditBalance - $debitBalance;
            }

            if (abs($netBalance) > 0.01) { // Only include accounts with balance
                $trialBalance[] = [
                    'account_code' => $account->account_code,
                    'account_name' => $account->account_name,
                    'account_type' => $account->account_type,
                    'debit_balance' => $debitBalance,
                    'credit_balance' => $creditBalance,
                    'net_balance' => $netBalance,
                ];
            }
        }

        $totalDebit = collect($trialBalance)->sum('debit_balance');
        $totalCredit = collect($trialBalance)->sum('credit_balance');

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
        $assets = $this->getAccountsByType('assets', $date);
        $currentAssets = array_filter($assets, fn ($a) => preg_match('/^1[1-4]|^10|نقد|بنك|صندوق|عملاء|ذمم|عهد|سلف|مخزون/u', $a['account_code'].' ') || preg_match('/نقد|بنك|صندوق|عملاء|ذمم|عهد|سلف|مخزون/u', $a['account_name']));
        $fixedAssets = array_filter($assets, fn ($a) => ! in_array($a, $currentAssets));

        // Liabilities
        $liabilities = $this->getAccountsByType('liabilities', $date);
        $currentLiabilities = $liabilities; // Simplified

        // Equity
        $equity = $this->getAccountsByType('equity', $date);

        // Calculate retained earnings (Revenue - Expenses)
        $revenue = $this->getAccountsByType('revenue', $date);
        $expenses = $this->getAccountsByType('expenses', $date);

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

        $totalRevenue = collect($revenue)->sum('net_balance');
        $totalExpenses = collect($expenses)->sum('net_balance');
        $netIncome = $totalRevenue - $totalExpenses;

        $totalAssets = collect($assets)->sum('net_balance');
        $totalLiabilities = collect($liabilities)->sum('net_balance');
        $totalEquity = collect($equity)->sum('net_balance') + $netIncome;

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
    public function getIncomeStatement(?FiscalPeriod $period = null, ?Carbon $startDate = null, ?Carbon $endDate = null): array
    {
        // تاريخان صريحان لهما الأولوية على الفترة
        if (! $startDate || ! $endDate) {
            $period = $period ?? FiscalPeriod::getCurrentPeriod();
            // شركة لم تُنشئ فترات محاسبية بعد: الشهر الحالي
            $startDate = $period?->start_date ?? now()->startOfMonth();
            $endDate = $period?->end_date ?? now()->endOfMonth();
        }

        $inIncome = fn ($q) => $q->whereNull('statement_impact')->orWhere('statement_impact', '!=', 'equity_changes');

        // Revenue (group OR so `active()` applies to the whole predicate — not `type OR (category AND active)`)
        $revenueAccounts = $this->chartOfAccountsQuery()
            ->where(function ($q) {
                $q->where('account_type', 'revenue')
                    ->orWhere('category', 'Revenue');
            })
            ->where($inIncome)
            ->active()
            ->get();

        $revenue = [];
        $totalRevenue = 0;

        foreach ($revenueAccounts as $account) {
            $balance = $this->getAccountBalance($account, $startDate, $endDate);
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
        $expenseAccounts = $this->chartOfAccountsQuery()
            ->where(function ($q) {
                $q->where('account_type', 'expenses')
                    ->orWhere('category', 'Expense');
            })
            ->where($inIncome)
            ->active()
            ->get();

        $expenses = [];
        $totalExpenses = 0;

        foreach ($expenseAccounts as $account) {
            $balance = $this->getAccountBalance($account, $startDate, $endDate);
            if (abs($balance) > 0.01) {
                $expenses[] = [
                    'account_code' => $account->account_code,
                    'account_name' => $account->account_name,
                    'amount' => abs($balance),
                ];
                $totalExpenses += abs($balance);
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
            'monthly_trend' => $this->buildIncomeStatementMonthlyTrend($revenueAccounts, $expenseAccounts, $startDate->copy(), $endDate->copy()),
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

        $revSet = array_fill_keys($revIds, true);
        $expSet = array_fill_keys($expIds, true);
        $accounts = $revenueAccounts->concat($expenseAccounts)->unique('id')->keyBy('id');

        // Expect index support: journal_entries (status, entry_date); journal_entry_lines (account_id).
        $lineQuery = JournalEntryLine::query()
            ->select([
                'journal_entry_lines.id',
                'journal_entry_lines.account_id',
                'journal_entry_lines.debit_amount',
                'journal_entry_lines.credit_amount',
                'journal_entries.entry_date as entry_date',
            ])
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
            ->where('journal_entries.status', 'posted')
            ->whereBetween('journal_entries.entry_date', [$startDate->toDateString(), $endDate->copy()->endOfDay()->toDateTimeString()])
            ->whereIn('journal_entry_lines.account_id', $allIds)
            ->orderBy('journal_entry_lines.id');

        $tenantId = $this->currentReportTenantId();
        if ($tenantId !== null && Schema::hasColumn((new JournalEntry)->getTable(), 'tenant_id')) {
            $lineQuery->where('journal_entries.tenant_id', $tenantId);
        }

        $buckets = [];

        foreach ($lineQuery->lazy(2000) as $line) {
            $account = $accounts->get($line->account_id);
            if ($account === null) {
                continue;
            }
            $ym = Carbon::parse($line->entry_date)->format('Y-m');
            $net = $this->journalLineNetAmount($account, (float) $line->debit_amount, (float) $line->credit_amount);

            if (isset($revSet[$line->account_id])) {
                $buckets[$ym]['revenue'] = ($buckets[$ym]['revenue'] ?? 0) + $net;
            }
            if (isset($expSet[$line->account_id])) {
                $buckets[$ym]['expenses'] = ($buckets[$ym]['expenses'] ?? 0) + $net;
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

        // Opening balance
        $openingBalance = $this->getOpeningCashBalance($startDate);

        // الختامي = رصيد النقدية الفعلي، والتشغيل = التغير ناقص الاستثمار والتمويل والأخرى
        $closingBalance = $this->getOpeningCashBalance($endDate->copy()->addDay());
        $netIncome = $this->getIncomeStatement($period, $startDate, $endDate)['net_income'];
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
     * Generate Accounts Receivable Aging Report
     */
    public function getAccountsReceivableAging(?Carbon $date = null): array
    {
        $date = $date ?? now();

        $invoices = Invoice::whereIn('status', ['sent', 'partially_paid', 'overdue'])
            ->where('due_date', '<=', $date)
            ->with('client')
            // shortcut: الفواتير المسددة بالكامل بعد التاريخ تُستبعد بحالتها؛ حساب تاريخي كامل يحتاج سجل حالات
            ->withSum(['payments as paid_total' => fn ($q) => $q->where('status', 'completed')
                ->whereDate('payment_date', '<=', $date)], 'amount')
            ->get();

        $aging = [];
        $totalByAge = [
            'current' => 0,      // 0-30 days
            '31_60' => 0,        // 31-60 days
            '61_90' => 0,        // 61-90 days
            'over_90' => 0,      // Over 90 days
        ];

        foreach ($invoices as $invoice) {
            $paid = (float) ($invoice->paid_total ?? 0);
            $remaining = (float) $invoice->total - $paid;

            if ($remaining <= 0) {
                continue;
            }

            $daysPastDue = (int) $invoice->due_date->copy()->startOfDay()->diffInDays($date->copy()->startOfDay());
            $ageCategory = 'current';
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
                'invoice_date' => $invoice->invoice_date->toDateString(),
                'due_date' => $invoice->due_date->toDateString(),
                'total' => $invoice->total,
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
        return app(InventoryPostingService::class)->payableAging($date ?? now());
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
            ->where('status', '!=', 'cancelled')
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
                'debit' => (float) $inv->total,
                'credit' => 0.0,
                'balance' => null,
            ];
        }

        // مدفوعات العميل (المكتملة فقط)
        $payments = Payment::where('client_id', $clientId)
            ->where('status', 'completed')
            ->where('payment_date', '<=', $endDate)
            ->orderBy('payment_date')
            ->orderBy('id')
            ->get();

        foreach ($payments as $pay) {
            $date = $pay->payment_date?->toDateString() ?? $pay->created_at->toDateString();
            $transactions[] = [
                'date' => $date,
                'type' => 'payment',
                'reference' => $pay->payment_number,
                'description' => 'مدفوعة رقم '.$pay->payment_number.($pay->invoice_number ? ' - فاتورة '.$pay->invoice_number : (str_starts_with((string) $pay->idempotency_key, 'visit-fee-') || str_starts_with((string) $pay->idempotency_key, 'price-3d-') ? ' - '.$pay->description : '')),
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
                'credit' => (float) $cn->amount,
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
        ?int $analysisId = null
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
        $accountLines = fn () => JournalEntryLine::where('account_id', $accountId)
            ->when($analysisIds, fn ($q) => $q->whereIn('analysis_id', $analysisIds));

        $lines = $accountLines()
            ->whereHas('journalEntry', function ($query) use ($startDate, $endDate) {
                // مقارنة بالتاريخ فقط حتى لا يسقط يوم البداية
                $query->where('status', 'posted')
                    ->whereDate('entry_date', '>=', $startDate->toDateString())
                    ->whereDate('entry_date', '<=', $endDate->toDateString());
                $this->constrainJournalEntryRelationForReport($query);
            })
            ->with('journalEntry')
            ->get()
            ->sortBy(function ($line) {
                return $line->journalEntry->entry_date?->format('Y-m-d').'-'.str_pad((string) $line->journalEntry->id, 8, '0', STR_PAD_LEFT);
            })
            ->values();

        if ($analysis) {
            // رصيد الحساب الافتتاحي غير موزع على التحليلات: يُحسب من قيود التحليل السابقة فقط
            $before = $accountLines()->whereHas('journalEntry', function ($query) use ($startDate) {
                $query->where('status', 'posted')->whereDate('entry_date', '<', $startDate->toDateString());
                $this->constrainJournalEntryRelationForReport($query);
            });
            $openingBalance = $this->journalLineNetAmount($account, (float) (clone $before)->sum('debit_amount'), (float) (clone $before)->sum('credit_amount'));
        } else {
            $openingBalance = $this->getAccountBalanceAsOf(
                $account,
                $startDate->copy()->subDay(),
                Carbon::create(2000, 1, 1)
            );
        }

        $runningBalance = $openingBalance;
        $entries = [];

        foreach ($lines as $line) {
            $je = $line->journalEntry;
            $debit = (float) $line->debit_amount;
            $credit = (float) $line->credit_amount;

            if ($account->normal_balance === 'Debit') {
                $runningBalance += $debit - $credit;
            } else {
                $runningBalance += $credit - $debit;
            }

            $entries[] = [
                'date' => $je->entry_date?->format('Y-m-d'),
                'entry_number' => $je->entry_number,
                'description' => $line->description ?: $je->description,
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
            'total_debit' => round(collect($entries)->sum('debit'), 2),
            'total_credit' => round(collect($entries)->sum('credit'), 2),
            'closing_balance' => round($runningBalance, 2),
        ];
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

        $query = Expense::whereBetween('expense_date', [$startDate->toDateString(), $endDate->copy()->endOfDay()->toDateTimeString()])
            ->whereIn('status', ['approved', 'paid']);

        if ($projectId) {
            $query->where('project_id', $projectId);
        }

        if ($departmentId) {
            $query->where('department_id', $departmentId);
        }

        $expenses = $query->with(['account', 'project', 'department'])->get();

        // Group by category
        $byCategory = $expenses->groupBy('category')->map(function ($group) {
            return [
                'category' => $group->first()->category,
                'count' => $group->count(),
                'total' => $group->sum('amount'),
                'expenses' => $group->map(fn ($e) => [
                    'id' => $e->id,
                    'expense_number' => $e->expense_number,
                    'description' => $e->description,
                    'amount' => $e->amount,
                    'date' => $e->expense_date?->toDateString() ?? '',
                    'payment_method' => $e->payment_method,
                ])->values(),
            ];
        })->values();

        $byPaymentMethod = $expenses->groupBy(fn ($e) => $e->payment_method ?? '')->map(fn ($group) => [
            'payment_method' => $group->first()->payment_method,
            'label' => $group->first()->payment_method ? $group->first()->payment_method_label : 'غير محدد',
            'count' => $group->count(),
            'total' => $group->sum('amount'),
        ])->values();

        // Group by project
        $byProject = $expenses->whereNotNull('project_id')
            ->groupBy('project_id')
            ->map(function ($group) {
                $project = $group->first()->project;

                return [
                    'project_id' => $project?->id,
                    'project_name' => $project?->name,
                    'total' => $group->sum('amount'),
                    'count' => $group->count(),
                ];
            })->values();

        // Group by department
        $byDepartment = $expenses->whereNotNull('department_id')
            ->groupBy('department_id')
            ->map(function ($group) {
                $department = $group->first()->department;

                return [
                    'department_id' => $department?->id,
                    'department_name' => $department?->name,
                    'total' => $group->sum('amount'),
                    'count' => $group->count(),
                ];
            })->values();

        return [
            'period' => $period,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'total_expenses' => $expenses->sum('amount'),
            'total_count' => $expenses->count(),
            'by_category' => $byCategory,
            'by_project' => $byProject,
            'by_department' => $byDepartment,
            'by_payment_method' => $byPaymentMethod,
        ];
    }

    private const PROFITABILITY_METHODOLOGY = 'الربحية = المحصّل فعلياً من العميل في الفترة (دفعات كاملة وجزئية ودفعات فواتير ملفات العملاء) − (مصاريف المشروع المعتمدة/المدفوعة + مصروفات العهد + المرتبات + المواد والتكاليف الأخرى المرحّلة على مركز تكلفة المشروع + ضريبة ورسوم الفواتير). الهامش = الربح ÷ صافي الإيراد التشغيلي (قبل الضريبة). «الموازنة» و«فعليها» لمركز تكلفة المشروع عن مدة الموازنة نفسها.';

    /**
     * تكاليف المشاريع المرحّلة على مراكز تكلفتها: عهد ومرتبات ومواد وغيرها.
     * قيود جدول المصروفات مستبعدة لأنها محسوبة من الجدول نفسه.
     */
    private function projectLedgerCosts(Carbon $startDate, Carbon $endDate, ?int $projectId): \Illuminate\Support\Collection
    {
        // القيد العكسي يأخذ مرجع القيد الأصلي
        $reference = "COALESCE(o.reference_type, journal_entries.reference_type, '')";
        $net = 'l.debit_amount - l.credit_amount';

        return JournalEntry::query()
            ->join('journal_entry_lines as l', 'l.journal_entry_id', '=', 'journal_entries.id')
            ->join('chart_of_accounts as a', 'a.id', '=', 'l.account_id')
            ->join('cost_centers as c', 'c.id', '=', 'l.cost_center_id')
            ->leftJoin('journal_entries as o', fn ($j) => $j->on('o.id', '=', 'journal_entries.reference_id')
                ->where('journal_entries.reference_type', '=', 'journal_entry_reversal'))
            ->where('journal_entries.status', 'posted')
            ->where(fn ($q) => $q->whereNull('journal_entries.entry_type')->orWhere('journal_entries.entry_type', '!=', 'Closing'))
            ->whereDate('journal_entries.entry_date', '>=', $startDate)
            ->whereDate('journal_entries.entry_date', '<=', $endDate)
            ->where('a.account_type', 'expenses')
            ->whereNotNull('c.project_id')
            ->when($projectId, fn ($q) => $q->where('c.project_id', $projectId))
            ->whereRaw("{$reference} != 'expense'")
            ->groupBy('c.project_id')
            ->selectRaw("c.project_id, SUM({$net}) as total")
            ->selectRaw("SUM(CASE WHEN {$reference} IN (?, ?) THEN {$net} ELSE 0 END) as custody", [Custody::class, CustodyExpense::class])
            ->selectRaw("SUM(CASE WHEN {$reference} = 'salary' THEN {$net} ELSE 0 END) as salaries")
            ->toBase()
            ->get()
            ->keyBy('project_id');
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
            $amount = (float) $p->amount;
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
            ->get();
        $covered = \App\Models\Finance\Payment::query()->where('status', 'completed')
            ->whereIn('invoice_id', $invoices->pluck('id'))
            ->groupBy('invoice_id')->selectRaw('invoice_id, SUM(amount) as paid')
            ->pluck('paid', 'invoice_id');
        foreach ($invoices as $invoice) {
            $rest = round((float) $invoice->total - (float) ($covered[$invoice->id] ?? 0), 2);
            if ($rest > 0) {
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

        $expenseStats = Expense::query()
            ->whereNotNull('project_id')
            ->whereBetween('expense_date', [$startDate->toDateString(), $endDate->copy()->endOfDay()->toDateTimeString()])
            ->whereIn('status', ['approved', 'paid'])
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->groupBy('project_id')
            ->selectRaw('project_id, SUM(amount) as expenses')
            ->get()
            ->keyBy('project_id');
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

    protected function getAccountsByType(string $type, Carbon $asOf): array
    {
        $accounts = $this->chartOfAccountsQuery()
            ->where(function ($q) use ($type) {
                $q->where('account_type', $type)
                    ->orWhere('category', ucfirst($type));
            })
            ->active()
            ->get();

        $result = [];
        foreach ($accounts as $account) {
            $balance = $this->getAccountBalanceAsOf($account, $asOf);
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

    /** حركة الحساب من القيود المرحّلة بين تاريخين. */
    protected function getAccountBalance(ChartOfAccount $account, Carbon $startDate, Carbon $endDate): float
    {
        $lines = JournalEntryLine::where('account_id', $account->id)
            ->whereHas('journalEntry', function ($q) use ($startDate, $endDate) {
                $q->where('status', 'posted')
                    ->whereBetween('entry_date', [$startDate->toDateString(), $endDate->copy()->endOfDay()->toDateTimeString()]);
                $this->constrainJournalEntryRelationForReport($q);
            })
            ->get();

        $debit = $lines->sum('debit_amount');
        $credit = $lines->sum('credit_amount');

        return (float) ($account->normal_balance === 'Debit' ? $debit - $credit : $credit - $debit);
    }

    /**
     * صافي حركة كل حساب غير نقدي من نوع نشاط معيّن (دائن − مدين: الموجب دخول نقدي والسالب خروج).
     *
     * @return \Illuminate\Support\Collection<int, array{type: string, amount: float}>
     */
    protected function activityMovements(string $activity, Carbon $startDate, Carbon $endDate): \Illuminate\Support\Collection
    {
        $accounts = $this->chartOfAccountsQuery()
            ->where('activity_type', $activity)
            ->whereNotIn('id', $this->cashAccounts()->modelKeys())
            ->active()
            ->pluck('account_type', 'id');

        return JournalEntryLine::whereIn('account_id', $accounts->keys())
            ->whereHas('journalEntry', function ($q) use ($startDate, $endDate) {
                $q->where('status', 'posted')
                    // قيد الإقفال ينقل أرصدة ولا يحرّك نقدية
                    ->where(fn ($w) => $w->whereNull('entry_type')->orWhere('entry_type', '!=', 'Closing'))
                    ->whereBetween('entry_date', [$startDate->toDateString(), $endDate->copy()->endOfDay()->toDateTimeString()]);
                $this->constrainJournalEntryRelationForReport($q);
            })
            ->groupBy('account_id')
            ->selectRaw('account_id, SUM(credit_amount - debit_amount) as amount')
            ->toBase()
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
        return $this->chartOfAccountsQuery()
            ->where('account_type', 'assets')
            ->where(function ($q) {
                $q->where('account_code', 'like', '11%')
                    ->orWhere('account_name', 'like', '%نقدية%')
                    ->orWhere('account_name', 'like', '%صندوق%')
                    ->orWhere('account_name', 'like', '%بنك%');
            })
            ->active()
            ->get();
    }

    /**
     * الرصيد الافتتاحي = مجموع أرصدة النقدية والبنوك حتى نهاية اليوم السابق لبداية الفترة
     */
    protected function getOpeningCashBalance(Carbon $date): float
    {
        $dayBefore = $date->copy()->subDay();

        $total = 0;
        foreach ($this->cashAccounts() as $account) {
            $total += $this->getAccountBalanceAsOf($account, $dayBefore);
        }

        return (float) $total;
    }

    /**
     * رصيد حساب حتى تاريخ معيّن من قيود اليومية (مع أو بدون فترات محاسبية)
     */
    protected function getAccountBalanceAsOf(ChartOfAccount $account, Carbon $asOfDate): float
    {
        return $this->getAccountBalance($account, Carbon::create(2000, 1, 1), $asOfDate);
    }
}
