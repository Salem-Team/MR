<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Concerns\ImportsFinanceSheet;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreExpenseRequest;
use App\Http\Requests\UpdateExpenseRequest;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Finance\Expense;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ExpenseController extends Controller
{
    use AuthorizesCrud, ImportsFinanceSheet;

    private const SHEET = ['التاريخ', 'البيان', 'الفئة', 'المبلغ', 'طريقة الدفع', 'رقم الحساب', 'المشروع', 'مركز التكلفة', 'المورد', 'رقم الإيصال', 'ملاحظات'];

    private const SHEET_CATEGORIES = ['operating' => 'مصروفات تشغيلية', 'administrative' => 'مصروفات إدارية', 'marketing' => 'مصروفات تسويقية', 'maintenance' => 'مصروفات صيانة', 'travel' => 'مصروفات سفر', 'other' => 'مصروفات أخرى'];

    private const SHEET_METHODS = ['cash' => 'نقدي', 'bank_transfer' => 'تحويل بنكي', 'instapay' => 'إنستاباي', 'credit_card' => 'بطاقة ائتمانية', 'cheque' => 'شيك', 'online' => 'دفع إلكتروني', 'other' => 'أخرى'];

    private function formOptions(?int $costCenterId = null): array
    {
        $projects = \App\Models\Project::with(['boqs', 'client.boq.items'])->orderBy('name')->get();

        return [
            'canApprove' => auth()->user()->can('finance.expenses.approve'),
            'boqCategories' => $projects->mapWithKeys(fn ($p) => [$p->id => $p->boqCategories()])->filter(),
            'bankAccounts' => \App\Models\Finance\BankAccount::where('status', 'active')
                ->select('id', 'account_name', 'bank_name', 'account_number', 'balance', 'currency')
                ->orderBy('account_name')
                ->get(),
            'accounts' => \App\Models\Finance\ChartOfAccount::where(fn ($q) => $q->where('account_type', 'expenses')->orWhere('category', 'Expense'))
                ->active()->postable()
                ->select('id', 'account_code', 'account_name')
                ->orderBy('account_code')
                ->get(),
            'projects' => $projects->map->only(['id', 'name', 'client_id'])->values(),
            'departments' => \App\Models\Department::select('id', 'name')
                ->orderBy('name')
                ->get(),
            'costCenters' => \App\Models\Finance\CostCenter::options([$costCenterId]),
            'analyses' => \App\Models\Finance\AccountAnalysis::options(),
            'suppliers' => \App\Models\Supplier::orderBy('name')->get(['id', 'name']),
        ];
    }

    public function index(Request $request): InertiaResponse
    {
        $this->authorize('finance.expenses.view');
        $query = Expense::query()->with(['creator:id,name', 'approver:id,name', 'payer:id,name', 'bankAccount:id,account_name,bank_name', 'account:id,account_code,account_name', 'project:id,name', 'department:id,name', 'supplier:id,name']);

        if ($request->has('search') && $request->get('search') !== '') {
            $query->search($request->get('search'));
        }

        if ($request->has('status') && $request->get('status') !== '') {
            $query->ofStatus($request->get('status'));
        }

        if ($request->has('category') && $request->get('category') !== '') {
            $query->ofCategory($request->get('category'));
        }

        $sortField = $request->get('sort', 'created_at');
        $sortDirection = $request->get('direction', 'desc');
        $query->orderBy($sortField, $sortDirection);

        $expenses = $query->paginate($this->perPage($request, 15))->withQueryString();

        $expenses->getCollection()->transform(function ($expense) {
            return [
                'id' => $expense->id,
                'expense_number' => $expense->expense_number,
                'category' => $expense->category,
                'description' => $expense->description,
                'amount' => (float) $expense->amount,
                'currency' => $expense->currency,
                'status' => $expense->status,
                'status_label' => $expense->status_label,
                'payment_method' => $expense->payment_method,
                'payment_method_label' => $expense->payment_method ? $expense->payment_method_label : null,
                'supplier_name' => $expense->supplier?->name,
                'bank_account_id' => $expense->bank_account_id,
                'bank_account_name' => $expense->bankAccount?->account_name,
                'account_id' => $expense->account_id,
                'account_name' => $expense->account?->account_name,
                'project_id' => $expense->project_id,
                'project_name' => $expense->project?->name,
                'department_id' => $expense->department_id,
                'department_name' => $expense->department?->name,
                'expense_date' => $expense->expense_date?->format('Y-m-d'),
                'receipt_number' => $expense->receipt_number,
                'created_at' => $expense->created_at?->format('Y-m-d') ?? null,
                'created_at_formatted' => $expense->created_at?->format('d/m/Y') ?? null,
            ];
        });

        $stats = [
            'total' => Expense::count(),
            'draft' => Expense::draft()->count(),
            'pending' => Expense::pending()->count(),
            'approved' => Expense::approved()->count(),
            'paid' => Expense::paid()->count(),
            'rejected' => Expense::ofStatus('rejected')->count(),
        ];

        $categories = Expense::distinct()->pluck('category')->filter()->sort()->values();

        $can = $this->crudCan($request, [
            'create' => 'finance.expenses.create',
            'edit' => 'finance.expenses.edit',
            'delete' => 'finance.expenses.delete',
        ]);

        return Inertia::render('Finance/Expenses/Index', [
            'expenses' => $expenses,
            'stats' => $stats,
            'categories' => $categories,
            'filters' => $request->only(['search', 'status', 'category']),
            'can' => $can,
        ]);
    }

    public function create(): InertiaResponse
    {
        $this->authorize('finance.expenses.create');
        return Inertia::render('Finance/Expenses/Create', $this->formOptions());
    }

    public function store(StoreExpenseRequest $request): RedirectResponse
    {
        $this->authorize('finance.expenses.create');
        $validated = $request->validated();
        $validated['created_by'] = auth()->id();
        if ($request->hasFile('receipt_file')) {
            $validated['receipt_file'] = $request->file('receipt_file')->store('expense-receipts', 'public');
        }

        // Get current fiscal period
        $fiscalPeriod = \App\Models\Finance\FiscalPeriod::getPeriodForDate($validated['expense_date'] ?? now());
        if ($fiscalPeriod) {
            $validated['fiscal_period_id'] = $fiscalPeriod->id;
        }

        $expense = DB::transaction(fn () => Expense::create($validated));

        // stay: نافذة الإضافة داخل صفحة أخرى تبقى في مكانها
        if ($request->boolean('stay')) {
            return back()->with('success', 'تم إنشاء المصروف بنجاح');
        }

        return redirect()
            ->route('finance.expenses.show', $expense)
            ->with('success', 'تم إنشاء المصروف بنجاح');
    }

    public function importTemplate()
    {
        return $this->sheetTemplate(self::SHEET, [[now()->toDateString(), 'فاتورة كهرباء', 'مصروفات إدارية', 1500, 'نقدي', '', '', '', '', '', '']], 'المصروفات', 'expenses-template');
    }

    /** المستورد يدخل «قيد الاعتماد»: لا يمس الدفاتر حتى يعتمده صاحب الصلاحية. */
    public function import(Request $request)
    {
        $this->authorize('finance.expenses.create');

        return $this->importSheet($request, count(self::SHEET), fn (array $lines, array &$errors) => $this->eachRow($lines, $errors, function (array $r) use ($request) {
            [$date, $description, $category, $amount, $method, $account, $project, $center, $supplier, $receipt, $notes] = $r;
            $data = [
                'expense_date' => $this->sheetDate($date),
                'description' => $description === null ? null : (string) $description,
                'category' => $this->sheetKey(self::SHEET_CATEGORIES, $category) ?? 'other',
                'amount' => $this->sheetNumber($amount),
                'payment_method' => $this->sheetKey(self::SHEET_METHODS, $method),
                'account_id' => $this->sheetAccountId($account),
                'project_id' => $this->sheetId(\App\Models\Project::query(), ['code', 'name'], $project, 'المشروع'),
                'cost_center_id' => $this->sheetId(\App\Models\Finance\CostCenter::query()->where('is_active', true), ['code', 'name'], $center, 'مركز التكلفة'),
                'supplier_id' => $this->sheetId(\App\Models\Supplier::query(), ['name'], $supplier, 'المورد'),
                'receipt_number' => $receipt === null ? null : (string) $receipt,
                'notes' => $notes === null ? null : (string) $notes,
                'currency' => 'EGP',
                'status' => 'pending',
            ];
            $this->sheetRowRequest($request, $data);
            $form = StoreExpenseRequest::create($request->url(), 'POST', $data);
            $valid = Validator::make($data, $form->rules(), $form->messages() + validation_short_messages(), validation_attribute_labels())->validate();
            Expense::create($valid + [
                'created_by' => auth()->id(),
                'fiscal_period_id' => \App\Models\Finance\FiscalPeriod::getPeriodForDate($valid['expense_date'])?->id,
            ]);
        }), self::SHEET);
    }

    public function show(Expense $expense): InertiaResponse
    {
        $this->authorize('finance.expenses.view');
        $expense->load(['creator:id,name', 'approver:id,name', 'payer:id,name', 'account', 'analysis.parent', 'project', 'costCenter', 'bankAccount', 'supplier:id,name']);

        return Inertia::render('Finance/Expenses/Show', [
            'expense' => [
                'id' => $expense->id,
                'expense_number' => $expense->expense_number,
                'category' => $expense->category,
                'description' => $expense->description,
                'amount' => (float) $expense->amount,
                'currency' => $expense->currency,
                'status' => $expense->status,
                'status_label' => $expense->status_label,
                'expense_date' => $expense->expense_date?->format('Y-m-d'),
                'receipt_number' => $expense->receipt_number,
                'receipt_file' => $expense->receipt_file,
                'notes' => $expense->notes,
                'approved_at' => $expense->approved_at?->format('Y-m-d H:i'),
                'rejected_at' => $expense->rejected_at?->format('Y-m-d H:i'),
                'rejection_reason' => $expense->rejection_reason,
                'paid_at' => $expense->paid_at?->format('Y-m-d H:i'),
                'account_name' => $expense->account ? $expense->account->account_code.' — '.$expense->account->account_name : null,
                'analysis_label' => $expense->analysis?->label,
                'project_name' => $expense->project?->name,
                'cost_center_name' => $expense->costCenter?->name,
                // المحفوظ فقط: الفارغ لا يظهر «نقد»
                'payment_method_label' => $expense->payment_method ? $expense->payment_method_label : null,
                'supplier_name' => $expense->supplier?->name,
                'bank_account_name' => $expense->bankAccount ? $expense->bankAccount->bank_name.' — '.$expense->bankAccount->account_name : null,
                'created_at' => $expense->created_at?->format('Y-m-d') ?? null,
                'created_at_formatted' => $expense->created_at?->format('d/m/Y') ?? null,
            ],
        ]);
    }

    public function edit(Expense $expense): InertiaResponse
    {
        $this->authorize('finance.expenses.edit');

        return Inertia::render('Finance/Expenses/Edit', [
            'expense' => [
                'id' => $expense->id,
                'expense_number' => $expense->expense_number,
                'category' => $expense->category,
                'description' => $expense->description,
                'amount' => (float) $expense->amount,
                'currency' => $expense->currency,
                'status' => $expense->status,
                'expense_date' => $expense->expense_date?->format('Y-m-d'),
                'receipt_number' => $expense->receipt_number,
                'receipt_file' => $expense->receipt_file,
                'notes' => $expense->notes,
                'account_id' => $expense->account_id,
                'analysis_id' => $expense->analysis_id,
                'bank_account_id' => $expense->bank_account_id,
                'payment_method' => $expense->payment_method,
                'project_id' => $expense->project_id,
                'department_id' => $expense->department_id,
                'cost_center_id' => $expense->cost_center_id,
                'supplier_id' => $expense->supplier_id,
            ],
        ] + $this->formOptions($expense->cost_center_id));
    }

    public function update(UpdateExpenseRequest $request, Expense $expense): RedirectResponse
    {
        $this->authorize('finance.expenses.edit');
        $validated = $request->validated();
        // صفحة التعديل ترسل receipt_file فارغاً عند عدم اختيار ملف جديد
        $oldReceipt = null;
        if ($request->hasFile('receipt_file')) {
            $oldReceipt = $expense->receipt_file;
            $validated['receipt_file'] = $request->file('receipt_file')->store('expense-receipts', 'public');
        } else {
            unset($validated['receipt_file']);
        }

        // Get current fiscal period
        $fiscalPeriod = \App\Models\Finance\FiscalPeriod::getPeriodForDate($validated['expense_date'] ?? $expense->expense_date ?? now());
        if ($fiscalPeriod) {
            $validated['fiscal_period_id'] = $fiscalPeriod->id;
        }

        // معاملة: رفض ترحيل القيد (فترة مغلقة) لا يترك مصروفاً نصف محفوظ
        DB::transaction(fn () => $expense->update($validated));

        if ($oldReceipt) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($oldReceipt);
        }

        return redirect()
            ->route('finance.expenses.show', $expense)
            ->with('success', 'تم تحديث المصروف بنجاح');
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        $this->authorize('finance.expenses.delete');
        if (app(\App\Services\Finance\JournalEntryService::class)->liveEntries('expense', $expense->id)->isNotEmpty()) {
            return back()->withErrors(['error' => 'لا يمكن حذف المصروف لأنه له قيد مرحّل في الدفاتر. يرجى عكس القيد أولاً إن لزم.']);
        }

        $expense->delete();

        return redirect()
            ->route('finance.expenses.index')
            ->with('success', 'تم حذف المصروف بنجاح');
    }
}
