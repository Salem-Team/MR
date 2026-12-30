<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Finance\FiscalPeriod;
use App\Services\Finance\YearCloseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class FiscalPeriodController extends Controller
{
    use AuthorizesCrud;

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('finance.fiscal_periods.view');
        $query = FiscalPeriod::with('closedBy')
            ->when(in_array($request->get('sort'), ['period_name', 'fiscal_year', 'period_number', 'start_date', 'end_date', 'status'], true),
                fn ($q) => $q->orderBy($request->get('sort'), $request->get('direction') === 'asc' ? 'asc' : 'desc'))
            ->orderBy('fiscal_year', 'desc')
            ->orderBy('period_number', 'desc');

        // Filter by year
        if ($request->has('year') && $request->year) {
            $query->where('fiscal_year', $request->year);
        }

        // Filter by status
        if ($request->has('status') && $request->status) {
            $query->where('status', $request->status);
        }

        $periods = $query->paginate($this->perPage($request, 15))->withQueryString();

        // Get statistics
        $stats = [
            'total_periods' => FiscalPeriod::count(),
            'open_periods' => FiscalPeriod::where('status', 'Open')->count(),
            'closed_periods' => FiscalPeriod::where('status', 'Closed')->count(),
            'current_period' => FiscalPeriod::getCurrentPeriod(),
            'years' => FiscalPeriod::distinct()->pluck('fiscal_year')->sort()->values(),
        ];

        $can = $this->crudCan($request, [
            'create' => 'finance.fiscal_periods.create',
            'edit' => 'finance.fiscal_periods.edit',
            'delete' => 'finance.fiscal_periods.delete',
        ]);

        return Inertia::render('Finance/FiscalPeriods/Index', [
            'periods' => $periods,
            'stats' => $stats,
            'filters' => $request->only(['year', 'status']),
            'can' => $can + [
                'close' => (bool) $request->user()?->can('finance.fiscal_periods.close'),
                'undo_close' => (bool) $request->user()?->can('finance.fiscal_periods.post_closed'),
            ],
            // نتائج السنة لكل الفروع: لمن يقفل ويرى كل الفروع فقط
            'years' => $request->user()?->can('finance.fiscal_periods.close') && ! \App\Support\FinanceBranch::lockedTo($request->user()) && ! $request->user()->isMoneyBlind()
                ? app(YearCloseService::class)->years() : [],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): InertiaResponse
    {
        $this->authorize('finance.fiscal_periods.create');

        return Inertia::render('Finance/FiscalPeriods/Create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $this->authorize('finance.fiscal_periods.create');
        $validated = $request->validateForm([
            'fiscal_year' => 'required|integer|min:2020|max:2100',
            'create_all_periods' => 'boolean',
        ]);

        if ($request->get('create_all_periods', false)) {
            // Create all 12 periods for the year
            FiscalPeriod::createPeriodsForYear($validated['fiscal_year']);

            return redirect()->route('finance.fiscal-periods.index')
                ->with('success', 'تم إنشاء جميع الفترات للعام '.$validated['fiscal_year']);
        } else {
            // Create single period
            $validated = $request->validateForm([
                'period_name' => 'required|string|max:255',
                'start_date' => 'required|date',
                'end_date' => 'required|date|after:start_date',
                'fiscal_year' => 'required|integer',
                'period_number' => ['required', 'integer', 'min:1', 'max:12', \Illuminate\Validation\Rule::unique('fiscal_periods')->where('fiscal_year', $request->input('fiscal_year'))],
            ], ['period_number.unique' => 'رقم الفترة مستخدم في نفس السنة المالية']);
            $this->assertDates($validated);

            FiscalPeriod::create($validated);

            return redirect()->route('finance.fiscal-periods.index')
                ->with('success', 'تم إنشاء الفترة بنجاح');
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(FiscalPeriod $fiscalPeriod): InertiaResponse
    {
        $this->authorize('finance.fiscal_periods.view');
        $fiscalPeriod->load(['closedBy', 'journalEntries', 'accountBalances.account']);

        // Get statistics for this period
        $stats = [
            'total_entries' => $fiscalPeriod->journalEntries()->count(),
            'posted_entries' => $fiscalPeriod->journalEntries()->where('status', 'posted')->count(),
            'total_invoices' => $fiscalPeriod->invoices()->count(),
            'total_expenses' => $fiscalPeriod->expenses()->count(),
            'total_payments' => $fiscalPeriod->payments()->count(),
        ];

        return Inertia::render('Finance/FiscalPeriods/Show', [
            'period' => [
                'id' => $fiscalPeriod->id,
                'period_name' => $fiscalPeriod->period_name,
                'start_date' => $fiscalPeriod->start_date?->format('Y-m-d'),
                'end_date' => $fiscalPeriod->end_date?->format('Y-m-d'),
                'fiscal_year' => $fiscalPeriod->fiscal_year,
                'period_number' => $fiscalPeriod->period_number,
                'status' => $fiscalPeriod->status,
                'notes' => $fiscalPeriod->notes,
                'closed_at' => $fiscalPeriod->closed_at?->format('Y-m-d'),
                'closed_by' => $fiscalPeriod->closedBy ? ['name' => $fiscalPeriod->closedBy->name] : null,
            ],
            'stats' => $stats,
            'can' => [
                'close' => auth()->user()->can('finance.fiscal_periods.close'),
                'edit' => auth()->user()->can('finance.fiscal_periods.edit'),
                'reopen' => auth()->user()->can('finance.fiscal_periods.post_closed'),
            ],
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(FiscalPeriod $fiscalPeriod): InertiaResponse
    {
        $this->authorize('finance.fiscal_periods.edit');

        return Inertia::render('Finance/FiscalPeriods/Edit', [
            'period' => [
                'id' => $fiscalPeriod->id,
                'period_name' => $fiscalPeriod->period_name,
                'start_date' => $fiscalPeriod->start_date?->format('Y-m-d'),
                'end_date' => $fiscalPeriod->end_date?->format('Y-m-d'),
                'fiscal_year' => $fiscalPeriod->fiscal_year,
                'period_number' => $fiscalPeriod->period_number,
                'status' => $fiscalPeriod->status,
                'notes' => $fiscalPeriod->notes,
            ],
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, FiscalPeriod $fiscalPeriod)
    {
        $this->authorize('finance.fiscal_periods.edit');
        // Cannot update closed periods
        if ($fiscalPeriod->isClosed()) {
            return back()->withErrors(['error' => 'لا يمكن تعديل فترة مغلقة']);
        }

        $validated = $request->validateForm([
            'period_name' => 'required|string|max:255',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
            'notes' => 'nullable|string',
        ]);
        $this->assertDates($validated, $fiscalPeriod);

        $fiscalPeriod->update($validated);

        return redirect()->route('finance.fiscal-periods.index')
            ->with('success', 'تم تحديث الفترة بنجاح');
    }

    /** التاريخ الواحد له فترة واحدة، ولا فترة جديدة داخل سنة مقفلة، ولا قيد يخرج من فترته. */
    private function assertDates(array $data, ?FiscalPeriod $period = null): void
    {
        [$start, $end] = [\Carbon\Carbon::parse($data['start_date'])->toDateString(), \Carbon\Carbon::parse($data['end_date'])->toDateString()];
        $other = FiscalPeriod::overlapping($start, $end)->when($period, fn ($q) => $q->whereKeyNot($period->id))->first();
        $error = match (true) {
            $other !== null => "التواريخ تتداخل مع الفترة ({$other->period_name})",
            $start <= (string) FiscalPeriod::closedThrough() => 'هذه التواريخ داخل سنة مالية مقفلة',
            (bool) $period?->journalEntries()->where(fn ($q) => $q->whereDate('entry_date', '<', $start)->orWhereDate('entry_date', '>', $end))->exists() => 'على الفترة قيود خارج التواريخ الجديدة',
            default => null,
        };
        if ($error) {
            throw \Illuminate\Validation\ValidationException::withMessages(['start_date' => $error]);
        }
    }

    /** إقفال السنة: ترحيل نتائجها للأرباح المرحلة وإغلاق كل فتراتها. */
    public function closeYear(int $year, YearCloseService $service): RedirectResponse
    {
        $entry = $service->close($year, auth()->user());

        return back()->with('success', "تم إقفال السنة المالية {$year} بالقيد {$entry->entry_number}");
    }

    public function undoYearClose(int $year, YearCloseService $service): RedirectResponse
    {
        $service->undo($year, auth()->user());

        return back()->with('success', "تم إلغاء إقفال السنة المالية {$year}");
    }

    /**
     * Remove the specified fiscal period.
     */
    public function destroy(FiscalPeriod $fiscalPeriod): RedirectResponse
    {
        $this->authorize('finance.fiscal_periods.delete');
        if ($fiscalPeriod->isClosed()) {
            return redirect()->route('finance.fiscal-periods.index')
                ->with('error', 'لا يمكن حذف فترة مالية مغلقة');
        }

        if ($fiscalPeriod->journalEntries()->exists()) {
            return redirect()->route('finance.fiscal-periods.index')
                ->with('error', 'لا يمكن حذف الفترة المالية لوجود قيود مسجلة عليها. يرجى نقل أو حذف القيود أولاً.');
        }

        $fiscalPeriod->delete();

        return redirect()->route('finance.fiscal-periods.index')
            ->with('success', 'تم حذف الفترة المالية بنجاح');
    }

    /**
     * Close the fiscal period
     */
    public function close(Request $request, FiscalPeriod $fiscalPeriod)
    {
        if ($fiscalPeriod->isClosed()) {
            return back()->withErrors(['error' => 'الفترة مغلقة بالفعل']);
        }

        $validated = $request->validateForm([
            'notes' => 'nullable|string',
        ]);

        if ($drafts = FiscalPeriod::draftsUntil($fiscalPeriod->end_date, $fiscalPeriod->start_date)) {
            return back()->withErrors(['error' => "لا يمكن إغلاق الفترة: يوجد {$drafts} قيد مسودة داخلها. رحّلها أو احذفها أولاً"]);
        }

        try {
            $reportService = app(\App\Services\Finance\ReportService::class);
            $trialBalance = $reportService->getTrialBalance($fiscalPeriod, null, null);
            if (empty($trialBalance['is_balanced']) || ! $trialBalance['is_balanced']) {
                $totalDebit = $trialBalance['total_debit'] ?? 0;
                $totalCredit = $trialBalance['total_credit'] ?? 0;

                return back()->withErrors([
                    'error' => 'لا يمكن إغلاق الفترة: الميزان المرحلي غير متوازن (إجمالي المدين: '.$totalDebit.'، إجمالي الدائن: '.$totalCredit.'). يرجى تصحيح القيود ثم إعادة المحاولة.',
                ]);
            }
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => 'تعذر التحقق من الميزان المرحلي: '.$e->getMessage()]);
        }

        DB::transaction(function () use ($fiscalPeriod, $validated) {
            $fiscalPeriod->close(auth()->user(), $validated['notes'] ?? null);
            // Event is fired inside the close() method
        });

        return redirect()->route('finance.fiscal-periods.index')
            ->with('success', 'تم إغلاق الفترة بنجاح');
    }

    /**
     * Reopen a closed period: المدير أو من منحه صلاحية التسجيل في فترة مغلقة (على المسار)
     */
    public function reopen(FiscalPeriod $fiscalPeriod)
    {
        if (! $fiscalPeriod->isClosed()) {
            return back()->withErrors(['error' => 'الفترة مفتوحة بالفعل']);
        }
        if ($fiscalPeriod->inClosedYear()) {
            return back()->withErrors(['error' => 'سنة هذه الفترة مقفلة. ألغِ إقفال السنة أولاً']);
        }

        $fiscalPeriod->update([
            'status' => 'Open',
            'closed_by' => null,
            'closed_at' => null,
        ]);

        return redirect()->route('finance.fiscal-periods.index')
            ->with('success', 'تم إعادة فتح الفترة بنجاح');
    }
}
