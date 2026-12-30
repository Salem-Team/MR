<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBankAccountRequest;
use App\Http\Requests\UpdateBankAccountRequest;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Branch;
use App\Models\Finance\BankAccount;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\Expense;
use App\Models\Finance\Payment;
use App\Services\Finance\FinanceDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class BankAccountController extends Controller
{
    use AuthorizesCrud;

    public function index(Request $request): InertiaResponse
    {
        $this->authorize('finance.bank_accounts.view');
        $query = BankAccount::query()->with(['creator:id,name', 'branch:id,name']);

        if ($request->filled('search')) {
            $query->search($request->get('search'));
        }

        if ($request->filled('status')) {
            $query->ofStatus($request->get('status'));
        }

        if ($request->filled('currency')) {
            $query->ofCurrency($request->get('currency'));
        }

        $this->sortByRequest($query, $request, 'created_at');

        $bankAccounts = $query->paginate($this->perPage($request, 15))->withQueryString();

        $bankAccounts->getCollection()->transform(function ($bankAccount) {
            return [
                'id' => $bankAccount->id,
                'kind' => $bankAccount->kind,
                'branch_name' => $bankAccount->branch?->name,
                'account_name' => $bankAccount->account_name,
                'bank_name' => $bankAccount->bank_name,
                'account_number' => $bankAccount->account_number,
                'iban' => $bankAccount->iban,
                'swift_code' => $bankAccount->swift_code,
                'currency' => $bankAccount->currency,
                'balance_currency' => $bankAccount->balanceCurrency(),
                'balance' => $bankAccount->followsLedger() ? $bankAccount->ledgerBalance() : (float) $bankAccount->balance,
                'opening_balance' => (float) $bankAccount->opening_balance,
                'status' => $bankAccount->status,
                'status_label' => $bankAccount->status_label,
                'opening_date' => $bankAccount->opening_date?->format('Y-m-d'),
                'closing_date' => $bankAccount->closing_date?->format('Y-m-d'),
                'created_at' => $bankAccount->created_at?->format('Y-m-d') ?? null,
                'created_at_formatted' => $bankAccount->created_at?->format('d/m/Y') ?? null,
            ];
        });

        $stats = [
            'total' => BankAccount::count(),
            'active' => BankAccount::active()->count(),
            'inactive' => BankAccount::inactive()->count(),
            'closed' => BankAccount::ofStatus('closed')->count(),
            // كل عملة وحدها: جمع عملات مختلفة رقم بلا معنى
            'balances' => BankAccount::active()->get()->groupBy(fn (BankAccount $b) => $b->balanceCurrency())
                ->map(fn ($banks, $currency) => ['currency' => $currency, 'total' => (float) $banks->sum('balance')])->values(),
        ];

        $can = $this->crudCan($request, [
            'create' => 'finance.bank_accounts.create',
            'edit' => 'finance.bank_accounts.edit',
            'delete' => 'finance.bank_accounts.delete',
        ]);

        return Inertia::render('Finance/BankAccounts/Index', [
            'bankAccounts' => $bankAccounts,
            'stats' => $stats,
            'filters' => $request->only(['search', 'status', 'currency']),
            'can' => $can,
        ]);
    }

    /** حسابات الأصول التي يمكن ربط البنك بها: بدون ربط تُرحّل حركاته على النقدية ولا تعمل مطابقة الكشف. */
    private function ledgerAccounts(): \Illuminate\Support\Collection
    {
        return ChartOfAccount::active()->where('account_type', 'assets')->orderBy('account_code')
            ->get(['id', 'account_code', 'account_name']);
    }

    public function create(): InertiaResponse
    {
        $this->authorize('finance.bank_accounts.create');

        return Inertia::render('Finance/BankAccounts/Create', ['accounts' => $this->ledgerAccounts(), 'branches' => Branch::orderBy('name')->get(['id', 'name'])]);
    }

    public function store(StoreBankAccountRequest $request): RedirectResponse
    {
        $this->authorize('finance.bank_accounts.create');
        $validated = $request->validated();
        $validated['created_by'] = auth()->id();

        if (empty($validated['balance']) && ! empty($validated['opening_balance'])) {
            $validated['balance'] = $validated['opening_balance'];
        }

        $bankAccount = DB::transaction(function () use ($validated) {
            $cash = ($validated['kind'] ?? 'bank') === 'cash';
            // بلا حساب في الدليل لا يُختار في أي دفعة أو تحويل: يُفتح له حساب
            $validated['account_id'] ??= app(FinanceDocumentService::class)
                ->openAccount(ChartOfAccount::financeTenantId(), $cash ? '1101' : '1151', 'assets', $validated['account_name'])->id;
            if ($cash) {
                $validated += ['bank_name' => 'خزينة', 'account_number' => '-'];
            }

            return tap(BankAccount::create($validated))->pushOpeningToLedger();
        });

        return redirect()
            ->route('finance.bank-accounts.show', $bankAccount)
            ->with('success', 'تم إنشاء الحساب البنكي بنجاح');
    }

    public function show(BankAccount $bankAccount): InertiaResponse
    {
        $bankAccount->load(['creator:id,name']);

        return Inertia::render('Finance/BankAccounts/Show', [
            'bankAccount' => [
                'id' => $bankAccount->id,
                'account_name' => $bankAccount->account_name,
                'bank_name' => $bankAccount->bank_name,
                'account_number' => $bankAccount->account_number,
                'iban' => $bankAccount->iban,
                'swift_code' => $bankAccount->swift_code,
                'currency' => $bankAccount->currency,
                'balance_currency' => $bankAccount->balanceCurrency(),
                'balance' => $bankAccount->followsLedger() ? $bankAccount->ledgerBalance() : (float) $bankAccount->balance,
                'opening_balance' => (float) $bankAccount->opening_balance,
                'status' => $bankAccount->status,
                'status_label' => $bankAccount->status_label,
                'opening_date' => $bankAccount->opening_date?->format('Y-m-d'),
                'closing_date' => $bankAccount->closing_date?->format('Y-m-d'),
                'notes' => $bankAccount->notes,
                'created_at' => $bankAccount->created_at?->format('Y-m-d') ?? null,
                'created_at_formatted' => $bankAccount->created_at?->format('d/m/Y') ?? null,
            ],
        ]);
    }

    public function edit(BankAccount $bankAccount): InertiaResponse
    {
        $this->authorize('finance.bank_accounts.edit');

        return Inertia::render('Finance/BankAccounts/Edit', [
            'accounts' => $this->ledgerAccounts(),
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'bankAccount' => [
                'kind' => $bankAccount->kind,
                'branch_id' => $bankAccount->branch_id,
                'id' => $bankAccount->id,
                'account_name' => $bankAccount->account_name,
                'bank_name' => $bankAccount->bank_name,
                'account_number' => $bankAccount->account_number,
                'iban' => $bankAccount->iban,
                'swift_code' => $bankAccount->swift_code,
                'currency' => $bankAccount->currency,
                'balance_currency' => $bankAccount->balanceCurrency(),
                'balance' => $bankAccount->followsLedger() ? $bankAccount->ledgerBalance() : (float) $bankAccount->balance,
                'opening_balance' => (float) $bankAccount->opening_balance,
                'status' => $bankAccount->status,
                'opening_date' => $bankAccount->opening_date?->format('Y-m-d'),
                'closing_date' => $bankAccount->closing_date?->format('Y-m-d'),
                'notes' => $bankAccount->notes,
                'account_id' => $bankAccount->account_id,
            ],
        ]);
    }

    public function update(UpdateBankAccountRequest $request, BankAccount $bankAccount): RedirectResponse
    {
        $this->authorize('finance.bank_accounts.edit');
        DB::transaction(function () use ($request, $bankAccount) {
            $bankAccount->update($request->validated());
            if ($bankAccount->wasChanged(['opening_balance', 'account_id'])) {
                $bankAccount->pushOpeningToLedger();
            }
        });

        return redirect()
            ->route('finance.bank-accounts.show', $bankAccount)
            ->with('success', 'تم تحديث الحساب البنكي بنجاح');
    }

    public function destroy(BankAccount $bankAccount): RedirectResponse
    {
        $this->authorize('finance.bank_accounts.delete');
        if (Payment::where('bank_account_id', $bankAccount->id)->exists()) {
            return redirect()
                ->route('finance.bank-accounts.index')
                ->with('error', 'لا يمكن حذف الحساب البنكي لوجود دفعات مرتبطة به. يرجى إلغاء الربط أو اختيار حساب بنكي آخر للدفعات أولاً.');
        }
        if (Expense::where('bank_account_id', $bankAccount->id)->exists()) {
            return redirect()
                ->route('finance.bank-accounts.index')
                ->with('error', 'لا يمكن حذف الحساب البنكي لوجود مصروفات مرتبطة به. حفاظاً على سلامة البيانات يرجى عدم الحذف.');
        }

        foreach (['supplier_payments' => 'bank_account_id', 'liability_payments' => 'bank_account_id', 'cheques' => 'bank_account_id', 'bank_instruments' => 'bank_account_id',
            'bank_instrument_movements' => 'bank_account_id', 'cash_transfers' => ['from_bank_account_id', 'to_bank_account_id']] as $table => $columns) {
            if (DB::table($table)->where(fn ($q) => collect((array) $columns)->each(fn ($c) => $q->orWhere($c, $bankAccount->id)))->exists()) {
                return redirect()->route('finance.bank-accounts.index')->with('error', 'لا يمكن حذف حساب أو خزينة عليها حركات. اجعل حالتها «مغلق» بدلاً من الحذف.');
            }
        }

        $bankAccount->delete();

        return redirect()
            ->route('finance.bank-accounts.index')
            ->with('success', 'تم حذف الحساب البنكي بنجاح');
    }
}
