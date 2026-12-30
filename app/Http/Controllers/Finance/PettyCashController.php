<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\PettyCash;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class PettyCashController extends Controller
{
    use AuthorizesCrud;

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('finance.petty_cash.view');
        $query = PettyCash::query()->with(['creator:id,name', 'approver:id,name', 'reimbursedBy:id,name']);

        // Search
        if ($request->filled('search')) {
            $query->search($request->get('search'));
        }

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->get('status'));
        }

        // Filter by category
        if ($request->filled('category')) {
            $query->ofCategory($request->get('category'));
        }

        // Filter by employee
        if ($request->filled('employee')) {
            $query->ofEmployee($request->get('employee'));
        }

        // Filter by date range
        if ($request->filled('date_from')) {
            $query->whereDate('expense_date', '>=', $request->get('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('expense_date', '<=', $request->get('date_to'));
        }

        // Sorting
        $this->sortByRequest($query, $request, 'expense_date');

        $expenses = $query->paginate($this->perPage($request, 15))->withQueryString();

        // Transform data for frontend
        $expenses->getCollection()->transform(function ($expense) {
            return [
                'id' => $expense->id,
                'expense_number' => $expense->expense_number,
                'expense_date' => $expense->expense_date->format('Y-m-d'),
                'description' => $expense->description,
                'amount' => (float) $expense->amount,
                'currency' => $expense->currency,
                'exchange_rate' => $expense->rate(),
                'employee_name' => $expense->employee_name,
                'category' => $expense->category,
                'category_label' => $expense->category_label,
                'payment_method' => $expense->payment_method,
                'status' => $expense->status,
                'status_label' => $expense->status_label,
                'status_color' => $expense->status_color,
                'creator' => $expense->creator?->name,
                'approver' => $expense->approver?->name,
                'approved_at' => $expense->approved_at?->format('Y-m-d'),
                'reimbursed_by' => $expense->reimbursedBy?->name,
                'reimbursed_at' => $expense->reimbursed_at?->format('Y-m-d'),
                'created_at' => $expense->created_at?->format('Y-m-d') ?? null,
                'created_at_formatted' => $expense->created_at?->format('d/m/Y') ?? null,
            ];
        });

        // Statistics
        $stats = [
            'total' => PettyCash::count(),
            'pending' => PettyCash::pending()->count(),
            'approved' => PettyCash::approved()->count(),
            'rejected' => PettyCash::rejected()->count(),
            'reimbursed' => PettyCash::reimbursed()->count(),
            'total_amount' => PettyCash::sum(DB::raw('amount * exchange_rate')),
            'pending_amount' => PettyCash::pending()->sum(DB::raw('amount * exchange_rate')),
            'approved_amount' => PettyCash::approved()->sum(DB::raw('amount * exchange_rate')),
            'reimbursed_amount' => PettyCash::reimbursed()->sum(DB::raw('amount * exchange_rate')),
        ];

        // Get unique categories and employees for filters
        $categories = PettyCash::distinct()->pluck('category')->filter()->sort()->values();
        $employees = PettyCash::distinct()->pluck('employee_name')->filter()->sort()->values();

        $can = $this->crudCan($request, [
            'create' => 'finance.petty_cash.create',
            'edit' => 'finance.petty_cash.edit',
            'delete' => 'finance.petty_cash.delete',
        ]);

        return Inertia::render('Finance/PettyCash/Index', [
            'expenses' => $expenses,
            'stats' => $stats,
            'categories' => $categories,
            'employees' => $employees,
            'filters' => $request->only(['search', 'status', 'category', 'employee', 'date_from', 'date_to']),
            'can' => $can,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): InertiaResponse
    {
        $this->authorize('finance.petty_cash.create');
        // Get employees for dropdown
        $employees = User::where('role', '!=', 'client')
            ->select('id', 'name')
            ->orderBy('name')
            ->get()
            ->pluck('name')
            ->unique()
            ->sort()
            ->values();

        return Inertia::render('Finance/PettyCash/Create', [
            'employees' => $employees,
            'projects' => \App\Models\Project::query()->costPickable(auth()->user())->orderBy('name')->get(['id', 'name']),
            'costCenters' => \App\Models\Finance\CostCenter::options(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('finance.petty_cash.create');
        $validated = $request->validateForm([
            'expense_date' => 'required|date',
            'description' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01',
            'currency' => 'required|string|max:3',
            'exchange_rate' => PettyCash::exchangeRateRules(),
            'employee_name' => 'required|string|max:255',
            'category' => 'nullable|string|max:100',
            'project_id' => ['nullable', 'integer', \App\Models\Project::costPickableRule($request->user())],
            'cost_center_id' => ['nullable', \App\Models\Finance\CostCenter::existsRule()],
            'payment_method' => 'nullable|in:cash,bank_transfer,instapay,credit_card,cheque,online,other',
            'bank_account_id' => \App\Services\Finance\BankAccountChoice::rules($request->input('payment_method')),
            'receipt_notes' => 'nullable|string',
            'receipt_file' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
        ]);

        // Handle file upload
        if ($request->hasFile('receipt_file')) {
            $validated['receipt_file'] = $request->file('receipt_file')->store('petty-cash-receipts', 'public');
        }

        $validated['created_by'] = auth()->id();

        $expense = PettyCash::create($validated);

        return redirect()
            ->route('finance.petty-cash.show', $expense)
            ->with('success', 'تم إنشاء مصروف النثريات بنجاح');
    }

    /**
     * Display the specified resource.
     */
    public function show(PettyCash $pettyCash): InertiaResponse
    {
        $this->authorize('finance.petty_cash.view');
        $pettyCash->load(['creator:id,name', 'approver:id,name', 'reimbursedBy:id,name']);

        $user = auth()->user();

        return Inertia::render('Finance/PettyCash/Show', [
            'can' => [
                'approve' => $user->can('finance.petty_cash.approve'),
                'reimburse' => $user->can('finance.petty_cash.edit'),
            ],
            'expense' => [
                'id' => $pettyCash->id,
                'expense_number' => $pettyCash->expense_number,
                'expense_date' => $pettyCash->expense_date->format('Y-m-d'),
                'description' => $pettyCash->description,
                'amount' => (float) $pettyCash->amount,
                'currency' => $pettyCash->currency,
                'exchange_rate' => $pettyCash->rate(),
                'employee_name' => $pettyCash->employee_name,
                'category' => $pettyCash->category,
                'category_label' => $pettyCash->category_label,
                'receipt_notes' => $pettyCash->receipt_notes,
                'payment_method' => $pettyCash->payment_method,
                'bank_account_id' => $pettyCash->bank_account_id,
                'receipt_file' => $pettyCash->receipt_file,
                'receipt_file_url' => $pettyCash->receipt_file ? Storage::disk('public')->url($pettyCash->receipt_file) : null,
                'status' => $pettyCash->status,
                'status_label' => $pettyCash->status_label,
                'status_color' => $pettyCash->status_color,
                'creator' => $pettyCash->creator?->name,
                'approver' => $pettyCash->approver?->name,
                'approved_at' => $pettyCash->approved_at?->format('Y-m-d H:i'),
                'reimbursed_by' => $pettyCash->reimbursedBy?->name,
                'reimbursed_at' => $pettyCash->reimbursed_at?->format('Y-m-d H:i'),
                'rejection_reason' => $pettyCash->rejection_reason,
                'created_at' => $pettyCash->created_at?->format('Y-m-d H:i') ?? null,
                'updated_at' => $pettyCash->updated_at?->format('Y-m-d H:i') ?? null,
            ],
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(PettyCash $pettyCash): InertiaResponse|RedirectResponse
    {
        $this->authorize('finance.petty_cash.edit');
        // Only allow editing pending expenses
        if ($pettyCash->status !== 'pending') {
            return redirect()
                ->route('finance.petty-cash.show', $pettyCash)
                ->withErrors(['edit' => 'لا يمكن تعديل المصروفات المعتمدة أو المرفوضة']);
        }

        // Get employees for dropdown
        $employees = User::where('role', '!=', 'client')
            ->select('id', 'name')
            ->orderBy('name')
            ->get()
            ->pluck('name')
            ->unique()
            ->sort()
            ->values();

        return Inertia::render('Finance/PettyCash/Edit', [
            'expense' => [
                'id' => $pettyCash->id,
                'expense_number' => $pettyCash->expense_number,
                'expense_date' => $pettyCash->expense_date->format('Y-m-d'),
                'description' => $pettyCash->description,
                'amount' => (float) $pettyCash->amount,
                'currency' => $pettyCash->currency,
                'exchange_rate' => $pettyCash->rate(),
                'employee_name' => $pettyCash->employee_name,
                'category' => $pettyCash->category,
                'receipt_notes' => $pettyCash->receipt_notes,
                'payment_method' => $pettyCash->payment_method,
                'bank_account_id' => $pettyCash->bank_account_id,
                'project_id' => $pettyCash->project_id,
                'cost_center_id' => $pettyCash->cost_center_id,
                'receipt_file' => $pettyCash->receipt_file,
                'receipt_file_url' => $pettyCash->receipt_file ? Storage::disk('public')->url($pettyCash->receipt_file) : null,
            ],
            'employees' => $employees,
            'projects' => \App\Models\Project::query()->costPickable(auth()->user(), $pettyCash->project_id)->orderBy('name')->get(['id', 'name']),
            'costCenters' => \App\Models\Finance\CostCenter::options([$pettyCash->cost_center_id]),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, PettyCash $pettyCash): RedirectResponse
    {
        $this->authorize('finance.petty_cash.edit');
        // Only allow updating pending expenses
        if ($pettyCash->status !== 'pending') {
            return redirect()
                ->route('finance.petty-cash.show', $pettyCash)
                ->withErrors(['update' => 'لا يمكن تعديل المصروفات المعتمدة أو المرفوضة']);
        }

        $validated = $request->validateForm([
            'expense_date' => 'required|date',
            'description' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01',
            'currency' => 'required|string|max:3',
            'exchange_rate' => PettyCash::exchangeRateRules(),
            'employee_name' => 'required|string|max:255',
            'category' => 'nullable|string|max:100',
            'project_id' => ['nullable', 'integer', \App\Models\Project::costPickableRule($request->user(), $pettyCash->project_id)],
            'cost_center_id' => ['nullable', \App\Models\Finance\CostCenter::existsRule()],
            'payment_method' => 'nullable|in:cash,bank_transfer,instapay,credit_card,cheque,online,other',
            'bank_account_id' => \App\Services\Finance\BankAccountChoice::rules($request->input('payment_method')),
            'receipt_notes' => 'nullable|string',
            'receipt_file' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
            'remove_receipt' => 'nullable|boolean',
        ]);

        // Handle file upload
        if ($request->hasFile('receipt_file')) {
            // Delete old file if exists
            if ($pettyCash->receipt_file) {
                Storage::disk('public')->delete($pettyCash->receipt_file);
            }
            $validated['receipt_file'] = $request->file('receipt_file')->store('petty-cash-receipts', 'public');
        } elseif ($request->boolean('remove_receipt') && $pettyCash->receipt_file) {
            // Remove existing file
            Storage::disk('public')->delete($pettyCash->receipt_file);
            $validated['receipt_file'] = null;
        } else {
            unset($validated['receipt_file']); // بلا ملف جديد يبقى الإيصال القديم
        }

        $pettyCash->update($validated);

        return redirect()
            ->route('finance.petty-cash.show', $pettyCash)
            ->with('success', 'تم تحديث مصروف النثريات بنجاح');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(PettyCash $pettyCash): RedirectResponse
    {
        $this->authorize('finance.petty_cash.delete');
        // Only allow deleting pending expenses
        if ($pettyCash->status !== 'pending') {
            return redirect()
                ->route('finance.petty-cash.index')
                ->with('error', 'لا يمكن حذف المصروفات المعتمدة أو المرفوضة');
        }

        $hasPostedJe = JournalEntry::where('reference_type', 'petty_cash')
            ->where('reference_id', $pettyCash->id)
            ->where('status', 'posted')
            ->exists();
        if ($hasPostedJe) {
            return redirect()
                ->route('finance.petty-cash.index')
                ->with('error', 'لا يمكن حذف مصروف النثريات لأنه مرتبط بقيد يومية مرحّل. حفاظاً على سلامة الدفاتر يرجى عدم الحذف.');
        }

        // ملف الإيصال يبقى: المصروف يُستعاد من سلة المحذوفات
        $pettyCash->delete();

        return redirect()
            ->route('finance.petty-cash.index')
            ->with('success', 'تم حذف مصروف النثريات بنجاح');
    }

    /**
     * Approve a petty cash expense
     */
    public function approve(Request $request, PettyCash $pettyCash): RedirectResponse
    {
        if ($pettyCash->status !== 'pending') {
            return back()->withErrors(['approve' => 'لا يمكن اعتماد هذا المصروف']);
        }

        $pettyCash->approve(auth()->id());

        return back()->with('success', 'تم اعتماد المصروف بنجاح');
    }

    /**
     * Reject a petty cash expense
     */
    public function reject(Request $request, PettyCash $pettyCash): RedirectResponse
    {
        if ($pettyCash->status !== 'pending') {
            return back()->withErrors(['reject' => 'لا يمكن رفض هذا المصروف']);
        }

        $validated = $request->validateForm([
            'rejection_reason' => 'required|string|max:500',
        ]);

        $pettyCash->reject(auth()->id(), $validated['rejection_reason']);

        return back()->with('success', 'تم رفض المصروف');
    }

    /**
     * Reimburse a petty cash expense
     */
    public function reimburse(Request $request, PettyCash $pettyCash): RedirectResponse
    {
        if ($pettyCash->status !== 'approved') {
            return back()->withErrors(['reimburse' => 'لا يمكن سداد هذا المصروف']);
        }

        $request->validateForm(['bank_account_id' => \App\Services\Finance\BankAccountChoice::payRules()]);
        if ($request->filled('bank_account_id')) {
            $pettyCash->bank_account_id = (int) $request->bank_account_id;
        }

        // Create and post journal entry (DR Expense, CR Cash)
        \Illuminate\Support\Facades\DB::transaction(function () use ($pettyCash) {
            $pettyCash->reimburse(auth()->id());
            app(\App\Services\Finance\AutoEntryService::class)->createEntryFromPettyCash($pettyCash);
        });

        return back()->with('success', 'تم سداد المصروف بنجاح');
    }
}
