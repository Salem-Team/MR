<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Finance\ChartOfAccount;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ChartOfAccountController extends Controller
{
    use AuthorizesCrud;

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('finance.chart_of_accounts.view');
        $query = ChartOfAccount::with(['parent', 'children'])
            ->when(in_array($request->get('sort'), ['account_code', 'account_name', 'account_type', 'is_active', 'opening_balance', 'current_balance'], true),
                fn ($q) => $q->orderBy($request->get('sort'), $request->get('direction') === 'asc' ? 'asc' : 'desc'))
            ->orderBy('account_code');

        // Search functionality
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('account_name', 'like', "%{$search}%")
                    ->orWhere('account_code', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Filter by account type
        if ($request->filled('account_type')) {
            $query->where('account_type', $request->account_type);
        }

        // Filter by status
        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        if (in_array($request->sort, ['account_name', 'account_type', 'is_active', 'opening_balance', 'current_balance'], true) || ($request->sort === 'account_code' && $request->direction === 'desc')) {
            $query->reorder($request->sort, $request->direction === 'desc' ? 'desc' : 'asc')->orderBy('account_code');
        }

        $accounts = $query->paginate($this->perPage($request, 15))->withQueryString();

        // Get account tree for sidebar
        $accountTree = $request->get('view') === 'tree'
            ? ChartOfAccount::orderBy('account_code')->get(['id', 'account_code', 'account_name', 'account_type', 'parent_account_id', 'current_balance', 'is_active'])
            : null;

        // Get statistics including data from existing finance modules
        $stats = [
            'total_accounts' => ChartOfAccount::count(),
            'active_accounts' => ChartOfAccount::where('is_active', true)->count(),
            'assets' => ChartOfAccount::where('account_type', 'assets')->count(),
            'liabilities' => ChartOfAccount::where('account_type', 'liabilities')->count(),
            'equity' => ChartOfAccount::where('account_type', 'equity')->count(),
            'revenue' => ChartOfAccount::where('account_type', 'revenue')->count(),
            'expenses' => ChartOfAccount::where('account_type', 'expenses')->count(),
            // Integration with existing finance modules
            'total_invoices' => \App\Models\Finance\Invoice::count(),
            'total_payments' => \App\Models\Finance\Payment::count(),
            'total_expenses' => \App\Models\Finance\Expense::count(),
            'pending_invoices' => \App\Models\Finance\Invoice::where(function ($q) {
                $q->where('status', 'sent')->orWhere('status', 'draft');
            })->count(),
            // من أرصدة الدليل نفسها حتى يطابق الكارت الجدول والشجرة
            'total_revenue' => (float) ChartOfAccount::where('account_type', 'revenue')->sum('current_balance'),
            'total_expense_amount' => (float) ChartOfAccount::where('account_type', 'expenses')->sum('current_balance'),
        ];

        // Get recent finance activities from existing modules
        $recentActivities = $this->getRecentFinanceActivities();

        $can = $this->crudCan($request, [
            'create' => 'finance.chart_of_accounts.create',
            'edit' => 'finance.chart_of_accounts.edit',
            'delete' => 'finance.chart_of_accounts.delete',
        ]);

        return Inertia::render('Finance/ChartOfAccounts/Index', [
            'boqTradesCount' => count(AccountAnalysisController::boqTrades()),
            'accounts' => $accounts,
            'accountTree' => $accountTree,
            'stats' => $stats,
            'recentActivities' => $recentActivities,
            'filters' => $request->only(['search', 'account_type', 'status']),
            'can' => $can,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): InertiaResponse
    {
        $this->authorize('finance.chart_of_accounts.create');
        $parentAccounts = ChartOfAccount::active()
            ->orderBy('account_code')
            ->get(['id', 'account_code', 'account_name', 'account_type', 'level']);

        return Inertia::render('Finance/ChartOfAccounts/Create', [
            'parentAccounts' => $parentAccounts,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $this->authorize('finance.chart_of_accounts.create');
        $validated = $request->validateForm([
            'account_code' => 'nullable|string|max:20|unique:chart_of_accounts',
            'account_name' => 'required|string|max:255',
            'account_type' => 'required|in:assets,liabilities,equity,revenue,expenses',
            'parent_account_id' => 'nullable|exists:chart_of_accounts,id',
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

        $account = ChartOfAccount::create($validated);

        // القائمة مرتبة بالرمز ومقسمة صفحات: نفتح الصفحة التي فيها الحساب الجديد
        $before = ChartOfAccount::where('account_code', '<', $account->account_code)->count();

        return redirect()->route('finance.chart-of-accounts.index', ['page' => intdiv($before, 15) + 1])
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

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(ChartOfAccount $chartOfAccount): InertiaResponse
    {
        $this->authorize('finance.chart_of_accounts.edit');
        $parentAccounts = ChartOfAccount::active()
            ->where('id', '!=', $chartOfAccount->id)
            ->orderBy('account_code')
            ->get(['id', 'account_code', 'account_name', 'account_type', 'level']);

        return Inertia::render('Finance/ChartOfAccounts/Edit', [
            'account' => [
                'id' => $chartOfAccount->id,
                'account_code' => $chartOfAccount->account_code,
                'account_name' => $chartOfAccount->account_name,
                'account_type' => $chartOfAccount->account_type,
                'parent_account_id' => $chartOfAccount->parent_account_id,
                'description' => $chartOfAccount->description,
                'opening_balance' => (float) $chartOfAccount->opening_balance,
                'is_active' => $chartOfAccount->is_active,
                'normal_balance' => $chartOfAccount->normal_balance,
                ...$chartOfAccount->only(array_keys(ChartOfAccount::ATTRIBUTE_RULES)),
            ],
            'parentAccounts' => $parentAccounts,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, ChartOfAccount $chartOfAccount)
    {
        $this->authorize('finance.chart_of_accounts.edit');
        $validated = $request->validateForm([
            'account_code' => 'required|string|max:20|unique:chart_of_accounts,account_code,'.$chartOfAccount->id,
            'account_name' => 'required|string|max:255',
            'account_type' => 'required|in:assets,liabilities,equity,revenue,expenses',
            'parent_account_id' => 'nullable|exists:chart_of_accounts,id',
            'description' => 'nullable|string',
            'opening_balance' => 'sometimes|required|numeric|min:0',
            'is_active' => 'boolean',
            ...ChartOfAccount::ATTRIBUTE_RULES,
            'statement_impact' => ChartOfAccount::statementImpactRule($request->string('account_type')->value()),
        ]);

        if ((int) ($validated['parent_account_id'] ?? 0) !== (int) $chartOfAccount->parent_account_id) {
            $this->ensureValidParent($chartOfAccount, $validated['parent_account_id'] ?? null, $validated['account_type']);
        }

        // Prevent deactivating account that has lines in posted journal entries
        if (isset($validated['is_active']) && $validated['is_active'] === false && $chartOfAccount->is_active) {
            $hasPostedLines = $chartOfAccount->journalEntryLines()
                ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))
                ->exists();
            if ($hasPostedLines) {
                return back()->withErrors(['is_active' => 'لا يمكن تعطيل حساب له حركات في قيود مرحّلة. حفاظاً على الدفاتر يرجى إبقاء الحساب نشطاً أو عدم استخدامه في قيود جديدة فقط.']);
            }
        }

        // الرصيد الحالي = الافتتاحي + الحركات
        if (isset($validated['opening_balance'])) {
            $validated['current_balance'] = round((float) $chartOfAccount->current_balance + $validated['opening_balance'] - (float) $chartOfAccount->opening_balance, 2);
        }

        $old = $chartOfAccount->only(array_keys($validated));
        $chartOfAccount->update($validated);
        \App\Models\AuditLog::log(
            ChartOfAccount::class,
            $chartOfAccount->id,
            'updated',
            auth()->id(),
            $old,
            $validated,
            "تعديل حساب: {$chartOfAccount->account_code} - {$chartOfAccount->account_name}"
        );

        return redirect()->route('finance.chart-of-accounts.index')
            ->with('success', 'تم تحديث الحساب بنجاح');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ChartOfAccount $chartOfAccount)
    {
        $this->authorize('finance.chart_of_accounts.delete');
        // Check if account has transactions
        if ($chartOfAccount->journalEntryLines()->exists()) {
            return back()->with('error', 'لا يمكن حذف حساب يحتوي على معاملات');
        }

        // Check if account has children
        if ($chartOfAccount->children()->exists()) {
            return back()->with('error', 'لا يمكن حذف حساب يحتوي على حسابات فرعية');
        }

        $accountCode = $chartOfAccount->account_code;
        $accountName = $chartOfAccount->account_name;
        $chartOfAccount->delete();
        \App\Models\AuditLog::log(
            ChartOfAccount::class,
            $chartOfAccount->id,
            'deleted',
            auth()->id(),
            ['account_code' => $accountCode, 'account_name' => $accountName],
            null,
            "حذف حساب: {$accountCode} - {$accountName}"
        );

        return redirect()->route('finance.chart-of-accounts.index')
            ->with('success', 'تم حذف الحساب بنجاح');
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
        $parentId = $request->validateForm(['parent_account_id' => 'nullable|integer|exists:chart_of_accounts,id'])['parent_account_id'] ?? null;
        $this->ensureValidParent($chartOfAccount, $parentId, $chartOfAccount->account_type);
        $old = $chartOfAccount->only('parent_account_id');
        $chartOfAccount->update(['parent_account_id' => $parentId]);
        \App\Models\AuditLog::log(ChartOfAccount::class, $chartOfAccount->id, 'updated', auth()->id(), $old, ['parent_account_id' => $parentId], "نقل حساب في الشجرة: {$chartOfAccount->account_code} - {$chartOfAccount->account_name}");

        return back()->with('success', "تم نقل حساب {$chartOfAccount->account_name}");
    }

    /** الرئيسي من نفس النوع، وليس الحساب نفسه ولا حساباً تحته. */
    private function ensureValidParent(ChartOfAccount $account, ?int $parentId, string $type): void
    {
        if (! $parentId) {
            return;
        }
        $parent = ChartOfAccount::find($parentId);
        $message = match (true) {
            ! $parent => 'الحساب الرئيسي غير موجود',
            $parent->account_type !== $type => 'الحساب الرئيسي لازم يكون من نفس نوع الحساب',
            default => null,
        };
        $seen = [];
        for ($up = $parent; ! $message && $up && ! isset($seen[$up->id]); $up = $up->parent) {
            $seen[$up->id] = true;
            if ($up->id === $account->id) {
                $message = 'لا يمكن وضع الحساب تحت نفسه أو تحت حساب متفرع منه';
            }
        }
        if ($message) {
            throw \Illuminate\Validation\ValidationException::withMessages(['parent_account_id' => $message]);
        }
    }

    /**
     * Get recent finance activities from existing modules
     */
    private function getRecentFinanceActivities()
    {
        $activities = collect();

        // Recent invoices
        $recentInvoices = \App\Models\Finance\Invoice::with('client')
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get()
            ->map(function ($invoice) {
                return [
                    'type' => 'invoice',
                    'title' => "فاتورة #{$invoice->invoice_number}",
                    'description' => $invoice->client_name ?? 'عميل غير محدد',
                    'amount' => $invoice->total,
                    'date' => $invoice->created_at,
                    'status' => $invoice->status,
                    'url' => "/finance/invoices/{$invoice->id}",
                ];
            });

        // Recent payments
        $recentPayments = \App\Models\Finance\Payment::orderBy('created_at', 'desc')
            ->limit(5)
            ->get()
            ->map(function ($payment) {
                return [
                    'type' => 'payment',
                    'title' => 'دفعة #'.($payment->reference_number ?? $payment->id),
                    'description' => $payment->client_name ?? 'عميل غير محدد',
                    'amount' => $payment->amount,
                    'date' => $payment->created_at,
                    'status' => $payment->status,
                    'url' => "/finance/payments/{$payment->id}",
                ];
            });

        // Recent expenses
        $recentExpenses = \App\Models\Finance\Expense::orderBy('created_at', 'desc')
            ->limit(5)
            ->get()
            ->map(function ($expense) {
                return [
                    'type' => 'expense',
                    'title' => 'مصروف #'.($expense->receipt_number ?? $expense->id),
                    'description' => $expense->description,
                    'amount' => $expense->amount,
                    'date' => $expense->created_at,
                    'status' => $expense->status,
                    'url' => "/finance/expenses/{$expense->id}",
                ];
            });

        // Merge and sort by date
        $activities = $activities
            ->merge($recentInvoices)
            ->merge($recentPayments)
            ->merge($recentExpenses)
            ->sortByDesc('date')
            ->take(10)
            ->values();

        return $activities;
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
