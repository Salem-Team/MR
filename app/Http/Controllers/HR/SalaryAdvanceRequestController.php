<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\Finance\JournalEntry;
use App\Models\SalaryAdvancePostponement;
use App\Models\SalaryAdvanceRequest;
use App\Services\HR\PayrollCalculationService;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SalaryAdvanceRequestController extends Controller
{
    use \App\Http\Controllers\Concerns\BulkApproves;

    /**
     * Display a listing of salary advance requests
     */
    public function index(Request $request): Response
    {
        $query = SalaryAdvanceRequest::with(['user', 'hrReviewer', 'adminReviewer'])
            ->orderBy('created_at', 'desc');

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $this->authorize('hr.salary_advance.view');
        $user = Auth::user();
        $canApprove = $user->hasPermission('hr.salary_advance.approve') || $user->isSuperAdmin();
        $canViewAll = $user->hasPermission('hr.salary_advance.view_all') || $canApprove;

        if (! $canViewAll) {
            $query->where('user_id', $user->id);
        } elseif ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        // Filter by amount range
        if ($request->filled('amount_from')) {
            $query->where('amount', '>=', $request->amount_from);
        }
        if ($request->filled('amount_to')) {
            $query->where('amount', '<=', $request->amount_to);
        }

        // Search by reason or user name
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('reason', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        $perPage = $this->perPage($request, 15);
        $requests = $query->paginate($perPage);

        // Get statistics efficiently
        $statsCounts = SalaryAdvanceRequest::query()
            ->when(! $canViewAll, fn ($q) => $q->where('user_id', $user->id))
            ->selectRaw('status, count(*) as count, sum(amount) as total_amount')
            ->groupBy('status')
            ->get()
            ->keyBy('status')
            ->toArray();

        $stats = [
            'total' => [
                'count' => array_sum(array_column($statsCounts, 'count')),
                'amount' => array_sum(array_column($statsCounts, 'total_amount')),
            ],
            'pending' => [
                'count' => ($statsCounts['pending_hr_review']['count'] ?? 0) + ($statsCounts['pending_admin_review']['count'] ?? 0),
                'amount' => ($statsCounts['pending_hr_review']['total_amount'] ?? 0) + ($statsCounts['pending_admin_review']['total_amount'] ?? 0),
            ],
            'approved' => [
                'count' => $statsCounts['approved']['count'] ?? 0,
                'amount' => $statsCounts['approved']['total_amount'] ?? 0,
            ],
            'disbursed' => [
                'count' => $statsCounts['disbursed']['count'] ?? 0,
                'amount' => $statsCounts['disbursed']['total_amount'] ?? 0,
            ],
            'rejected' => [
                'count' => $statsCounts['rejected']['count'] ?? 0,
                'amount' => $statsCounts['rejected']['total_amount'] ?? 0,
            ],
        ];

        return Inertia::render('HR/SalaryAdvanceRequests/Index', [
            'requests' => $requests,
            'stats' => $stats,
            'filters' => $request->only(['status', 'user_id', 'amount_from', 'amount_to', 'search']),
            'canApprove' => $canApprove,
            'canViewAll' => $canViewAll,
            'employees' => ($canViewAll)
                ? \App\Models\User::working()->orderBy('name')->get(['id', 'name', 'employee_code'])
                : [],
        ]);
    }

    /**
     * Show the form for creating a new salary advance request
     */
    public function create(): Response
    {
        $this->authorize('hr.salary_advance.view');

        return Inertia::render('HR/SalaryAdvanceRequests/Create');
    }

    /**
     * Store a newly created salary advance request
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('hr.salary_advance.view');

        $validated = $request->validateForm([
            'amount' => 'required|numeric|min:1|max:50000', // Max advance limit
            'reason' => 'required|string|max:1000',
            'payment_method' => 'nullable|in:cash,bank_transfer,instapay,credit_card,cheque,online,other',
            'bank_account_id' => \App\Services\Finance\BankAccountChoice::rules($request->input('payment_method')),
            'repayment_type' => ['required', Rule::in(['single', 'installments'])],
            'installment_months' => 'nullable|integer|min:1|max:12|required_if:repayment_type,installments',
            'expected_repayment_date' => 'nullable|date|after:today|required_if:repayment_type,single',
            'repayment_start' => ['nullable', Rule::in($this->startMonths())],
            'attachment' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:2048',
        ]);

        // Calculate monthly deduction for installments
        if ($validated['repayment_type'] === 'installments' && isset($validated['installment_months'])) {
            $validated['monthly_deduction'] = round($validated['amount'] / $validated['installment_months'], 2);
        }
        $validated = $this->withStartDate($validated);

        // Handle file upload
        if ($request->hasFile('attachment')) {
            $validated['attachment'] = $request->file('attachment')->store('salary-advance-attachments', 'public');
        }

        $validated['user_id'] = Auth::id();

        SalaryAdvanceRequest::create($validated);

        return redirect()->route('hr.salary-advance-requests.index')
            ->with('success', 'تم إرسال طلب السلفة لمراجعة الموارد البشرية');
    }

    /** الشهور المتاحة لبدء السداد: الحالي وما بعده. */
    private function startMonths(): array
    {
        return array_map(fn (int $i) => now()->startOfMonth()->addMonths($i)->format('Y-m'), range(0, 23));
    }

    private function withStartDate(array $data): array
    {
        $start = $data['repayment_type'] === 'installments' ? ($data['repayment_start'] ?? null) : null;
        unset($data['repayment_start']);

        return $data + ['repayment_start_date' => $start ? "{$start}-01" : null];
    }

    /**
     * Display the specified salary advance request
     */
    public function show(SalaryAdvanceRequest $salaryAdvanceRequest): Response
    {
        $salaryAdvanceRequest->load(['user', 'hrReviewer', 'adminReviewer', 'approvals.approver']);

        // Check if user can view this request
        $user = Auth::user();
        $canApprove = $user->hasPermission('hr.salary_advance.approve') || $user->isSuperAdmin();
        $canViewAll = $user->hasPermission('hr.salary_advance.view_all') || $canApprove;

        if (! $canViewAll && $salaryAdvanceRequest->user_id !== $user->id) {
            abort(403, 'Unauthorized to view this request.');
        }

        return Inertia::render('HR/SalaryAdvanceRequests/Show', [
            'request' => $salaryAdvanceRequest,
            'canApprove' => $canApprove,
            'schedule' => $salaryAdvanceRequest->schedule(),
            'canPostpone' => $user->hasPermission('hr.salary_advance.approve') && ! $user->isBarredFromOwnRequest($salaryAdvanceRequest->user_id)
                && in_array($salaryAdvanceRequest->status, ['approved', 'disbursed'], true),
            'canRequestPostpone' => (int) $salaryAdvanceRequest->user_id === (int) $user->id
                && in_array($salaryAdvanceRequest->status, ['approved', 'disbursed'], true),
            'postponeRequests' => $salaryAdvanceRequest->postponements()->orderBy('year')->orderBy('month')
                ->get(['id', 'month', 'year', 'status', 'reason', 'rejection_reason']),
        ]);
    }

    /**
     * Show the form for editing the specified salary advance request
     */
    public function edit(SalaryAdvanceRequest $salaryAdvanceRequest): Response
    {
        // Only allow editing if request is still pending and user owns it
        if ($salaryAdvanceRequest->user_id !== Auth::id() || $salaryAdvanceRequest->status !== 'pending_hr_review') {
            abort(403, 'Cannot edit this request.');
        }

        return Inertia::render('HR/SalaryAdvanceRequests/Edit', [
            'request' => $salaryAdvanceRequest,
        ]);
    }

    /**
     * Update the specified salary advance request
     */
    public function update(Request $request, SalaryAdvanceRequest $salaryAdvanceRequest): RedirectResponse
    {
        // Only allow editing if request is still pending and user owns it
        if ($salaryAdvanceRequest->user_id !== Auth::id() || $salaryAdvanceRequest->status !== 'pending_hr_review') {
            abort(403, 'Cannot edit this request.');
        }

        $validated = $request->validateForm([
            'amount' => 'required|numeric|min:1|max:50000',
            'reason' => 'required|string|max:1000',
            'payment_method' => 'nullable|in:cash,bank_transfer,instapay,credit_card,cheque,online,other',
            'bank_account_id' => \App\Services\Finance\BankAccountChoice::rules($request->input('payment_method')),
            'repayment_type' => ['required', Rule::in(['single', 'installments'])],
            'installment_months' => 'nullable|integer|min:1|max:12|required_if:repayment_type,installments',
            'expected_repayment_date' => 'nullable|date|after:today|required_if:repayment_type,single',
            'repayment_start' => ['nullable', Rule::in($this->startMonths())],
            'attachment' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:2048',
        ]);

        // Calculate monthly deduction for installments
        if ($validated['repayment_type'] === 'installments' && isset($validated['installment_months'])) {
            $validated['monthly_deduction'] = round($validated['amount'] / $validated['installment_months'], 2);
        }
        $validated = $this->withStartDate($validated);

        // Handle file upload
        if ($request->hasFile('attachment')) {
            // Delete old attachment if exists
            if ($salaryAdvanceRequest->attachment) {
                Storage::disk('public')->delete($salaryAdvanceRequest->attachment);
            }
            $validated['attachment'] = $request->file('attachment')->store('salary-advance-attachments', 'public');
        }

        $salaryAdvanceRequest->update($validated);

        return redirect()->route('hr.salary-advance-requests.show', $salaryAdvanceRequest)
            ->with('success', 'Salary advance request updated successfully.');
    }

    /**
     * Remove the specified salary advance request
     */
    public function destroy(SalaryAdvanceRequest $salaryAdvanceRequest): RedirectResponse
    {
        // Only allow deletion if request is still pending and user owns it
        if ($salaryAdvanceRequest->user_id !== Auth::id() || $salaryAdvanceRequest->status !== 'pending_hr_review') {
            abort(403, 'Cannot delete this request.');
        }

        $hasPostedJe = JournalEntry::where('reference_id', $salaryAdvanceRequest->id)
            ->whereIn('reference_type', ['salary_advance_request', 'salary_advance_repayment'])
            ->where('status', 'posted')
            ->exists();
        if ($hasPostedJe) {
            return redirect()->route('hr.salary-advance-requests.index')
                ->with('error', 'لا يمكن حذف الطلب لأنه مرتبط بقيد يومية مرحّل. حفاظاً على سلامة الدفاتر يرجى عدم الحذف.');
        }

        // Delete attachment if exists
        if ($salaryAdvanceRequest->attachment) {
            Storage::disk('public')->delete($salaryAdvanceRequest->attachment);
        }

        $salaryAdvanceRequest->delete();

        return redirect()->route('hr.salary-advance-requests.index')
            ->with('success', 'تم حذف طلب السلفة');
    }

    /**
     * Approve request by HR
     */
    public function approveByHR(Request $request, SalaryAdvanceRequest $salaryAdvanceRequest): RedirectResponse
    {
        $this->authorize('hr.salary_advance.approve');
        abort_if(Auth::user()->isBarredFromOwnRequest($salaryAdvanceRequest->user_id), 403, 'لا يمكنك اعتماد سلفتك');

        if (! $salaryAdvanceRequest->canBeApprovedByHR()) {
            return redirect()
                ->route('hr.salary-advance-requests.show', $salaryAdvanceRequest)
                ->withErrors(['error' => 'لا يمكن اعتماد الطلب في هذه المرحلة']);
        }

        $validated = $request->validateForm([
            'notes' => 'nullable|string|max:1000',
        ]);

        $salaryAdvanceRequest->approveByHR(Auth::user(), $validated['notes'] ?? null);

        return redirect()
            ->route('hr.salary-advance-requests.show', $salaryAdvanceRequest)
            ->with('success', 'تم اعتماد الموارد البشرية وأُرسل الطلب للإدارة');
    }

    /**
     * Reject request by HR
     */
    public function rejectByHR(Request $request, SalaryAdvanceRequest $salaryAdvanceRequest): RedirectResponse
    {
        $this->authorize('hr.salary_advance.approve');
        abort_if(Auth::user()->isBarredFromOwnRequest($salaryAdvanceRequest->user_id), 403, 'لا يمكنك رفض سلفتك');

        if (! $salaryAdvanceRequest->canBeApprovedByHR()) {
            return redirect()
                ->route('hr.salary-advance-requests.show', $salaryAdvanceRequest)
                ->withErrors(['error' => 'لا يمكن رفض الطلب في هذه المرحلة']);
        }

        $validated = $request->validateForm([
            'rejection_reason' => 'nullable|string|max:1000',
            'hr_notes' => 'nullable|string|max:1000',
        ]);

        $salaryAdvanceRequest->rejectByHR(Auth::user(), $validated['rejection_reason'] ?? '', $validated['hr_notes'] ?? null);

        return redirect()
            ->route('hr.salary-advance-requests.show', $salaryAdvanceRequest)
            ->with('success', 'تم رفض الطلب من الموارد البشرية');
    }

    /**
     * Approve request by Admin
     */
    public function approveByAdmin(Request $request, SalaryAdvanceRequest $salaryAdvanceRequest): RedirectResponse
    {
        $this->authorize('hr.salary_advance.approve');
        abort_if(Auth::user()->isBarredFromOwnRequest($salaryAdvanceRequest->user_id), 403, 'لا يمكنك اعتماد سلفتك');

        if (! $salaryAdvanceRequest->canBeApprovedByAdmin()) {
            return redirect()
                ->route('hr.salary-advance-requests.show', $salaryAdvanceRequest)
                ->withErrors(['error' => 'لا يمكن اعتماد الطلب في هذه المرحلة']);
        }

        $validated = $request->validateForm([
            'admin_notes' => 'nullable|string|max:1000',
        ]);

        $salaryAdvanceRequest->approveByAdmin(Auth::user(), $validated['admin_notes'] ?? null);

        return redirect()
            ->route('hr.salary-advance-requests.show', $salaryAdvanceRequest)
            ->with('success', 'تم اعتماد الإدارة والطلب جاهز للصرف');
    }

    /**
     * Reject request by Admin
     */
    public function rejectByAdmin(Request $request, SalaryAdvanceRequest $salaryAdvanceRequest): RedirectResponse
    {
        $this->authorize('hr.salary_advance.approve');
        abort_if(Auth::user()->isBarredFromOwnRequest($salaryAdvanceRequest->user_id), 403, 'لا يمكنك رفض سلفتك');

        if (! $salaryAdvanceRequest->canBeApprovedByAdmin()) {
            return redirect()
                ->route('hr.salary-advance-requests.show', $salaryAdvanceRequest)
                ->withErrors(['error' => 'لا يمكن رفض الطلب في هذه المرحلة']);
        }

        $validated = $request->validateForm([
            'rejection_reason' => 'nullable|string|max:1000',
            'admin_notes' => 'nullable|string|max:1000',
        ]);

        $salaryAdvanceRequest->rejectByAdmin(Auth::user(), $validated['rejection_reason'] ?? '', $validated['admin_notes'] ?? null);

        return redirect()
            ->route('hr.salary-advance-requests.show', $salaryAdvanceRequest)
            ->with('success', 'تم رفض الطلب من الإدارة');
    }

    /**
     * Mark request as disbursed
     */
    public function markAsDisbursed(Request $request, SalaryAdvanceRequest $salaryAdvanceRequest): RedirectResponse
    {
        $this->authorize('hr.salary_advance.approve');
        abort_if(Auth::user()->isBarredFromOwnRequest($salaryAdvanceRequest->user_id), 403, 'لا يمكنك اعتماد سلفتك');

        if ($salaryAdvanceRequest->status !== 'approved') {
            return redirect()
                ->route('hr.salary-advance-requests.show', $salaryAdvanceRequest)
                ->withErrors(['error' => 'لا يُصرف إلا الطلب المعتمد']);
        }

        $request->validateForm(['bank_account_id' => \App\Services\Finance\BankAccountChoice::payRules()]);
        if ($request->filled('bank_account_id')) {
            $salaryAdvanceRequest->bank_account_id = (int) $request->bank_account_id;
        }

        // Create and post journal entry (DR Custody 1300, CR Cash/Bank)
        \Illuminate\Support\Facades\DB::transaction(function () use ($salaryAdvanceRequest) {
            $salaryAdvanceRequest->markAsDisbursed();
            app(\App\Services\Finance\AutoEntryService::class)->createEntryFromSalaryAdvance($salaryAdvanceRequest);
        });

        return redirect()
            ->route('hr.salary-advance-requests.show', $salaryAdvanceRequest)
            ->with('success', 'تم صرف السلفة');
    }

    /** ترحيل قسط شهر: لا يُخصم فيه ويمتد السداد شهراً. */
    public function postpone(Request $request, SalaryAdvanceRequest $salaryAdvanceRequest, PayrollCalculationService $payroll): RedirectResponse
    {
        return $this->changePostponement($request, $salaryAdvanceRequest, $payroll, true);
    }

    public function unpostpone(Request $request, SalaryAdvanceRequest $salaryAdvanceRequest, PayrollCalculationService $payroll): RedirectResponse
    {
        return $this->changePostponement($request, $salaryAdvanceRequest, $payroll, false);
    }

    private function changePostponement(Request $request, SalaryAdvanceRequest $advance, PayrollCalculationService $payroll, bool $postpone): RedirectResponse
    {
        abort_if(Auth::user()->isBarredFromOwnRequest($advance->user_id), 403, 'لا يمكنك ترحيل أقساط سلفتك');
        $data = $request->validate(['month' => 'required|integer|between:1,12', 'year' => 'required|integer|between:2020,2100']);
        [$month, $year] = [(int) $data['month'], (int) $data['year']];

        $error = DB::transaction(function () use ($advance, $payroll, $postpone, $month, $year) {
            $advance = SalaryAdvanceRequest::whereKey($advance->id)->lockForUpdate()->firstOrFail();
            if (! in_array($advance->status, ['approved', 'disbursed'], true)) {
                return 'لا توجد أقساط قابلة للترحيل';
            }
            [$salary, $blocked] = $this->monthBlocker($advance, $payroll, $year, $month, $postpone ? 'due' : 'postponed');
            if ($blocked !== null) {
                return $blocked;
            }
            $key = ['month' => $month, 'year' => $year];
            $postpone
                ? $advance->postponements()->updateOrCreate($key, ['status' => 'approved', 'created_by' => Auth::id(),
                    'rejection_reason' => null, 'decided_by' => Auth::id(), 'decided_at' => now()])
                : $advance->postponements()->where($key)->delete();
            $payroll->recalculatePending($salary, ($postpone ? 'ترحيل' : 'إلغاء ترحيل')." قسط السلفة رقم {$advance->id}");

            return null;
        });

        return $error !== null
            ? back()->with('error', $error)
            : back()->with('success', $postpone ? "تم ترحيل قسط {$month}/{$year}" : "تم إلغاء ترحيل {$month}/{$year}");
    }

    /** يُستدعى داخل معاملة بعد قفل السلفة. @return array{0: ?\App\Models\Salary, 1: ?string} */
    private function monthBlocker(SalaryAdvanceRequest $advance, PayrollCalculationService $payroll, int $year, int $month, string $expected): array
    {
        $salary = $payroll->lockedSalary($advance->user_id, $year, $month);
        if (in_array($salary?->status, ['approved', 'paid'], true)) {
            return [$salary, 'راتب هذا الشهر معتمد بالفعل'];
        }
        $row = collect($advance->schedule())->first(fn ($r) => $r['month'] === $month && $r['year'] === $year);
        if (($row['status'] ?? null) !== $expected) {
            return [$salary, $expected === 'due' ? 'هذا الشهر ليس عليه قسط مستحق' : 'هذا الشهر غير مرحّل'];
        }

        return [$salary, null];
    }

    /** صاحب السلفة يطلب ترحيل قسط: لا أثر له حتى الاعتماد. */
    public function requestPostpone(Request $request, SalaryAdvanceRequest $salaryAdvanceRequest, PayrollCalculationService $payroll): RedirectResponse
    {
        abort_unless((int) $salaryAdvanceRequest->user_id === (int) Auth::id(), 403, 'طلب الترحيل لصاحب السلفة فقط');
        $data = $request->validate([
            'month' => 'required|integer|between:1,12', 'year' => 'required|integer|between:2020,2100',
            'reason' => 'nullable|string|max:500',
        ]);
        [$month, $year] = [(int) $data['month'], (int) $data['year']];

        $error = DB::transaction(function () use ($salaryAdvanceRequest, $payroll, $data, $month, $year) {
            $advance = SalaryAdvanceRequest::whereKey($salaryAdvanceRequest->id)->lockForUpdate()->firstOrFail();
            if (! in_array($advance->status, ['approved', 'disbursed'], true)) {
                return 'لا توجد أقساط قابلة للترحيل';
            }
            [, $blocked] = $this->monthBlocker($advance, $payroll, $year, $month, 'due');
            if ($blocked !== null) {
                return $blocked;
            }
            $key = ['month' => $month, 'year' => $year];
            if ($advance->postponements()->where($key)->where('status', 'pending')->exists()) {
                return 'يوجد طلب ترحيل لهذا الشهر بانتظار الاعتماد';
            }
            // صف المرفوض يُعاد استخدامه (الشهر فريد لكل سلفة)
            $advance->postponements()->updateOrCreate($key, ['status' => 'pending', 'reason' => $data['reason'] ?? null,
                'created_by' => Auth::id(), 'rejection_reason' => null, 'decided_by' => null, 'decided_at' => null]);

            return null;
        });

        if ($error !== null) {
            return back()->with('error', $error);
        }
        rescue(fn () => NotificationService::notifyUsersWithPermission('hr.salary_advance.approve', 'warning', 'طلب ترحيل قسط سلفة',
            "طلب ترحيل قسط {$month}/{$year} من {$salaryAdvanceRequest->user?->name} بانتظار اعتمادك",
            route('hr.salary-advance-requests.show', $salaryAdvanceRequest), 'عرض', null, Auth::id()));

        return back()->with('success', 'أُرسل طلب الترحيل للاعتماد');
    }

    public function approvePostpone(SalaryAdvanceRequest $salaryAdvanceRequest, SalaryAdvancePostponement $postponement, PayrollCalculationService $payroll): RedirectResponse
    {
        return $this->decidePostpone($salaryAdvanceRequest, $postponement, $payroll, true);
    }

    public function rejectPostpone(Request $request, SalaryAdvanceRequest $salaryAdvanceRequest, SalaryAdvancePostponement $postponement, PayrollCalculationService $payroll): RedirectResponse
    {
        $data = $request->validate(['rejection_reason' => 'nullable|string|max:500']);

        return $this->decidePostpone($salaryAdvanceRequest, $postponement, $payroll, false, $data['rejection_reason'] ?? null);
    }

    private function decidePostpone(SalaryAdvanceRequest $advance, SalaryAdvancePostponement $postponement, PayrollCalculationService $payroll, bool $approve, ?string $reason = null): RedirectResponse
    {
        $this->authorize('hr.salary_advance.approve');
        abort_if(Auth::user()->isBarredFromOwnRequest($advance->user_id), 403, 'لا يمكنك البت في ترحيل سلفتك');
        abort_unless((int) $postponement->salary_advance_request_id === (int) $advance->id, 404);

        $error = DB::transaction(function () use ($advance, $postponement, $payroll, $approve, $reason) {
            $advance = SalaryAdvanceRequest::whereKey($advance->id)->lockForUpdate()->firstOrFail();
            $row = $advance->postponements()->whereKey($postponement->id)->lockForUpdate()->firstOrFail();
            if ($row->status !== 'pending') {
                return 'تم البت في الطلب';
            }
            $salary = null;
            if ($approve) {
                if (! in_array($advance->status, ['approved', 'disbursed'], true)) {
                    return 'لا توجد أقساط قابلة للترحيل';
                }
                [$salary, $blocked] = $this->monthBlocker($advance, $payroll, $row->year, $row->month, 'due');
                if ($blocked !== null) {
                    return $blocked;
                }
            }
            $row->update(['status' => $approve ? 'approved' : 'rejected', 'rejection_reason' => $reason, 'decided_by' => Auth::id(), 'decided_at' => now()]);
            $payroll->recalculatePending($salary, "ترحيل قسط السلفة رقم {$advance->id}");

            return null;
        });

        if ($error !== null) {
            return back()->with('error', $error);
        }
        $month = "{$postponement->month}/{$postponement->year}";
        if ($advance->user) {
            $url = route('hr.salary-advance-requests.show', $advance);
            $approve
                ? NotificationService::success($advance->user, 'تم قبول طلب الترحيل', "تم ترحيل قسط {$month}", $url, 'عرض')
                : NotificationService::warning($advance->user, 'تم رفض طلب الترحيل', trim("رُفض ترحيل قسط {$month}. {$reason}"), $url, 'عرض');
        }

        return back()->with('success', $approve ? "تم ترحيل قسط {$month}" : 'تم رفض طلب الترحيل');
    }

    /**
     * Process repayment
     */
    public function processRepayment(Request $request, SalaryAdvanceRequest $salaryAdvanceRequest): JsonResponse
    {
        $this->authorize('hr.salary_advance.approve');

        if (! in_array($salaryAdvanceRequest->status, ['disbursed'])) {
            return response()->json(['error' => 'Only disbursed requests can have repayments processed.'], 400);
        }

        $validated = $request->validateForm([
            'amount' => 'required|numeric|min:0.01|max:'.$salaryAdvanceRequest->remaining_balance,
        ]);

        $amount = (float) $validated['amount'];
        \Illuminate\Support\Facades\DB::transaction(function () use ($salaryAdvanceRequest, $amount) {
            $salaryAdvanceRequest->processRepayment($amount);

            \App\Services\Finance\LedgerGuard::run(function () use ($salaryAdvanceRequest, $amount) {
                $journalService = app(\App\Services\Finance\JournalEntryService::class);
                $entry = $journalService->createFromSalaryAdvanceRepayment($salaryAdvanceRequest, $amount);
                $journalService->postEntry($entry, \Illuminate\Support\Facades\Auth::id() ?? 1);
            });
        });

        return response()->json([
            'message' => 'Repayment processed successfully.',
            'remaining_balance' => $salaryAdvanceRequest->fresh()->remaining_balance,
            'status' => $salaryAdvanceRequest->fresh()->status,
        ]);
    }

    /**
     * Get pending requests for HR review
     */
    public function pendingHRReview(): JsonResponse
    {
        $this->authorize('hr.salary_advance.approve');

        $requests = SalaryAdvanceRequest::with(['user'])
            ->pendingHRReview()
            ->orderBy('created_at', 'asc')
            ->get();

        return response()->json($requests);
    }

    /**
     * Get pending requests for Admin review
     */
    public function pendingAdminReview(): JsonResponse
    {
        $this->authorize('hr.salary_advance.approve');

        $requests = SalaryAdvanceRequest::with(['user', 'hrReviewer'])
            ->pendingAdminReview()
            ->orderBy('created_at', 'asc')
            ->get();

        return response()->json($requests);
    }

    /**
     * Get disbursed requests for repayment tracking
     */
    public function disbursedRequests(): JsonResponse
    {
        $this->authorize('hr.salary_advance.approve');

        $requests = SalaryAdvanceRequest::with(['user'])
            ->disbursed()
            ->where('remaining_balance', '>', 0)
            ->orderBy('disbursement_date', 'asc')
            ->get();

        return response()->json($requests);
    }

    public function bulkApprove(Request $request): \Illuminate\Http\RedirectResponse
    {
        return $this->bulkApproveEach($request, SalaryAdvanceRequest::class, fn (SalaryAdvanceRequest $row) => $row->canBeApprovedByHR()
            ? $this->approveByHR($request, $row)
            : $this->approveByAdmin($request, $row));
    }

    public function bulkReject(Request $request): \Illuminate\Http\RedirectResponse
    {
        return $this->bulkApproveEach($request, SalaryAdvanceRequest::class, fn (SalaryAdvanceRequest $row) => $row->canBeApprovedByHR()
            ? $this->rejectByHR($request, $row)
            : $this->rejectByAdmin($request, $row), done_label: 'تم رفض');
    }
}
