<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Finance\BankAccount;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\Reconciliation;
use App\Services\Finance\BankMatchingService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ReconciliationController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('finance.reconciliations.view');

        $query = Reconciliation::with(['reconciledBy', 'account'])
            ->when(in_array($request->get('sort'), ['reconciliation_type', 'reconciliation_date', 'system_balance', 'actual_balance', 'difference', 'status'], true),
                fn ($q) => $q->orderBy($request->get('sort'), $request->get('direction') === 'asc' ? 'asc' : 'desc'))
            ->orderBy('reconciliation_date', 'desc')->orderByDesc('id');

        // Filter by type
        if ($request->has('type') && $request->type) {
            $query->where('reconciliation_type', $request->type);
        }

        // Filter by status
        if ($request->has('status') && $request->status) {
            $query->where('status', $request->status);
        }

        // Filter by date range
        if ($request->has('date_from') && $request->date_from) {
            $query->where('reconciliation_date', '>=', $request->date_from);
        }

        if ($request->has('date_to') && $request->date_to) {
            $query->where('reconciliation_date', '<=', $request->date_to);
        }

        $reconciliations = $query->paginate($this->perPage($request, 15))->withQueryString();

        // Get statistics
        $stats = [
            'total_reconciliations' => Reconciliation::count(),
            'pending' => Reconciliation::where('status', 'Pending')->count(),
            'reconciled' => Reconciliation::where('status', 'Reconciled')->count(),
            'needs_adjustment' => Reconciliation::where('status', 'Adjustments Needed')->count(),
        ];

        return Inertia::render('Finance/Reconciliations/Index', [
            'reconciliations' => $reconciliations,
            'stats' => $stats,
            'filters' => $request->only(['type', 'status', 'date_from', 'date_to']),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): InertiaResponse
    {
        $this->authorize('finance.reconciliations.create');

        $type = $request->get('type', 'Bank');

        // Get entities based on type
        $entities = [];
        switch ($type) {
            case 'Bank':
                $entities = BankAccount::active()->get(['id', 'account_name', 'bank_name', 'balance']);
                break;
            case 'Customer':
                $entities = Client::get(['id', 'name', 'email']);
                break;
            case 'Account':
                $entities = ChartOfAccount::active()->get(['id', 'account_code', 'account_name', 'current_balance']);
                break;
        }

        return Inertia::render('Finance/Reconciliations/Create', [
            'type' => $type,
            'entities' => $entities,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $this->authorize('finance.reconciliations.create');

        $validated = $request->validateForm([
            'reconciliation_type' => 'required|in:Bank,Customer,Vendor,Account',
            'reconciliation_date' => 'required|date',
            'entity_type' => 'nullable|string',
            'entity_id' => 'nullable|integer',
            'account_id' => 'nullable|integer|exists:chart_of_accounts,id,deleted_at,NULL',
            'system_balance' => 'nullable|numeric',
            'actual_balance' => 'required|numeric',
            'notes' => 'nullable|string',
        ]);

        // الرصيد الدفتري للبنك المربوط من القيود لا مما يُكتب
        $validated['system_balance'] = $this->bookBalance($validated['reconciliation_type'], $validated['entity_id'] ?? null, $validated['reconciliation_date'])
            ?? $validated['system_balance'] ?? 0;
        $validated['difference'] = $validated['actual_balance'] - $validated['system_balance'];
        $validated['status'] = abs($validated['difference']) > 0.01 ? 'Adjustments Needed' : 'Pending';

        // Ensure entity_type uses the correct class (Finance namespace) for new records
        if (! empty($validated['entity_id']) && ! empty($validated['reconciliation_type'])) {
            $validated['entity_type'] = match ($validated['reconciliation_type']) {
                'Bank' => BankAccount::class,
                'Customer' => Client::class,
                'Account' => ChartOfAccount::class,
                default => $validated['entity_type'] ?? null,
            };
        }

        $reconciliation = Reconciliation::create($validated);
        $reconciliation->calculateDifference();

        return redirect()->route('finance.reconciliations.index')
            ->with('success', 'تم إنشاء التسوية بنجاح');
    }

    /**
     * Display the specified resource.
     */
    public function show(Reconciliation $reconciliation): InertiaResponse
    {
        $this->authorize('finance.reconciliations.view');

        $reconciliation->load(['reconciledBy', 'account', 'entity']);

        $matching = app(BankMatchingService::class);
        $statement = null;
        if ($matching->accountId($reconciliation)) {
            $lines = $matching->lines($reconciliation);
            $movements = $matching->unmatchedMovements($reconciliation);
            $unmatched = round((float) $lines->whereNull('journal_entry_line_id')->sum('amount'), 2);
            $book = round((float) $movements->sum('amount'), 2);
            $statement = [
                'lines' => $lines->map(fn ($l) => [
                    'id' => $l->id,
                    'line_date' => $l->line_date->toDateString(),
                    'description' => $l->description,
                    'reference' => $l->reference,
                    'amount' => (float) $l->amount,
                    'matched' => $l->movement ? [
                        'date' => $l->movement->journalEntry->entry_date->toDateString(),
                        'entry_number' => $l->movement->journalEntry->entry_number,
                        'description' => $l->movement->journalEntry->description,
                    ] : null,
                ])->values(),
                'movements' => $movements,
                'unmatched_statement' => $unmatched,
                'unmatched_book' => $book,
                'difference' => round($unmatched - $book, 2),
            ];
        }

        return Inertia::render('Finance/Reconciliations/Show', [
            'statement' => $statement,
            'reconciliation' => [
                'id' => $reconciliation->id,
                'reconciliation_type' => $reconciliation->reconciliation_type,
                'reconciliation_date' => $reconciliation->reconciliation_date?->format('Y-m-d'),
                'system_balance' => (float) $reconciliation->system_balance,
                'actual_balance' => (float) $reconciliation->actual_balance,
                'difference' => (float) $reconciliation->difference,
                'status' => $reconciliation->status,
                'notes' => $reconciliation->notes,
                'reconciled_at' => $reconciliation->reconciled_at?->format('Y-m-d H:i'),
                'reconciled_by' => $reconciliation->reconciledBy ? ['name' => $reconciliation->reconciledBy->name] : null,
            ],
        ]);
    }

    /**
     * Mark reconciliation as reconciled
     */
    public function reconcile(Request $request, Reconciliation $reconciliation)
    {
        $this->authorize('finance.reconciliations.create');

        if ($reconciliation->status === 'Reconciled') {
            return back()->withErrors(['error' => 'التسوية معتمدة بالفعل']);
        }

        $reconciliation->system_balance = $this->bookBalance($reconciliation->reconciliation_type, $reconciliation->entity_id, $reconciliation->reconciliation_date->toDateString())
            ?? $reconciliation->system_balance;
        $reconciliation->calculateDifference();

        // الفرق المقبول ما تفسره الأسطر غير المطابقة في الكشف والدفاتر
        $matching = app(BankMatchingService::class);
        $lines = $matching->lines($reconciliation);
        $explained = $lines->isEmpty() ? 0 : (float) $lines->whereNull('journal_entry_line_id')->sum('amount') - (float) $matching->unmatchedMovements($reconciliation)->sum('amount');
        $unexplained = round((float) $reconciliation->difference - $explained, 2);
        if (abs($unexplained) > 0.01) {
            return back()->withErrors(['error' => 'لا يمكن اعتماد التسوية: فرق غير مفسر '.number_format($unexplained, 2)]);
        }

        $reconciliation->markAsReconciled(auth()->user());

        return redirect()->route('finance.reconciliations.index')
            ->with('success', 'تم اعتماد التسوية بنجاح');
    }

    private function bookBalance(?string $type, ?int $id, string $date): ?float
    {
        $bank = $type === 'Bank' && $id ? BankAccount::find($id) : null;

        return $bank?->followsLedger() ? $bank->bookBalance($date) : null;
    }

    /**
     * Bank reconciliation - get bank statement data
     */
    public function getBankStatement(BankAccount $bankAccount, Request $request)
    {
        $this->authorize('finance.reconciliations.view');

        $date = $request->get('date', now()->toDateString());

        // Get all transactions for this bank account
        $transactions = [];

        // Get payments
        $payments = \App\Models\Finance\Payment::where('payment_date', '<=', $date)
            ->whereIn('payment_method', ['bank_transfer', 'instapay'])
            ->get();

        // Get journal entries affecting this account
        $account = ChartOfAccount::where('account_code', $bankAccount->account_code ?? '')
            ->orWhere('account_name', 'like', '%'.$bankAccount->account_name.'%')
            ->first();

        if ($account) {
            $entries = \App\Models\Finance\JournalEntryLine::where('account_id', $account->id)
                ->whereHas('journalEntry', function ($q) use ($date) {
                    $q->where('entry_date', '<=', $date)
                        ->where('status', 'posted');
                })
                ->with('journalEntry')
                ->get();

            foreach ($entries as $entry) {
                $transactions[] = [
                    'date' => $entry->journalEntry->entry_date,
                    'description' => $entry->journalEntry->description,
                    'debit' => $entry->debit_amount,
                    'credit' => $entry->credit_amount,
                    'type' => 'journal_entry',
                ];
            }
        }

        return response()->json([
            'transactions' => $transactions,
            'system_balance' => $bankAccount->balance,
        ]);
    }
}
