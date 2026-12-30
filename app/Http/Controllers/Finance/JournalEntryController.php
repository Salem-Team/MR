<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Concerns\ImportsFinanceSheet;
use App\Http\Controllers\Controller;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Finance\AccountAnalysis;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CostCenter;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\JournalEntryLine;
use App\Services\Finance\AutoEntryService;
use App\Services\Finance\JournalEntryService;
use App\Support\FinanceBranch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class JournalEntryController extends Controller
{
    use AuthorizesCrud, ImportsFinanceSheet;

    private const SHEET = ['رقم القيد', 'التاريخ', 'البيان', 'رقم الحساب', 'مدين', 'دائن', 'مركز التكلفة', 'بيان السطر'];

    protected JournalEntryService $journalEntryService;

    protected AutoEntryService $autoEntryService;

    public function __construct(JournalEntryService $journalEntryService, AutoEntryService $autoEntryService)
    {
        $this->journalEntryService = $journalEntryService;
        $this->autoEntryService = $autoEntryService;
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('finance.journal_entries.view');
        $query = JournalEntry::with(['creator', 'poster', 'lines.account'])
            ->when(in_array($request->get('sort'), ['entry_number', 'entry_date', 'description', 'total_debit', 'total_credit', 'status', 'entry_type'], true),
                fn ($q) => $q->orderBy($request->get('sort'), $request->get('direction') === 'asc' ? 'asc' : 'desc'))
            ->orderBy('entry_date', 'desc')
            ->orderBy('created_at', 'desc');

        // Search functionality
        if ($request->has('search') && $request->search !== '') {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('entry_number', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('narration', 'like', "%{$search}%");
            });
        }

        // Filter by status
        if ($request->has('status') && $request->status !== '') {
            $query->where('status', $request->status);
        }

        // Filter by date range
        if ($request->has('date_from') && $request->date_from !== '') {
            $query->where('entry_date', '>=', $request->date_from);
        }

        if ($request->has('date_to') && $request->date_to !== '') {
            $query->where('entry_date', '<=', $request->date_to);
        }

        FinanceBranch::limit($query, FinanceBranch::current($request));
        $entries = $query->paginate($this->perPage($request, 15))->withQueryString();
        $methods = JournalEntry::paymentMethodLabels($entries->getCollection()->pluck('id'));
        $entries->getCollection()->each(fn (JournalEntry $e) => $e->setAttribute('payment_method_label', $methods[$e->id] ?? null));

        // Get statistics including data from existing finance modules
        $stats = [
            'total_entries' => JournalEntry::count(),
            'draft_entries' => JournalEntry::where('status', 'draft')->count(),
            'posted_entries' => JournalEntry::where('status', 'posted')->count(),
            'total_amount' => JournalEntry::where('status', 'posted')->sum('total_debit'),
            // Integration with existing finance modules
            'pending_invoices' => \App\Models\Finance\Invoice::whereIn('status', ['sent', 'draft'])->count(),
            'pending_payments' => \App\Models\Finance\Payment::where('status', 'pending')->count(),
            'pending_expenses' => \App\Models\Finance\Expense::where('status', 'pending')->count(),
            'auto_entries_available' => $this->getAutoEntriesCount(),
        ];

        // Get suggested entries from existing finance data
        $suggestedEntries = $this->getSuggestedEntries();

        $can = $this->crudCan($request, [
            'create' => 'finance.journal_entries.create',
            'edit' => 'finance.journal_entries.edit',
            'delete' => 'finance.journal_entries.delete',
        ]);

        return Inertia::render('Finance/JournalEntries/Index', [
            'entries' => $entries,
            'stats' => $stats,
            'suggestedEntries' => $suggestedEntries,
            'filters' => $request->only(['search', 'status', 'date_from', 'date_to']),
            'can' => $can,
        ]);
    }

    /** المقصور على فرع لا يسجل على فرع غيره. */
    private function branchRule(Request $request): array
    {
        $locked = FinanceBranch::lockedTo($request->user());

        return ['nullable', \Illuminate\Validation\Rule::in($locked ? [$locked] : \App\Models\Branch::pluck('id'))];
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): InertiaResponse
    {
        $this->authorize('finance.journal_entries.create');
        $user = auth()->user();
        $accounts = ChartOfAccount::active()->postable()
            ->orderBy('account_code')
            ->get(['id', 'account_code', 'account_name', 'account_type', 'analysis_type']);

        return Inertia::render('Finance/JournalEntries/Create', [
            'accounts' => $accounts,
            'costCenters' => CostCenter::options(),
            'suppliers' => \App\Models\Supplier::orderBy('name')->get(['id', 'name']),
            'clients' => \App\Models\Client::orderBy('name')->get(['id', 'name']),
            'analyses' => AccountAnalysis::options(),
            'entryNumber' => JournalEntry::generateEntryNumber(),
            'branches' => FinanceBranch::picker(request()),
            'canLineActions' => $user?->isSuperAdmin() || $user?->can('finance.journal_entries.line_actions'),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $this->authorize('finance.journal_entries.create');
        $this->createManual($request);

        return redirect()->route('finance.journal-entries.index')
            ->with('success', 'تم إنشاء القيد بنجاح');
    }

    public function importTemplate()
    {
        return $this->sheetTemplate(self::SHEET, [
            [1, now()->toDateString(), 'قيد افتتاحي', '1100', 1000, '', '', ''],
            [1, now()->toDateString(), 'قيد افتتاحي', '3100', '', 1000, '', ''],
        ], 'قيود اليومية', 'journal-entries-template');
    }

    /** الصفوف بنفس «رقم القيد» قيد واحد؛ المستورد مسودة تُراجع ثم تُرحّل. */
    public function import(Request $request)
    {
        $this->authorize('finance.journal_entries.create');

        return $this->importSheet($request, count(self::SHEET), function (array $lines, array &$errors) use ($request) {
            $groups = [];
            $first = [];
            foreach ($lines as $line => $r) {
                if ($r[0] === null) {
                    $errors[] = "الصف {$line}: رقم القيد مطلوب";

                    continue;
                }
                $first[(string) $r[0]] ??= $line;
                $groups[$first[(string) $r[0]]][$line] = $r;
            }
            $count = 0;
            $this->eachRow($groups, $errors, function (array $rows) use ($request, &$count) {
                $head = reset($rows);
                $data = ['entry_date' => $this->sheetDate($head[1]), 'description' => $head[2] === null ? null : (string) $head[2], 'lines' => []];
                foreach ($rows as $line => $r) {
                    if ($r[1] !== null && $this->sheetDate($r[1]) !== $data['entry_date']) {
                        throw ValidationException::withMessages(['file' => "تاريخ الصف {$line} مختلف عن باقي القيد"]);
                    }
                    $data['lines'][] = [
                        'account_id' => $this->sheetAccountId($r[3]),
                        'debit_amount' => $this->sheetNumber($r[4]),
                        'credit_amount' => $this->sheetNumber($r[5]),
                        'cost_center_id' => $this->sheetId(CostCenter::query()->where('is_active', true), ['code', 'name'], $r[6], 'مركز التكلفة'),
                        'description' => $r[7] === null ? null : (string) $r[7],
                    ];
                }
                $this->createManual($this->sheetRowRequest($request, $data));
                $count += count($rows);
            });

            return $count;
        }, self::SHEET);
    }

    /** قيد يدوي مسودة، من النموذج أو من ملف. */
    private function createManual(Request $request): JournalEntry
    {
        $validated = $request->validateForm([
            'entry_date' => 'required|date',
            'description' => 'required|string|max:1000',
            'narration' => 'nullable|string',
            'branch_id' => $this->branchRule($request),
            'lines' => 'required|array|min:2',
            'lines.*.account_id' => ['required', ChartOfAccount::existsActiveInFinanceContextRule()],
            'lines.*.description' => 'nullable|string|max:500',
            'lines.*.debit_amount' => 'nullable|numeric|min:0',
            'lines.*.credit_amount' => 'nullable|numeric|min:0',
            'lines.*.notes' => 'nullable|string|max:500',
            'lines.*.cost_center_id' => ['nullable', CostCenter::existsRule()],
            'lines.*.supplier_id' => ['nullable', \Illuminate\Validation\Rule::in(\App\Models\Supplier::pluck('id'))],
            'lines.*.client_id' => ['nullable', \Illuminate\Validation\Rule::in(\App\Models\Client::pluck('id'))],
            'lines.*.analysis_id' => 'nullable|integer',
            'lines.*.tax_rate' => 'nullable|numeric|min:0|max:100',
            'lines.*.tax_amount' => 'nullable|numeric|min:0',
        ]);

        // Validate that each line has either debit or credit (not both, not neither)
        foreach ($validated['lines'] as $index => $line) {
            $debit = (float) ($line['debit_amount'] ?? 0);
            $credit = (float) ($line['credit_amount'] ?? 0);

            if ($debit > 0 && $credit > 0) {
                throw ValidationException::withMessages(["lines.{$index}" => 'لا يمكن أن يحتوي السطر على مدين ودائن في نفس الوقت']);
            }

            if ($debit == 0 && $credit == 0) {
                throw ValidationException::withMessages(["lines.{$index}" => 'يجب أن يحتوي السطر على مبلغ مدين أو دائن']);
            }
        }

        $validated['lines'] = $this->withTaxLines($validated['lines']);

        // Calculate totals
        $totalDebit = collect($validated['lines'])->sum('debit_amount');
        $totalCredit = collect($validated['lines'])->sum('credit_amount');

        // Validate that debits equal credits
        if (abs($totalDebit - $totalCredit) > 0.01) {
            throw ValidationException::withMessages(['lines' => 'يجب أن يكون إجمالي المدين مساوياً لإجمالي الدائن']);
        }

        // Get fiscal period (must exist and not be closed)
        $period = \App\Models\Finance\FiscalPeriod::getPeriodForDate($validated['entry_date']);
        if (! $period) {
            throw ValidationException::withMessages(['entry_date' => 'لا توجد فترة محاسبية مفتوحة لهذا التاريخ']);
        }
        if ($period->isLocked()) {
            throw ValidationException::withMessages(['entry_date' => 'لا يمكن إنشاء قيود في فترة محاسبية مغلقة']);
        }

        $lines = array_map(function ($line, $index) {
            return [
                'account_id' => $line['account_id'],
                'description' => $line['description'] ?? '',
                'debit_amount' => $line['debit_amount'] ?? 0,
                'credit_amount' => $line['credit_amount'] ?? 0,
                'notes' => $line['notes'] ?? '',
                'line_order' => $index + 1,
                'cost_center_id' => $line['cost_center_id'] ?? null,
                'supplier_id' => $line['supplier_id'] ?? null,
                'client_id' => $line['client_id'] ?? null,
                'analysis_id' => $line['analysis_id'] ?? null,
                'tax_rate' => $line['tax_rate'] ?? null,
                'tax_amount' => $line['tax_amount'] ?? null,
                'is_tax_line' => $line['is_tax_line'] ?? false,
            ];
        }, $validated['lines'], array_keys($validated['lines']));

        return $this->journalEntryService->createEntry([
            'entry_date' => $validated['entry_date'],
            'description' => $validated['description'],
            'narration' => $validated['narration'] ?? null,
            'branch_id' => $validated['branch_id'] ?? null,
            'entry_type' => 'Manual',
            'fiscal_period_id' => $period->id,
            'created_by' => $request->user()->id,
        ], $lines);
    }

    /**
     * Display the specified resource.
     */
    public function show(JournalEntry $journalEntry): InertiaResponse
    {
        $journalEntry->load(['creator', 'poster', 'lines.account', 'lines.costCenter', 'lines.analysis.parent']);

        return Inertia::render('Finance/JournalEntries/Show', [
            'entry' => [
                'id' => $journalEntry->id,
                'entry_number' => $journalEntry->entry_number,
                'entry_date' => $journalEntry->entry_date?->format('Y-m-d'),
                'description' => $journalEntry->description,
                'narration' => $journalEntry->narration,
                'status' => $journalEntry->status,
                'status_label' => $journalEntry->status_label,
                'payment_method_label' => JournalEntry::paymentMethodLabels([$journalEntry->id])[$journalEntry->id] ?? null,
                'total_debit' => (float) $journalEntry->total_debit,
                'total_credit' => (float) $journalEntry->total_credit,
                'created_at' => $journalEntry->created_at?->format('Y-m-d') ?? null,
                'posted_at' => $journalEntry->posted_at?->format('Y-m-d'),
                'approved_by' => $journalEntry->approved_by,
                'can_reverse' => $journalEntry->status === 'posted' && ! $this->reversalBlocker($journalEntry),
                'lines' => $journalEntry->lines->map(function ($line) {
                    return [
                        'id' => $line->id,
                        'account_id' => $line->account_id,
                        'account' => [
                            'account_code' => $line->account->account_code,
                            'account_name' => $line->account->account_name,
                        ],
                        'description' => $line->description,
                        'debit_amount' => (float) $line->debit_amount,
                        'credit_amount' => (float) $line->credit_amount,
                        'cost_center_name' => $line->costCenter?->name,
                        'analysis_label' => $line->analysis?->label,
                        'notes' => $line->notes,
                        'line_order' => $line->line_order,
                    ];
                }),
                'creator' => $journalEntry->creator ? ['name' => $journalEntry->creator->name] : null,
                'poster' => $journalEntry->poster ? ['name' => $journalEntry->poster->name] : null,
            ],
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(JournalEntry $journalEntry): InertiaResponse|\Illuminate\Http\RedirectResponse
    {
        $this->authorize('finance.journal_entries.edit');
        $user = auth()->user();
        // Only allow editing draft entries
        if ($journalEntry->status === 'posted') {
            return redirect()->route('finance.journal-entries.show', $journalEntry)
                ->withErrors(['edit' => 'لا يمكن تعديل القيود المرحلة']);
        }

        $journalEntry->load('lines.account');

        $accounts = ChartOfAccount::active()->postable()
            ->orderBy('account_code')
            ->get(['id', 'account_code', 'account_name', 'account_type', 'analysis_type']);

        return Inertia::render('Finance/JournalEntries/Edit', [
            'entry' => [
                'id' => $journalEntry->id,
                'entry_number' => $journalEntry->entry_number,
                'entry_date' => $journalEntry->entry_date?->format('Y-m-d'),
                'description' => $journalEntry->description,
                'narration' => $journalEntry->narration,
                'branch_id' => $journalEntry->branch_id,
                'status' => $journalEntry->status,
                'lines' => $journalEntry->lines->where('is_tax_line', false)->values()->map(function ($line) {
                    return [
                        'id' => $line->id,
                        'account_id' => $line->account_id,
                        'account' => [
                            'account_code' => $line->account->account_code,
                            'account_name' => $line->account->account_name,
                        ],
                        'description' => $line->description,
                        'debit_amount' => (float) $line->debit_amount,
                        'credit_amount' => (float) $line->credit_amount,
                        'notes' => $line->notes,
                        'line_order' => $line->line_order,
                        'cost_center_id' => $line->cost_center_id,
                        'supplier_id' => $line->supplier_id,
                        'client_id' => $line->client_id,
                        'analysis_id' => $line->analysis_id,
                        'tax_rate' => $line->tax_rate === null ? null : (float) $line->tax_rate,
                        'tax_amount' => $line->tax_amount === null ? null : (float) $line->tax_amount,
                    ];
                }),
            ],
            'accounts' => $accounts,
            'costCenters' => CostCenter::options($journalEntry->lines->pluck('cost_center_id')->all()),
            'suppliers' => \App\Models\Supplier::orderBy('name')->get(['id', 'name']),
            'clients' => \App\Models\Client::orderBy('name')->get(['id', 'name']),
            'analyses' => AccountAnalysis::options(),
            'branches' => FinanceBranch::picker(request()),
            'canLineActions' => $user?->isSuperAdmin() || $user?->can('finance.journal_entries.line_actions'),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, JournalEntry $journalEntry)
    {
        $this->authorize('finance.journal_entries.edit');
        // Only allow updating draft entries
        if ($journalEntry->status === 'posted') {
            return back()->withErrors(['update' => 'لا يمكن تعديل القيود المرحلة']);
        }

        if ($journalEntry->fiscalPeriod && $journalEntry->fiscalPeriod->isLocked()) {
            return back()->withErrors(['update' => 'لا يمكن تعديل قيود في فترة محاسبية مغلقة']);
        }

        $validated = $request->validateForm([
            'entry_date' => 'required|date',
            'description' => 'required|string|max:1000',
            'narration' => 'nullable|string',
            'branch_id' => $this->branchRule($request),
            'lines' => 'required|array|min:2',
            'lines.*.account_id' => ['required', ChartOfAccount::existsActiveInFinanceContextRule()],
            'lines.*.description' => 'nullable|string|max:500',
            'lines.*.debit_amount' => 'nullable|numeric|min:0',
            'lines.*.credit_amount' => 'nullable|numeric|min:0',
            'lines.*.notes' => 'nullable|string|max:500',
            'lines.*.cost_center_id' => ['nullable', CostCenter::existsRule()],
            'lines.*.supplier_id' => ['nullable', \Illuminate\Validation\Rule::in(\App\Models\Supplier::pluck('id'))],
            'lines.*.client_id' => ['nullable', \Illuminate\Validation\Rule::in(\App\Models\Client::pluck('id'))],
            'lines.*.analysis_id' => 'nullable|integer',
            'lines.*.tax_rate' => 'nullable|numeric|min:0|max:100',
            'lines.*.tax_amount' => 'nullable|numeric|min:0',
        ]);

        // Validate that each line has either debit or credit (not both, not neither)
        foreach ($validated['lines'] as $index => $line) {
            $debit = (float) ($line['debit_amount'] ?? 0);
            $credit = (float) ($line['credit_amount'] ?? 0);

            if ($debit > 0 && $credit > 0) {
                return back()->withErrors(["lines.{$index}" => 'لا يمكن أن يحتوي السطر على مدين ودائن في نفس الوقت']);
            }

            if ($debit == 0 && $credit == 0) {
                return back()->withErrors(["lines.{$index}" => 'يجب أن يحتوي السطر على مبلغ مدين أو دائن']);
            }
        }

        $validated['lines'] = $this->withTaxLines($validated['lines']);

        // Calculate totals
        $totalDebit = collect($validated['lines'])->sum('debit_amount');
        $totalCredit = collect($validated['lines'])->sum('credit_amount');

        // Validate that debits equal credits
        if (abs($totalDebit - $totalCredit) > 0.01) {
            return back()->withErrors(['lines' => 'يجب أن يكون إجمالي المدين مساوياً لإجمالي الدائن']);
        }

        // لا تُنقل مسودة خارج فترة مغلقة ولا إليها
        $old = \App\Models\Finance\FiscalPeriod::getPeriodForDate($journalEntry->entry_date);
        if ($old?->isLocked()) {
            \App\Models\Finance\FiscalPeriod::assertOpenFor($journalEntry->entry_date, 'entry_date', $old);
        }

        // التاريخ الجديد له فترته، لا فترة القيد القديمة
        $period = \App\Models\Finance\FiscalPeriod::getPeriodForDate($validated['entry_date']);
        \App\Models\Finance\FiscalPeriod::assertOpenFor($validated['entry_date'], 'entry_date', $period);

        DB::transaction(function () use ($validated, $totalDebit, $totalCredit, $journalEntry, $period) {
            // Update journal entry
            $journalEntry->update([
                'fiscal_period_id' => $period->id,
                'entry_date' => $validated['entry_date'],
                'description' => $validated['description'],
                'narration' => $validated['narration'] ?? null,
                'branch_id' => array_key_exists('branch_id', $validated) ? $validated['branch_id'] : $journalEntry->branch_id,
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
            ]);

            // Delete existing lines
            $journalEntry->lines()->delete();

            // Create new lines
            foreach ($validated['lines'] as $index => $lineData) {
                JournalEntryLine::create([
                    'journal_entry_id' => $journalEntry->id,
                    'account_id' => $lineData['account_id'],
                    'description' => $lineData['description'],
                    'debit_amount' => $lineData['debit_amount'] ?? 0,
                    'credit_amount' => $lineData['credit_amount'] ?? 0,
                    'notes' => $lineData['notes'],
                    'line_order' => $index + 1,
                    'cost_center_id' => $lineData['cost_center_id'] ?? null,
                    'supplier_id' => $lineData['supplier_id'] ?? null,
                    'client_id' => $lineData['client_id'] ?? null,
                    'analysis_id' => $lineData['analysis_id'] ?? null,
                    'tax_rate' => $lineData['tax_rate'] ?? null,
                    'tax_amount' => $lineData['tax_amount'] ?? null,
                    'is_tax_line' => $lineData['is_tax_line'] ?? false,
                ]);
            }
        });

        return redirect()->route('finance.journal-entries.index')
            ->with('success', 'تم تحديث القيد بنجاح');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(JournalEntry $journalEntry)
    {
        $this->authorize('finance.journal_entries.delete');
        // Only allow deleting draft entries
        if ($journalEntry->status === 'posted') {
            return back()->withErrors(['delete' => 'لا يمكن حذف القيود المرحلة']);
        }

        if ($journalEntry->fiscalPeriod && $journalEntry->fiscalPeriod->isLocked()) {
            return back()->withErrors(['delete' => 'لا يمكن حذف قيود في فترة محاسبية مغلقة']);
        }

        $journalEntry->delete();

        return redirect()->route('finance.journal-entries.index')
            ->with('success', 'تم حذف القيد بنجاح');
    }

    /**
     * Post a journal entry
     */
    public function post(JournalEntry $journalEntry)
    {
        if ($journalEntry->status === 'posted') {
            return back()->withErrors(['post' => 'القيد مرحل بالفعل']);
        }

        if (! $journalEntry->isBalanced()) {
            return back()->withErrors(['post' => 'القيد غير متوازن']);
        }

        if ($journalEntry->fiscalPeriod && $journalEntry->fiscalPeriod->isLocked()) {
            return back()->withErrors(['post' => 'لا يمكن ترحيل قيود في فترة محاسبية مغلقة']);
        }

        try {
            $this->journalEntryService->postEntry($journalEntry, auth()->id());

            return back()->with('success', 'تم ترحيل القيد بنجاح');
        } catch (\Exception $e) {
            return back()->withErrors(['post' => $e->getMessage()]);
        }
    }

    /**
     * Approve a journal entry
     */
    public function approve(JournalEntry $journalEntry)
    {
        if ($journalEntry->approved_by) {
            return back()->withErrors(['approve' => 'القيد موافق عليه بالفعل']);
        }

        $success = $journalEntry->approve(auth()->id());

        if ($success) {
            return back()->with('success', 'تم الموافقة على القيد بنجاح');
        } else {
            return back()->withErrors(['approve' => 'فشل في الموافقة على القيد']);
        }
    }

    /** سبب منع عكس القيد، أو null إن كان متاحاً. */
    private function reversalBlocker(JournalEntry $entry): ?string
    {
        if ($entry->reference_type === 'journal_entry_reversal') {
            return 'هذا قيد عكسي ولا يمكن عكسه';
        }
        if ($entry->reference_type === FiscalPeriod::YEAR_CLOSE) {
            return 'قيد إقفال سنة: ألغِ إقفال السنة من صفحة الفترات المالية';
        }
        $statuses = JournalEntry::where('reference_type', 'journal_entry_reversal')->where('reference_id', $entry->id)->pluck('status');

        return match (true) {
            $statuses->contains('posted') => 'القيد معكوس بالفعل',
            $statuses->contains('draft') => 'يوجد قيد عكسي مسودة لهذا القيد، رحّله أو احذفه أولاً',
            $this->sourceIsActive($entry) => 'هذا قيد تلقائي من مستند ما زال قائماً؛ ألغِه من المصدر',
            default => null,
        };
    }

    /** عكس القيد التلقائي من هنا يترك مستنده قائماً بلا قيد. */
    private function sourceIsActive(JournalEntry $entry): bool
    {
        $class = match ($entry->reference_type) {
            'expense', 'expense_payment' => \App\Models\Finance\Expense::class,
            'invoice' => \App\Models\Finance\Invoice::class,
            'payment' => \App\Models\Finance\Payment::class,
            'client_file_invoice_payment' => \App\Models\ClientFileInvoicePayment::class,
            'salary' => \App\Models\Salary::class,
            \App\Models\CustodyExpense::class => \App\Models\CustodyExpense::class,
            'supplier_payment' => \App\Models\SupplierPayment::class,
            'supplier_invoice' => \App\Models\Finance\SupplierInvoice::class,
            'liability' => \App\Models\Finance\Liability::class,
            'liability_payment' => \App\Models\Finance\LiabilityPayment::class,
            'cash_transfer' => \App\Models\Finance\CashTransfer::class,
            'cheque' => \App\Models\Finance\Cheque::class,
            'bank_instrument' => \App\Models\Finance\BankInstrumentMovement::class,
            'progress_claim', 'progress_claim_retention' => \App\Models\Finance\ProgressClaim::class,
            'trip' => \App\Models\Trip::class,
            'stock_receipt', 'stock_adjustment', 'stock_issue' => \App\Models\StockMovement::class,
            default => null,
        };
        $source = $class ? $class::withoutGlobalScopes()->find($entry->reference_id) : null;
        if (! $source || (method_exists($source, 'trashed') && $source->trashed())) {
            return false;
        }
        // حالات المستند التي لا قيد لها أصلاً
        $inactive = match ($entry->reference_type) {
            'expense', 'expense_payment', \App\Models\CustodyExpense::class => ['draft', 'pending', 'rejected', 'cancelled'],
            'invoice' => ['draft', 'cancelled'],
            'payment' => ['pending', 'processing', 'failed', 'refunded', 'cancelled'],
            default => ['cancelled'],
        };

        return ! in_array($source->getRawOriginal('status'), $inactive, true);
    }

    /**
     * Reverse a journal entry
     */
    public function reverse(Request $request, JournalEntry $journalEntry)
    {
        if ($journalEntry->status !== 'posted') {
            return back()->withErrors(['reverse' => 'يمكن عكس القيود المرحلة فقط']);
        }

        $validated = $request->validateForm([
            'reason' => 'required|string|max:500',
        ]);

        $reversingEntry = DB::transaction(function () use ($journalEntry, $validated) {
            JournalEntry::whereKey($journalEntry->id)->lockForUpdate()->first();
            if ($error = $this->reversalBlocker($journalEntry)) {
                throw ValidationException::withMessages(['reverse' => $error]);
            }

            return app(JournalEntryService::class)->reversePosted($journalEntry, auth()->id(), $validated['reason']);
        });

        return redirect()->route('finance.journal-entries.show', $reversingEntry)
            ->with('success', 'تم عكس القيد وترحيل القيد العكسي');
    }

    /**
     * Get count of transactions that can be auto-converted to journal entries
     */
    /**
     * يضيف لكل سطر عليه ضريبة سطراً بنفس الجانب على حساب الضريبة (مبلغ السطر صافٍ).
     */
    private function withTaxLines(array $lines): array
    {
        $taxLines = [];
        foreach ($lines as $i => $line) {
            $side = (float) ($line['debit_amount'] ?? 0) > 0 ? 'debit_amount' : 'credit_amount';
            $rate = (float) ($line['tax_rate'] ?? 0);
            $amount = round((float) ($line['tax_amount'] ?? 0) ?: (float) ($line[$side] ?? 0) * $rate / 100, 2);
            $lines[$i]['tax_rate'] = $rate ?: null;
            $lines[$i]['tax_amount'] = $amount ?: null;
            if ($amount <= 0) {
                continue;
            }
            $account = $this->taxAccount($side === 'debit_amount') ?? throw ValidationException::withMessages([
                'lines' => 'لا يوجد حساب ضريبة في دليل الحسابات. أضف حساب أصول أو خصوم يحتوي اسمه على "ضريبة".',
            ]);
            $taxLines[] = [
                'account_id' => $account->id,
                'description' => 'ضريبة - '.($line['description'] ?? ''),
                'debit_amount' => 0,
                'credit_amount' => 0,
                $side => $amount,
                'notes' => null,
                'cost_center_id' => $account->cost_center_policy === 'not_accepted' ? null : ($line['cost_center_id'] ?? null),
                'is_tax_line' => true,
            ];
        }

        return array_merge(array_values($lines), $taxLines);
    }

    /** shortcut: حساب الضريبة يُعرف من اسمه (مدخلات للمدين، مخرجات للدائن)؛ أضف إعداداً صريحاً إن تعددت الأنواع. */
    private function taxAccount(bool $isDebit): ?ChartOfAccount
    {
        $side = $isDebit ? 'مدخلات' : 'مخرجات';

        return ChartOfAccount::active()
            ->whereIn('account_type', ['assets', 'liabilities'])
            ->where('account_name', 'like', '%ضريب%')
            ->orderBy('account_code')
            ->get()
            ->sortBy(fn (ChartOfAccount $a) => (str_contains($a->account_name, $side) ? 0 : 2) + (str_contains($a->account_name, 'القيمة المضافة') ? 0 : 1))
            ->first();
    }

    private function getAutoEntriesCount()
    {
        $invoicesCount = \App\Models\Finance\Invoice::where('status', 'paid')
            ->whereDoesntHave('journalEntries')
            ->count();

        $paymentsCount = \App\Models\Finance\Payment::where('status', 'completed')
            ->whereDoesntHave('journalEntries')
            ->count();

        $expensesCount = \App\Models\Finance\Expense::whereIn('status', ['approved', 'paid'])
            ->whereDoesntHave('journalEntries')
            ->count();

        return $invoicesCount + $paymentsCount + $expensesCount;
    }

    /**
     * Get suggested journal entries from existing finance data
     */
    private function getSuggestedEntries()
    {
        $suggestions = collect();

        // Suggest entries for paid invoices
        $paidInvoices = \App\Models\Finance\Invoice::where('status', 'paid')
            ->whereDoesntHave('journalEntries')
            ->with('client')
            ->limit(5)
            ->get();

        foreach ($paidInvoices as $invoice) {
            $suggestions->push([
                'type' => 'invoice',
                'source_id' => $invoice->id,
                'title' => "قيد فاتورة #{$invoice->invoice_number}",
                'description' => "تسجيل إيراد من {$invoice->client_name}",
                'amount' => $invoice->total,
                'date' => $invoice->paid_date ?? $invoice->invoice_date,
                'suggested_lines' => [
                    [
                        'account_name' => 'النقدية',
                        'debit_amount' => $invoice->total,
                        'credit_amount' => 0,
                    ],
                    [
                        'account_name' => 'إيرادات المبيعات',
                        'debit_amount' => 0,
                        'credit_amount' => $invoice->total,
                    ],
                ],
            ]);
        }

        // Suggest entries for approved expenses
        $approvedExpenses = \App\Models\Finance\Expense::whereIn('status', ['approved', 'paid'])
            ->whereDoesntHave('journalEntries')
            ->limit(5)
            ->get();

        foreach ($approvedExpenses as $expense) {
            $suggestions->push([
                'type' => 'expense',
                'source_id' => $expense->id,
                'title' => "قيد مصروف #{$expense->expense_number}",
                'description' => $expense->description,
                'amount' => $expense->amount,
                'date' => $expense->expense_date?->format('Y-m-d'),
                'suggested_lines' => [
                    [
                        'account_name' => 'مصروفات عامة',
                        'debit_amount' => $expense->amount,
                        'credit_amount' => 0,
                    ],
                    [
                        'account_name' => 'النقدية',
                        'debit_amount' => 0,
                        'credit_amount' => $expense->amount,
                    ],
                ],
            ]);
        }

        return $suggestions->take(10);
    }

    /**
     * Auto-create and post journal entry from existing finance transaction (invoice, payment, expense).
     * Uses AutoEntryService which ensures fiscal_period_id and double-entry rules.
     */
    public function createFromFinanceTransaction(Request $request)
    {
        $validated = $request->validateForm([
            'type' => 'required|in:invoice,payment,expense',
            'source_id' => 'required|integer',
        ]);

        try {
            switch ($validated['type']) {
                case 'invoice':
                    $invoice = \App\Models\Finance\Invoice::findOrFail($validated['source_id']);
                    $this->autoEntryService->createEntryFromInvoice($invoice);
                    break;
                case 'payment':
                    $payment = \App\Models\Finance\Payment::findOrFail($validated['source_id']);
                    $this->autoEntryService->createEntryFromPayment($payment);
                    break;
                case 'expense':
                    $expense = \App\Models\Finance\Expense::findOrFail($validated['source_id']);
                    $this->autoEntryService->createEntryFromExpense($expense);
                    break;
            }
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'تم إنشاء وترحيل القيد بنجاح']);
    }
}
