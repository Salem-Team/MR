<?php

namespace App\Services\Finance;

use App\Models\Custody;
use App\Models\CustodyExpense;
use App\Models\Finance\BankAccount;
use App\Models\Finance\Budget;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CostCenter;
use App\Models\Finance\CreditNote;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\GovernmentInvoice;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\Payment;
use App\Models\Finance\PettyCash;
use App\Models\Finance\PriceQuote;
use App\Models\Finance\Reconciliation;
use App\Models\Finance\Voucher;
use App\Models\Salary;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\FinanceBranch;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/** أرقام صفحتي «نظرة عامة» للمالية وللتقارير. الأرباح والنقدية من القيود المرحّلة. */
class FinanceOverviewService
{
    /** نفس مسميات شاشة المصروفات؛ بنود المقايسة تظهر باسمها كما هي. */
    private const EXPENSE_CATEGORIES = [
        'operating' => 'مصروفات تشغيلية', 'administrative' => 'مصروفات إدارية', 'marketing' => 'مصروفات تسويقية',
        'maintenance' => 'مصروفات صيانة', 'travel' => 'مصروفات سفر', 'other' => 'مصروفات أخرى',
    ];

    public const RANGES = ['month' => 'هذا الشهر', 'quarter' => 'هذا الربع', 'year' => 'هذه السنة'];

    private ReportService $reports;

    public function __construct(ReportService $reports)
    {
        $this->reports = $reports->remembering();
    }

    private ?int $branchId = null;

    /** الأرباح والنقدية والذمم والمستندات لفرع واحد؛ null = كل الفروع. */
    public function forBranch(?int $branchId): static
    {
        $this->branchId = $branchId;
        $this->reports = $this->reports->forBranch($branchId);

        return $this;
    }

    /**
     * @param  string|array{0: string, 1: string}  $range  مفتاح من RANGES أو [من، إلى]
     * @return array{0: Carbon, 1: Carbon}
     */
    public function dates(string|array $range): array
    {
        return is_array($range)
            ? [Carbon::parse($range[0])->startOfDay(), Carbon::parse($range[1])->endOfDay()]
            : [now()->startOf($range), now()->endOfDay()];
    }

    /** ملخص القوائم والمقارنة بنفس عدد الأيام من الفترة السابقة. */
    public function ledger(string|array $range): array
    {
        [$start, $end] = $this->dates($range);
        $previousEnd = match ($range) {
            'month' => $end->copy()->subMonthNoOverflow(),
            'quarter' => $end->copy()->subMonthsNoOverflow(3),
            'year' => $end->copy()->subYearNoOverflow(),
            // فترة مخصصة: نفس عدد الأيام قبلها مباشرة
            default => $start->copy()->subDay()->endOfDay(),
        };
        $previousStart = is_array($range)
            ? $previousEnd->copy()->subDays((int) $start->diffInDays($end->copy()->startOfDay()))->startOfDay()
            : $previousEnd->copy()->startOf($range);

        $income = $this->reports->getIncomeStatement(null, $start, $end, false);
        $previous = $this->reports->getIncomeStatement(null, $previousStart, $previousEnd, false);
        $cash = $this->reports->getCashFlow(null, $start, $end);

        return [
            'revenue' => ['value' => $income['revenue']['total'], 'previous' => $previous['revenue']['total']],
            'expenses' => ['value' => $income['expenses']['total'], 'previous' => $previous['expenses']['total']],
            'net' => ['value' => $income['net_income'], 'previous' => $previous['net_income']],
            'cash' => ['value' => $cash['closing_balance'], 'previous' => $cash['opening_balance']],
            'expense_items' => collect($income['expenses']['items'])->sortByDesc('amount')->values()->all(),
            'cash_flow' => $cash,
        ];
    }

    /** إيرادات ومصروفات كل شهر داخل الفترة. */
    public function trend(string|array $range): array
    {
        [$start, $end] = $this->dates($range);

        return $this->reports->getIncomeStatement(null, $start, $end)['monthly_trend'];
    }

    /** المتبقي على العملاء من الفواتير المفتوحة بعد خصم الدفعات المكتملة وإشعارات الائتمان المطبقة. */
    public function receivables(?Carbon $asOf = null): array
    {
        $open = FinanceBranch::limit(Invoice::whereIn('status', ['sent', 'partially_paid', 'overdue']), $this->branchId)
            ->when($asOf, fn ($q) => $q->whereDate('invoice_date', '<=', $asOf))
            ->withSum(['payments as paid_total' => fn ($q) => $q->where('status', 'completed')
                ->when($asOf, fn ($p) => $p->whereDate('payment_date', '<=', $asOf))], 'amount')
            ->withCredited($asOf)
            ->get()
            ->map(fn ($i) => ['remaining' => $i->toEgp(max(0, (float) $i->total - (float) $i->credited_total - (float) $i->paid_total)), 'late' => $i->due_date && $i->due_date->lt(today())])
            ->where('remaining', '>', 0);

        return [
            'total' => round($open->sum('remaining'), 2),
            'overdue' => round($open->where('late', true)->sum('remaining'), 2),
            'overdue_count' => $open->where('late', true)->count(),
        ];
    }

    /** أكثر الموازنات استهلاكاً في السنة الحالية. */
    public function budgets(): array
    {
        // shortcut: استعلام فعلي لكل موازنة؛ يُجمَّع في استعلام واحد إذا صارت بالمئات
        return Budget::with(['project', 'account'])->where('year', now()->year)->get()
            ->map(function (Budget $b) {
                $actual = $b->actual();

                return [
                    'id' => $b->id,
                    'name' => implode(' — ', array_filter([Budget::TYPES[$b->type], $b->project?->name, $b->account?->account_name, $b->quarter ? "ربع {$b->quarter}" : null])),
                    'amount' => $b->amount,
                    'actual' => $actual,
                    'percent' => $b->amount > 0 ? round($actual / $b->amount * 100, 1) : 0,
                    // المبيعات فوق الموازنة جيدة، وغيرها تجاوز
                    'over' => $b->type !== 'sales' && $actual > $b->amount,
                ];
            })->sortByDesc('percent')->values()->all();
    }

    public function payablesTotal(Carbon $asOf): float
    {
        return $this->reports->getAccountsPayableAging($asOf)['grand_total'];
    }

    /** ما ينتظر إجراءً، حسب صلاحيات المستخدم. */
    public function actions(User $user): array
    {
        $overdue = $this->receivables();

        $rows = [
            ['فواتير تجاوزت الاستحقاق', 'tabler-alarm', '/finance/reports/accounts-receivable', 'finance.reports.view', fn () => ['count' => $overdue['overdue_count'], 'amounts' => [['amount' => $overdue['overdue'], 'currency' => 'EGP']]]],
            ['قيود مسودة لم تُرحّل', 'tabler-notebook', '/finance/journal-entries?status=draft', 'finance.journal_entries.view', fn () => $this->sum(JournalEntry::where('status', 'draft'), 'total_debit')],
            ['مصروفات بانتظار الاعتماد', 'tabler-receipt-2', '/finance/expenses?status=pending', 'finance.expenses.view', fn () => $this->sum(Expense::where('status', 'pending'), 'amount', true)],
            ['مدفوعات معلّقة', 'tabler-cash-banknote', '/finance/payments?status=pending', 'finance.payments.view', fn () => $this->sum(Payment::where('status', 'pending'), 'amount', true)],
            ['عهد بانتظار الموافقة', 'tabler-shield-dollar', '/custodies', 'finance.custodies.view', fn () => $this->sum($this->custodies($user)->whereIn('status', [Custody::STATUS_PENDING_ACCOUNTANT_APPROVAL, Custody::STATUS_PENDING_ADMIN_APPROVAL]), 'amount')],
            ['مصروفات عهد بانتظار الاعتماد', 'tabler-receipt', '/custodies', 'finance.custodies.view', fn () => $this->sum(CustodyExpense::where('status', 'pending')->whereIn('custody_id', $this->custodies($user)->select('custodies.id')), 'amount')],
            ['مصروفات صندوق صغير معلّقة', 'tabler-wallet', '/finance/petty-cash?status=pending', 'finance.petty_cash.view', fn () => $this->sum(PettyCash::where('status', 'pending'), 'amount', true)],
            ['رواتب لم تُصرف', 'tabler-users', '/hr/salaries?status=pending', 'hr.salaries.view_all', fn () => $this->sum($this->salaries($user)->where('status', '!=', 'paid'), 'net_salary')],
            ['تسويات بنكية بها فروق', 'tabler-building-bank', '/finance/reconciliations', 'finance.reconciliations.view', fn () => $this->sum(Reconciliation::whereRaw('ABS(difference) > 0.01'), 'ABS(difference)')],
            ['إشعارات ائتمان معلّقة', 'tabler-file-minus', '/finance/credit-notes?status=pending', 'finance.credit_notes.view', fn () => $this->sum(CreditNote::where('status', 'pending'), 'amount', true)],
        ];

        return collect($rows)->filter(fn ($r) => $user->can($r[3]))
            ->map(fn ($r) => ['title' => $r[0], 'icon' => $r[1], 'href' => $r[2]] + $r[4]())
            ->where('count', '>', 0)->values()->all();
    }

    /** سطر لكل شاشة من شاشات المالية: العدد والمبلغ في الفترة. */
    public function modules(string|array $range, User $user): array
    {
        [$start, $end] = $this->dates($range);
        $in = fn (Builder $q, string $column) => $q->whereDate($column, '>=', $start)->whereDate($column, '<=', $end);
        $salaryMonth = fn (Carbon $d) => $d->year * 100 + $d->month;

        $rows = [
            ['الفواتير', 'tabler-file-text', '/finance/invoices', 'finance.invoices.view', 'بدون المسودات', fn () => $this->sum($in(Invoice::where('status', '!=', 'draft'), 'invoice_date'), 'total', true)],
            ['المدفوعات المحصّلة', 'tabler-cash-banknote', '/finance/payments', 'finance.payments.view', 'المكتملة', fn () => $this->sum($in(Payment::where('status', 'completed'), 'payment_date'), 'amount', true)],
            ['المقايسات وعروض الأسعار', 'tabler-file-dollar', '/finance/price-quotes', 'finance.price_quotes.view', null, fn () => $this->sum($in(PriceQuote::query(), 'quote_date'), 'total', true)],
            ['الفواتير الحكومية', 'tabler-building', '/finance/government-invoices', 'finance.government_invoices.view', 'المعتمدة والمدفوعة', fn () => $this->sum($in(GovernmentInvoice::whereIn('status', ['approved', 'paid']), 'invoice_date'), 'total', true)],
            ['إشعارات الائتمان', 'tabler-file-minus', '/finance/credit-notes', 'finance.credit_notes.view', 'المطبّقة', fn () => $this->sum($in(CreditNote::where('status', 'applied'), 'issue_date'), 'amount', true)],
            ['المصروفات', 'tabler-receipt-2', '/finance/expenses', 'finance.expenses.view', 'المعتمدة والمدفوعة', fn () => $this->sum($in(Expense::whereIn('status', ['approved', 'paid']), 'expense_date'), 'amount', true)],
            ['الصندوق الصغير', 'tabler-wallet', '/finance/petty-cash', 'finance.petty_cash.view', 'المعتمد والمسترد', fn () => $this->sum($in(PettyCash::whereIn('status', ['approved', 'reimbursed']), 'expense_date'), 'amount', true)],
            ['دفعات الموردين', 'tabler-truck', '/finance/supplier-payments', 'finance.supplier_payments.view', null, fn () => $this->sum($in(SupplierPayment::query(), 'payment_date'), 'amount')],
            ['العهد المفتوحة', 'tabler-shield-dollar', '/custodies', 'finance.custodies.view', 'المتبقي مع الموظفين الآن', fn () => $this->sum($this->custodies($user)->where('status', Custody::STATUS_APPROVED), 'remaining_amount')],
            ['الرواتب المصروفة', 'tabler-users', '/hr/salaries', 'hr.salaries.view_all', null, fn () => $this->sum($this->salaries($user)->where('status', 'paid')->whereRaw('year * 100 + month BETWEEN ? AND ?', [$salaryMonth($start), $salaryMonth($end)]), 'net_salary')],
            ['قيود اليومية', 'tabler-notebook', '/finance/journal-entries', 'finance.journal_entries.view', 'المرحّلة', fn () => $this->sum($in(JournalEntry::where('status', 'posted'), 'entry_date'), 'total_debit')],
            ['سندات القبض والصرف', 'tabler-file-certificate', '/finance/vouchers', 'finance.vouchers.view', 'حسب تاريخ الإصدار', fn () => ['count' => $in(Voucher::query(), 'created_at')->count(), 'amounts' => []]],
            ['دليل الحسابات', 'tabler-list-tree', '/finance/chart-of-accounts', 'finance.chart_of_accounts.view', 'الحسابات النشطة', fn () => ['count' => ChartOfAccount::where('is_active', true)->count(), 'amounts' => []]],
            ['مراكز التكلفة', 'tabler-target', '/finance/cost-centers', 'finance.cost_centers.view', 'النشطة', fn () => ['count' => CostCenter::where('is_active', true)->count(), 'amounts' => []]],
        ];

        return collect($rows)->filter(fn ($r) => $user->can($r[3]))
            ->map(fn ($r) => ['title' => $r[0], 'icon' => $r[1], 'href' => $r[2], 'note' => $r[4]] + $r[5]())
            ->values()->all();
    }

    /** إيراد ومصروف كل مركز تكلفة في الفترة. */
    public function costCenters(string|array $range): array
    {
        [$start, $end] = $this->dates($range);
        $names = CostCenter::pluck('name', 'id');

        return JournalEntry::query()->withoutClosing()
            ->join('journal_entry_lines as l', 'l.journal_entry_id', '=', 'journal_entries.id')
            ->join('chart_of_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('journal_entries.status', 'posted')
            ->whereIn('a.account_type', ['revenue', 'expenses'])
            ->whereNotNull('l.cost_center_id')
            ->when($this->branchId, fn ($q) => $q->where('l.branch_id', $this->branchId))
            ->whereBetween('journal_entries.entry_date', [$start->toDateString(), $end->toDateTimeString()])
            ->groupBy('l.cost_center_id')
            ->toBase()
            ->selectRaw('l.cost_center_id as id, SUM(l.credit_amount - l.debit_amount) as net')
            ->get()
            ->map(fn ($r) => ['name' => $names[$r->id] ?? 'غير محدد', 'net' => round((float) $r->net, 2)])
            ->sortByDesc('net')->values()->all();
    }

    public function bankAccounts(): array
    {
        return FinanceBranch::limit(BankAccount::where('status', 'active'), $this->branchId)->orderByDesc('balance')->get()
            ->map(fn ($a) => ['id' => $a->id, 'name' => $a->account_name, 'bank' => $a->bank_name, 'balance' => (float) $a->balance, 'currency' => $a->balanceCurrency()])
            ->all();
    }

    public function recentEntries(): array
    {
        return FinanceBranch::limit(JournalEntry::where('status', 'posted'), $this->branchId)->latest('entry_date')->latest('id')->limit(8)->get()
            ->map(fn ($e) => ['id' => $e->id, 'number' => $e->entry_number, 'date' => $e->entry_date?->toDateString(), 'description' => $e->description, 'amount' => (float) $e->total_debit])
            ->all();
    }

    public function fiscalPeriod(): ?array
    {
        $period = FiscalPeriod::getCurrentPeriod();

        return $period ? ['name' => $period->period_name, 'end' => $period->end_date->toDateString()] : null;
    }

    /** العدد والمجموع؛ لا تُجمع عملات مختلفة في رقم واحد. */
    private function sum(Builder $query, string $column, bool $hasCurrency = false): array
    {
        $rows = FinanceBranch::limit($query, $this->branchId)->toBase()
            ->selectRaw('COUNT(*) as n, COALESCE(SUM('.$column.'), 0) as total, '.($hasCurrency ? 'currency' : "'EGP'").' as currency')
            ->when($hasCurrency, fn ($q) => $q->groupBy('currency'))
            ->get();

        return [
            'count' => (int) $rows->sum('n'),
            'amounts' => $rows->map(fn ($r) => ['amount' => round((float) $r->total, 2), 'currency' => $r->currency ?: 'EGP'])->values()->all(),
        ];
    }

    /** نفس نطاق رؤية العهد في شاشتها. */
    private function custodies(User $user): Builder
    {
        return Custody::query()
            ->when($user->shouldScopeQueriesToBranch(), fn ($q) => $q->whereHas('employee', fn ($e) => $e->where('branch_id', (int) $user->branch_id)))
            ->when(! $user->shouldScopeQueriesToBranch() && ! $user->isSuperAdminOrAdmin() && ! $user->hasPermission('finance.custodies.approve'),
                fn ($q) => $q->where(fn ($w) => $w->where('custodies.employee_id', $user->id)->orWhere('custodies.created_by', $user->id)));
    }

    private function salaries(User $user): Builder
    {
        return Salary::query()
            ->when($user->shouldScopeQueriesToBranch(), fn ($q) => $q->whereHas('user', fn ($u) => $u->where('branch_id', (int) $user->branch_id)));
    }

    /** بطاقة لكل تقرير بأهم أرقامه، والروابط تحمل نفس الفترة. */
    public function reportCards(string|array $range, array $ledger, User $user): array
    {
        [$start, $end] = $this->dates($range);
        $dates = ['start_date' => $start->toDateString(), 'end_date' => $end->toDateString()];
        $link = fn (string $path) => "/finance/reports/{$path}?".http_build_query($dates);
        $money = fn (string $label, $value) => ['label' => $label, 'value' => round((float) $value, 2), 'money' => true];
        $number = fn (string $label, $value) => ['label' => $label, 'value' => $value, 'money' => false];

        $trial = $this->reports->getTrialBalance(null, $start, $end);
        $sheet = $this->reports->getBalanceSheet(null, $end);
        $expenses = $this->reports->expensesByCategory($start, $end);
        $projects = $this->reports->getProjectProfitability(null, $start, $end)['projects'] ?? [];
        $receivable = $this->reports->getAccountsReceivableAging($end);
        $payable = $this->reports->getAccountsPayableAging($end);
        $centers = $this->costCenters($range);
        $entries = FinanceBranch::limit(JournalEntry::where('status', 'posted')->whereBetween('entry_date', [$start->toDateString(), $end->toDateTimeString()]), $this->branchId);
        $flow = $ledger['cash_flow'];
        $balanced = fn (bool $ok) => ['ok' => $ok, 'label' => $ok ? 'متوازن' : 'غير متوازن'];

        $groups = [
            ['title' => 'القوائم المالية', 'cards' => [
                ['title' => 'ميزان المراجعة', 'icon' => 'tabler-scale', 'href' => $link('trial-balance'), 'status' => $balanced($trial['is_balanced']), 'figures' => [$money('إجمالي المدين', $trial['total_debit']), $money('إجمالي الدائن', $trial['total_credit']), $number('حسابات لها رصيد', count($trial['accounts']))]],
                ['title' => 'الميزانية العمومية', 'icon' => 'tabler-building-bank', 'href' => $link('balance-sheet'), 'status' => $balanced($sheet['is_balanced']), 'figures' => [$money('الأصول', $sheet['assets']['total']), $money('الالتزامات', $sheet['liabilities']['total']), $money('حقوق الملكية', $sheet['equity']['total'])]],
                ['title' => 'قائمة الدخل', 'icon' => 'tabler-chart-line', 'href' => $link('income-statement'), 'figures' => [$money('الإيرادات', $ledger['revenue']['value']), $money('المصروفات', $ledger['expenses']['value']), $money('صافي الربح', $ledger['net']['value'])]],
                ['title' => 'التدفق النقدي', 'icon' => 'tabler-arrows-exchange', 'href' => $link('cash-flow'), 'figures' => [$money('أول الفترة', $flow['opening_balance']), $money('صافي التغير', $flow['net_change']), $money('آخر الفترة', $flow['closing_balance'])]],
            ]],
            ['title' => 'الذمم والحسابات', 'cards' => [
                ['title' => 'الذمم المدينة', 'icon' => 'tabler-user-dollar', 'href' => '/finance/reports/accounts-receivable', 'figures' => [$money('مستحق على العملاء', $receivable['grand_total']), $money('أقدم من 90 يوماً', $receivable['totals']['over_90']), $number('فواتير', count($receivable['invoices']))]],
                ['title' => 'الذمم الدائنة', 'icon' => 'tabler-truck', 'href' => '/finance/reports/accounts-payable', 'figures' => [$money('مستحق للموردين', $payable['grand_total']), $money('أقدم من 90 يوماً', $payable['totals']['over_90']), $number('مستندات', count($payable['invoices']))]],
                ['title' => 'كشف حساب العميل', 'icon' => 'tabler-file-description', 'href' => '/finance/reports/client-statement', 'figures' => [$number('عملاء لهم فواتير', Invoice::whereNotNull('client_id')->distinct()->count('client_id'))]],
                ['title' => 'دفتر الأستاذ العام', 'icon' => 'tabler-book', 'href' => $link('general-ledger'), 'figures' => [$number('قيود مرحّلة', (clone $entries)->count()), $money('إجمالي الحركة', (clone $entries)->sum('total_debit'))]],
            ]],
            ['title' => 'التحليل والمتابعة', 'cards' => array_values(array_filter([
                ['title' => 'تقرير الإيرادات', 'icon' => 'tabler-trending-up', 'href' => $link('revenue'), 'figures' => [$money('إيرادات الفترة', $ledger['revenue']['value']), $money('الفترة السابقة', $ledger['revenue']['previous'])]],
                ['title' => 'تقرير المصروفات', 'icon' => 'tabler-receipt-2', 'href' => $link('expense-report'), 'figures' => [$money('المصروفات المسجلة', $expenses->sum('total')), $number('عدد المصروفات', (int) $expenses->sum('count')), $number('أعلى بند', self::EXPENSE_CATEGORIES[$expenses->first()?->category ?? ''] ?? $expenses->first()?->category ?? '—')]],
                ['title' => 'ربحية المشاريع', 'icon' => 'tabler-chart-bar', 'href' => $link('project-profitability'), 'figures' => [$number('مشاريع لها حركة', count($projects)), $money('إجمالي الربح', collect($projects)->sum('profit')), $number('الأعلى ربحاً', $projects[0]['project_name'] ?? '—')]],
                ['title' => 'مراكز التكلفة', 'icon' => 'tabler-target', 'href' => $link('cost-centers'), 'figures' => [$number('مراكز لها حركة', count($centers)), $money('صافي المراكز', collect($centers)->sum('net')), $number('الأعلى صافياً', $centers[0]['name'] ?? '—')]],
                ['title' => 'التحليل العام والخاص', 'icon' => 'tabler-list-tree', 'href' => '/finance/reports/analyses', 'figures' => []],
                $user->can('finance.budgets.view') ? ['title' => 'الموازنة مقابل الفعلي', 'icon' => 'tabler-gauge', 'href' => '/finance/budgets', 'figures' => $this->budgetFigures($number)] : null,
                ['title' => 'تقرير مخصص', 'icon' => 'tabler-adjustments', 'href' => '/finance/reports/custom', 'figures' => []],
            ]))],
        ];

        return [
            'groups' => $groups,
            'aging' => ['receivable' => $receivable['totals'], 'payable' => $payable['totals']],
            'projects' => array_slice(array_map(fn ($p) => ['id' => $p['project_id'], 'name' => $p['project_name'], 'revenue' => $p['revenue'], 'costs' => $p['costs'], 'profit' => $p['profit']], $projects), 0, 5),
        ];
    }

    private function budgetFigures(\Closure $number): array
    {
        $budgets = collect($this->budgets());

        return [$number('موازنات السنة', $budgets->count()), $number('متجاوزة', $budgets->where('over', true)->count())];
    }
}
