<?php

namespace App\Http\Controllers\Finance;

use App\Exports\ChartOfAccountsExport;
use App\Exports\SimpleTableExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\ImportTemplateController;
use App\Http\Traits\AuthorizesCrud;
use App\Imports\ChartOfAccountsImport;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\FiscalPeriod;
use App\Services\Finance\ReportService;
use App\Support\AccountLog;
use App\Support\FinanceBranch;
use App\Support\Pdf\PdfExportHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Maatwebsite\Excel\Facades\Excel;

class ChartOfAccountController extends Controller
{
    use AuthorizesCrud;

    /** الدليل كله شجرة بأرصدة الفرع المختار؛ ?account يفتح حساباً في اللوحة، و?form يفتح نموذجه. */
    public function index(Request $request, ReportService $reports): InertiaResponse
    {
        $this->authorize('finance.chart_of_accounts.view');
        $reports = $reports->remembering()->forBranch(FinanceBranch::current($request));
        $accounts = ChartOfAccount::orderBy('account_code')->get([
            'id', 'account_code', 'account_name', 'account_type', 'parent_account_id', 'branch_id', 'description', 'opening_balance', 'is_active',
            ...array_keys(ChartOfAccount::ATTRIBUTE_RULES),
        ]);
        $balances = $reports->accountBalances();
        $branches = FinanceBranch::ofAccounts();
        $selected = $accounts->firstWhere('id', (int) $request->query('account'));
        $period = FiscalPeriod::getPeriodForDate(now());

        return Inertia::render('Finance/ChartOfAccounts/Index', [
            'accounts' => $accounts->map(fn (ChartOfAccount $a) => [
                ...$a->toArray(),
                'opening_balance' => (float) $a->opening_balance,
                'balance' => $balances[$a->id]['balance'] ?? 0.0,
                // فرع الخزينة أو البنك يأتي من شاشة الخزائن ولا يُغيَّر من هنا
                'effective_branch_id' => $branches[$a->id] ?? null,
            ]),
            'detail' => fn () => $selected ? [
                'id' => $selected->id,
                ...($balances[$selected->id] ?? ['opening' => 0.0, 'debit' => 0.0, 'credit' => 0.0]),
                'subledger' => $reports->accountSubledger($selected),
                'analyses' => $reports->accountAnalyses($selected),
                'log' => AccountLog::present(AccountLog::query()->where('model_id', $selected->id)->limit(5)->get()),
            ] : null,
            'suggestedCode' => fn () => $this->suggestedCode($request, $accounts),
            'period' => $period?->only(['period_name', 'status']),
            'trashCount' => fn () => $request->user()->can('finance.chart_of_accounts.delete')
                ? FinanceBranch::limit(ChartOfAccount::onlyTrashed(), FinanceBranch::lockedTo($request->user()))->count() : 0,
            'boqTrades' => AccountAnalysisController::boqTrades(),
            'importPreview' => fn () => $request->session()->get('accounts_import'),
            'canLedger' => (bool) $request->user()->can('finance.reports.view'),
            'can' => $this->crudCan($request, [
                'create' => 'finance.chart_of_accounts.create',
                'edit' => 'finance.chart_of_accounts.edit',
                'delete' => 'finance.chart_of_accounts.delete',
            ]),
        ]);
    }

    /** الكود الذي سيأخذه حساب جديد تحت ?under، أو رئيسي من نوع ?type. */
    private function suggestedCode(Request $request, Collection $accounts): ?string
    {
        $parent = $accounts->firstWhere('id', (int) $request->query('under'));
        $type = $parent?->account_type ?? $request->query('type');

        return in_array($type, ChartOfAccount::TYPES, true) ? ChartOfAccount::suggestCode($type, $parent) : null;
    }

    /** الإضافة والتعديل في لوحة الدليل نفسها. */
    public function create(): RedirectResponse
    {
        $this->authorize('finance.chart_of_accounts.create');

        return redirect()->route('finance.chart-of-accounts.index', ['form' => 'new']);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $this->authorize('finance.chart_of_accounts.create');
        $this->inheritType($request);
        $validated = $request->validateForm([
            'account_code' => 'nullable|string|max:20|unique:chart_of_accounts',
            'account_name' => 'required|string|max:255',
            'account_type' => 'required|in:assets,liabilities,equity,revenue,expenses',
            'parent_account_id' => 'nullable|exists:chart_of_accounts,id,deleted_at,NULL',
            'branch_id' => 'nullable|exists:branches,id',
            'description' => 'nullable|string',
            'opening_balance' => 'nullable|numeric|min:0',
            'is_active' => 'boolean',
            ...ChartOfAccount::ATTRIBUTE_RULES,
            'statement_impact' => ChartOfAccount::statementImpactRule($request->string('account_type')->value()),
        ]);

        $validated['opening_balance'] = $validated['opening_balance'] ?? 0;
        $validated['current_balance'] = $validated['opening_balance'];
        $validated['is_active'] = $validated['is_active'] ?? true;
        if (empty($validated['normal_balance'])) {
            $validated['normal_balance'] = in_array($validated['account_type'], ['assets', 'expenses']) ? 'Debit' : 'Credit';
        }

        $this->ensureValidParent(new ChartOfAccount, $validated['parent_account_id'] ?? null, $validated['account_type']);
        $parent = isset($validated['parent_account_id']) ? ChartOfAccount::find($validated['parent_account_id']) : null;
        $validated['account_code'] = $validated['account_code'] ?? ChartOfAccount::suggestCode($validated['account_type'], $parent);

        $account = ChartOfAccount::create($validated);

        return redirect()->route('finance.chart-of-accounts.index', ['account' => $account->id])
            ->with('success', 'تم إنشاء الحساب بنجاح');
    }

    /**
     * Display the specified resource.
     */
    public function show(ChartOfAccount $chartOfAccount): InertiaResponse
    {
        $this->authorize('finance.chart_of_accounts.view');
        $chartOfAccount->load(['parent', 'children']);

        // قيود بلا مستأجر (قديمة/من الخلفية) يخفيها النطاق فتصبح العلاقة null؛ قيود مستأجر آخر تُستبعد
        $visible = fn ($q) => $q->withoutGlobalScope('tenant')->where(fn ($w) => $w
            ->whereNull('tenant_id')->orWhere('tenant_id', $chartOfAccount->tenant_id ?? ChartOfAccount::financeTenantId()));
        $lines = fn () => $chartOfAccount->journalEntryLines()->whereHas('journalEntry', $visible);

        // Get recent transactions
        $recentTransactions = $lines()
            ->with(['journalEntry' => $visible])
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        // Calculate balance summary
        $balanceSummary = [
            'opening_balance' => $chartOfAccount->opening_balance,
            'total_debits' => $lines()->sum('debit_amount'),
            'total_credits' => $lines()->sum('credit_amount'),
            'current_balance' => $chartOfAccount->current_balance,
        ];

        return Inertia::render('Finance/ChartOfAccounts/Show', [
            'account' => [
                'id' => $chartOfAccount->id,
                'account_code' => $chartOfAccount->account_code,
                'account_name' => $chartOfAccount->account_name,
                'account_type' => $chartOfAccount->account_type,
                'account_type_label' => $chartOfAccount->account_type_label,
                'parent_account_id' => $chartOfAccount->parent_account_id,
                'parent_account_name' => $chartOfAccount->parent?->account_name,
                'description' => $chartOfAccount->description,
                'opening_balance' => (float) $chartOfAccount->opening_balance,
                'current_balance' => (float) $chartOfAccount->current_balance,
                'is_active' => $chartOfAccount->is_active,
                'normal_balance' => $chartOfAccount->normal_balance,
                ...$chartOfAccount->only(array_keys(ChartOfAccount::ATTRIBUTE_RULES)),
            ],
            'recentTransactions' => $recentTransactions->map(function ($line) {
                return [
                    'id' => $line->id,
                    'description' => $line->description,
                    'debit_amount' => (float) $line->debit_amount,
                    'credit_amount' => (float) $line->credit_amount,
                    'journal_entry' => [
                        'id' => $line->journalEntry->id,
                        'entry_number' => $line->journalEntry->entry_number,
                        'entry_date' => $line->journalEntry->entry_date?->format('Y-m-d'),
                    ],
                ];
            }),
            'balanceSummary' => $balanceSummary,
        ]);
    }

    public function edit(ChartOfAccount $chartOfAccount): RedirectResponse
    {
        $this->authorize('finance.chart_of_accounts.edit');

        return redirect()->route('finance.chart-of-accounts.index', ['account' => $chartOfAccount->id, 'form' => 'edit']);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, ChartOfAccount $chartOfAccount)
    {
        $this->authorize('finance.chart_of_accounts.edit');
        $this->inheritType($request);
        $validated = $request->validateForm([
            'account_code' => 'required|string|max:20|unique:chart_of_accounts,account_code,'.$chartOfAccount->id,
            'account_name' => 'required|string|max:255',
            'account_type' => 'required|in:assets,liabilities,equity,revenue,expenses',
            'parent_account_id' => 'nullable|exists:chart_of_accounts,id,deleted_at,NULL',
            'branch_id' => 'nullable|exists:branches,id',
            'description' => 'nullable|string',
            'opening_balance' => 'sometimes|required|numeric|min:0',
            'is_active' => 'boolean',
            ...ChartOfAccount::ATTRIBUTE_RULES,
            'statement_impact' => ChartOfAccount::statementImpactRule($request->string('account_type')->value()),
        ]);

        if ($errors = $chartOfAccount->changeErrors($validated + ['parent_account_id' => null])) {
            throw ValidationException::withMessages($errors);
        }

        // الرصيد الحالي = الافتتاحي + الحركات
        if (isset($validated['opening_balance'])) {
            $validated['current_balance'] = round((float) $chartOfAccount->current_balance + $validated['opening_balance'] - (float) $chartOfAccount->opening_balance, 2);
        }

        $chartOfAccount->update($validated);

        return redirect()->route('finance.chart-of-accounts.index', ['account' => $chartOfAccount->id])
            ->with('success', 'تم تحديث الحساب بنجاح');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ChartOfAccount $chartOfAccount)
    {
        $this->authorize('finance.chart_of_accounts.delete');
        if ($reason = $chartOfAccount->deletionBlocker()) {
            return back()->with('error', $reason);
        }

        $chartOfAccount->delete();

        return redirect()->route('finance.chart-of-accounts.index', array_filter(['account' => $chartOfAccount->parent_account_id]))
            ->with('success', 'تم نقل الحساب إلى سلة المحذوفات، ويمكن استعادته منها');
    }

    /**
     * Get accounts for API (used in dropdowns)
     */
    public function getAccounts(Request $request)
    {
        $query = ChartOfAccount::active()->orderBy('account_code');

        if ($request->has('type')) {
            $query->where('account_type', $request->type);
        }

        $accounts = $query->get(['id', 'account_code', 'account_name', 'account_type']);

        return response()->json($accounts);
    }

    /** تغيير الحساب الرئيسي بالسحب من الشجرة؛ null = حساب رئيسي. */
    public function move(Request $request, ChartOfAccount $chartOfAccount)
    {
        $this->authorize('finance.chart_of_accounts.edit');
        $parentId = $request->validateForm(['parent_account_id' => 'nullable|integer|exists:chart_of_accounts,id,deleted_at,NULL'])['parent_account_id'] ?? null;
        $this->ensureValidParent($chartOfAccount, $parentId, $chartOfAccount->account_type);
        $chartOfAccount->logSource = 'نقل بالسحب في الشجرة';
        $chartOfAccount->update(['parent_account_id' => $parentId]);

        return back()->with('success', "تم نقل حساب {$chartOfAccount->account_name}");
    }

    /** الرئيسي من نفس النوع، وليس الحساب نفسه ولا حساباً تحته. */
    private function ensureValidParent(ChartOfAccount $account, ?int $parentId, string $type): void
    {
        if ($message = $account->parentError($parentId, $type)) {
            throw ValidationException::withMessages(['parent_account_id' => $message]);
        }
    }

    /** الفرعي يأخذ نوع حسابه العام، فلا يُطلب من المستخدم. */
    private function inheritType(Request $request): void
    {
        if ($type = ChartOfAccount::find($request->integer('parent_account_id'))?->account_type) {
            $request->merge(['account_type' => $request->input('account_type') ?: $type]);
        }
    }

    /** بلا confirm: معاينة بما سيتغير ولا يُحفظ شيء. */
    public function import(Request $request): RedirectResponse
    {
        $this->authorize('finance.chart_of_accounts.create');
        $request->validateForm(['file' => 'required|file|mimes:xlsx,xls,csv|max:10240', 'confirm' => 'boolean']);
        $confirm = $request->boolean('confirm');
        $import = new ChartOfAccountsImport(FinanceBranch::lockedTo($request->user()), $request->user()->can('finance.chart_of_accounts.edit'));
        $result = $import->run(Excel::toArray(new \stdClass, $request->file('file')), $confirm);

        if ($errors = $result['errors']) {
            $more = count($errors) > 20 ? [(count($errors) - 20).' أخطاء أخرى'] : [];

            return back()->withErrors(['file' => implode("\n", [...array_slice($errors, 0, 20), ...$more])]);
        }
        if (! $confirm) {
            return back()->with('accounts_import', $result);
        }

        return redirect()->route('finance.chart-of-accounts.index')
            ->with('success', "تم الاستيراد: {$result['added']} حساب جديد، {$result['updated']} حساب معدّل، {$result['analyses']} تحليل جديد");
    }

    /** Excel بأعمدة الاستيراد نفسها فيُعدَّل ويُرفع، أو PDF للطباعة. */
    public function export(Request $request, ReportService $reports)
    {
        $this->authorize('finance.chart_of_accounts.view');
        $format = $request->validate(['format' => 'required|in:xlsx,pdf'])['format'];
        $export = new ChartOfAccountsExport($reports->remembering()->forBranch(FinanceBranch::current($request)));
        $name = 'chart_of_accounts_'.now()->toDateString();

        return $format === 'xlsx'
            ? Excel::download($export, "{$name}.xlsx")
            : PdfExportHelper::generatePdf('exports.table-pdf', $export->pdf() + ['title' => 'دليل الحسابات', 'filters' => ['التاريخ' => now()->toDateString()]])->download("{$name}.pdf");
    }

    /** سجل كل ما تغير في الدليل، بنفس الفلاتر على الشاشة وفي Excel. */
    public function log(Request $request)
    {
        $this->authorize('finance.chart_of_accounts.view');
        $filters = $request->validate([
            'account' => 'nullable|integer', 'action' => 'nullable|in:'.implode(',', array_keys(AccountLog::ACTIONS)),
            'start_date' => 'nullable|date', 'end_date' => 'nullable|date', 'format' => 'nullable|in:xlsx',
        ]);
        $query = AccountLog::query()
            ->when($filters['account'] ?? null, fn ($q, $id) => $q->where('model_id', $id))
            ->when($filters['action'] ?? null, fn ($q, $action) => $q->where('action', $action))
            ->when($filters['start_date'] ?? null, fn ($q, $date) => $q->whereDate('created_at', '>=', $date))
            ->when($filters['end_date'] ?? null, fn ($q, $date) => $q->whereDate('created_at', '<=', $date));

        if (isset($filters['format'])) {
            if ($query->count() > AccountLog::MAX_EXPORT) {
                return back()->with('error', 'السجل أكبر من '.AccountLog::MAX_EXPORT.' عملية، حدد فترة أقصر');
            }

            return Excel::download(new SimpleTableExport(['الوقت', 'المستخدم', 'العملية', 'الحساب', 'البيان', 'الحقل', 'قبل', 'بعد'], AccountLog::table($query->get()), 'سجل دليل الحسابات'), 'chart_of_accounts_log_'.now()->toDateString().'.xlsx');
        }

        $page = $query->paginate(50)->withQueryString();

        return Inertia::render('Finance/ChartOfAccounts/Log', [
            'logs' => $page->setCollection(AccountLog::present($page->getCollection())),
            'filters' => (object) $filters,
            'actions' => AccountLog::ACTIONS,
            'accounts' => ChartOfAccount::withTrashed()->orderBy('account_code')->get(['id', 'account_code', 'account_name']),
        ]);
    }

    public function importTemplate(): \Illuminate\Http\Response
    {
        $this->authorize('finance.chart_of_accounts.create');

        return app(ImportTemplateController::class)->accountsTemplate();
    }

    /**
     * Auto-create accounts from existing finance data
     */
    public function syncFromFinanceModules()
    {
        // Create default accounts if they don't exist
        $defaultAccounts = [
            ['code' => '1100', 'name' => 'النقدية', 'type' => 'assets'],
            ['code' => '1200', 'name' => 'العملاء', 'type' => 'assets'],
            ['code' => '1300', 'name' => 'عهدة موظفين / سلف', 'type' => 'assets'],
            ['code' => '2100', 'name' => 'الموردين', 'type' => 'liabilities'],
            ['code' => '5200', 'name' => 'مصروفات عامة', 'type' => 'expenses'],
            ['code' => '4100', 'name' => 'إيرادات المبيعات', 'type' => 'revenue'],
            ['code' => '5100', 'name' => 'مصروفات عامة', 'type' => 'expenses'],
        ];

        foreach ($defaultAccounts as $accountData) {
            $normalBalance = in_array($accountData['type'], ['assets', 'expenses']) ? 'Debit' : 'Credit';
            ChartOfAccount::firstOrCreate(
                ['account_code' => $accountData['code']],
                [
                    'account_name' => $accountData['name'],
                    'account_type' => $accountData['type'],
                    'normal_balance' => $normalBalance,
                    'is_active' => true,
                    'opening_balance' => 0,
                    'current_balance' => 0,
                ]
            );
        }

        return response()->json(['message' => 'تم مزامنة الحسابات بنجاح']);
    }
}
