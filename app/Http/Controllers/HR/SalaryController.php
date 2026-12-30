<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Finance\JournalEntry;
use App\Models\Salary;
use App\Models\User;
use App\Services\HR\PayrollCalculationService;
use App\Support\Exports\StructuredListExportResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class SalaryController extends Controller
{
    private function scopedBranchId(): ?int
    {
        $user = Auth::user();
        if (! $user || ! $user->shouldScopeQueriesToBranch()) {
            return null;
        }

        return (int) $user->branch_id;
    }

    private function enforceBranchScopedUserAccess(int $targetUserId): void
    {
        $scopeId = $this->scopedBranchId();
        if ($scopeId === null) {
            return;
        }
        $targetBranchId = (int) (User::query()->whereKey($targetUserId)->value('branch_id') ?? 0);
        if ($targetBranchId !== $scopeId) {
            abort(403, 'لا يمكنك الوصول إلى موظف خارج فرعك.');
        }
    }

    private function enforceBranchScopedSalaryAccess(Salary $salary): void
    {
        $scopeId = $this->scopedBranchId();
        if ($scopeId === null) {
            return;
        }
        $salary->loadMissing('user:id,branch_id');
        if ((int) ($salary->user?->branch_id ?? 0) !== $scopeId) {
            abort(403, 'لا يمكنك الوصول إلى راتب خارج فرعك.');
        }
    }

    /**
     * Display salary management dashboard
     */
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('hr.salaries.view');
        $user = Auth::user();

        $query = Salary::with(['user:id,name,employee_code,department_id,branch_id', 'user.branch:id,name', 'processor:id,name'])
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->orderBy('user_id');

        $canViewAll = $user->hasPermission('hr.salaries.view_all') || $user->isSuperAdmin();
        $scopedBranchId = $this->scopedBranchId();

        if (! $canViewAll) {
            $query->where('user_id', $user->id);
        }
        if ($scopedBranchId !== null) {
            $query->whereHas('user', fn ($q) => $q->where('branch_id', $scopedBranchId));
        }

        // Apply filters: branch (admin/hr only)
        if ($canViewAll && $request->filled('branch_id')) {
            $query->whereHas('user', function ($q) use ($request) {
                $q->where('branch_id', $request->branch_id);
            });
        }

        // Apply filters: one or multiple employees (admin/hr only)
        if ($canViewAll) {
            $userIds = $request->input('user_ids');
            if (is_array($userIds) && count($userIds) > 0) {
                $userIds = array_map('intval', array_filter($userIds));
                if (! empty($userIds)) {
                    $query->whereIn('user_id', $userIds);
                }
            } elseif ($request->filled('user_id')) {
                $query->where('user_id', $request->user_id);
            }
        }

        if ($canViewAll && $request->filled('department_id')) {
            $query->whereHas('user', function ($q) use ($request) {
                $q->where('department_id', $request->department_id);
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('year')) {
            $query->where('year', $request->year);
        }
        if ($request->filled('month')) {
            $query->where('month', $request->month);
        }

        $perPage = \App\Support\Pagination::perPage($request, 50);

        $salaries = $query->paginate($perPage)->withQueryString()->through(function ($salary) {
            $u = $salary->user;

            return [
                'id' => $salary->id,
                'user' => $u ? [
                    'id' => $u->id,
                    'name' => $u->name,
                    'employee_code' => $u->employee_code,
                    'branch_id' => $u->branch_id,
                    'branch' => $u->branch ? ['id' => $u->branch->id, 'name' => $u->branch->name] : null,
                ] : null,
                'year' => $salary->year,
                'month' => $salary->month,
                'base_salary' => (float) $salary->base_salary,
                'net_salary' => (float) $salary->net_salary,
                'status' => $salary->status,
                'status_label' => $salary->status_label,
                'payment_method' => $salary->payment_method,
                'payment_date' => $salary->payment_date?->format('Y-m-d'),
                'created_at' => $salary->created_at?->format('Y-m-d') ?? null,
            ];
        });

        // Get statistics (for employee/staff only their own)
        $statsQuery = Salary::query();
        if (! $canViewAll) {
            $statsQuery->where('user_id', $user->id);
        }
        if ($scopedBranchId !== null) {
            $statsQuery->whereHas('user', fn ($q) => $q->where('branch_id', $scopedBranchId));
        }
        $stats = [
            'total' => $statsQuery->count(),
            'pending' => (clone $statsQuery)->where('status', 'pending')->count(),
            'paid' => (clone $statsQuery)->where('status', 'paid')->count(),
            'cancelled' => (clone $statsQuery)->where('status', 'cancelled')->count(),
            'total_amount' => (float) (clone $statsQuery)->where('status', 'paid')->sum('net_salary'),
        ];

        $employees = ! $canViewAll ? [] : User::where('status', 'active')
            ->when($scopedBranchId !== null, fn ($q) => $q->where('branch_id', $scopedBranchId))
            ->with('branch:id,name')->get(['id', 'name', 'employee_code', 'branch_id'])->map(function ($u) {
                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'employee_code' => $u->employee_code,
                    'branch_id' => $u->branch_id,
                    'branch' => $u->branch ? ['id' => $u->branch->id, 'name' => $u->branch->name] : null,
                ];
            });

        $branchesQuery = Branch::active()->orderBy('name')->select('id', 'name');
        if ($scopedBranchId !== null) {
            $branchesQuery->whereKey($scopedBranchId);
        }

        return Inertia::render('HR/Salaries/Index', [
            'salaries' => $salaries,
            'stats' => $stats,
            'branches' => $branchesQuery->get(),
            'employees' => $employees,
            'departments' => Department::where('is_active', true)->get(['id', 'name']),
            'filters' => $request->only(['branch_id', 'user_id', 'user_ids', 'department_id', 'status', 'year', 'month']),
            'can_view_all' => $canViewAll,
            'can_create' => $user->can('hr.salaries.create'),
        ]);
    }

    public function export(Request $request)
    {
        $this->authorize('hr.salaries.export');

        return StructuredListExportResponder::respond(
            $request,
            'salaries',
            ['branch_id', 'user_id', 'user_ids', 'department_id', 'status', 'year', 'month'],
            'تقرير الرواتب',
            'جاري إعداد التقرير. ستتلقى إشعاراً عند الجاهزية لتحميله.',
        );
    }

    public function exportInventory(Request $request)
    {
        $this->authorize('hr.salaries.export');

        $year = $request->get('year', now()->year);
        $month = $request->get('month', now()->month);
        $departmentId = $request->get('department_id');

        $params = array_filter(
            [
                'year' => $year,
                'month' => $month,
                'department_id' => $departmentId,
            ],
            fn ($v) => $v !== null && $v !== ''
        );

        return StructuredListExportResponder::respondUsingParams(
            $request,
            'salaries_inventory',
            $params,
            'تقرير جرد المرتبات',
            'جاري إعداد التقرير. ستتلقى إشعاراً عند الجاهزية لتحميله.',
        );
    }

    /**
     * Show salary creation form
     */
    public function create(): InertiaResponse
    {
        $this->authorize('hr.salaries.create');
        $scopedBranchId = $this->scopedBranchId();
        $employeesQuery = User::where('status', 'active');
        if ($scopedBranchId !== null) {
            $employeesQuery->where('branch_id', $scopedBranchId);
        }

        $viewer = Auth::user();

        return Inertia::render('HR/Salaries/Create', [
            'employees' => $employeesQuery->get(['id', 'name', 'employee_code', 'salary', 'pay_type'])
                ->each(fn (User $u) => $viewer->canSeeSalaryOf($u) && $u->makeVisible('salary')),
            'currentYear' => now()->year,
            'currentMonth' => now()->month,
        ]);
    }

    /**
     * Store new salary record
     */
    public function store(Request $request): \Illuminate\Http\RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $this->authorize('hr.salaries.create');
        abort_unless(Auth::user()->canSeeSalaryOf(), 403);
        $user = Auth::user();

        $this->normalizeLegacySalaryRequest($request);

        $request->validateForm([
            'user_id' => 'required|exists:users,id',
            'year' => 'required|integer|min:2020|max:2030',
            'month' => 'required|integer|min:1|max:12',
            'base_salary' => 'required|numeric|min:0|max:999999.99',
            'bonuses' => 'nullable|numeric|min:0|max:999999.99',
            'deductions' => 'nullable|numeric|min:0|max:999999.99',
            'overtime' => 'nullable|numeric|min:0|max:999999.99',
            'notes' => 'nullable|string|max:1000',
            'payment_method' => 'nullable|in:cash,bank_transfer,instapay,credit_card,cheque,online,other',
            'bank_account_id' => \App\Services\Finance\BankAccountChoice::rules($request->input('payment_method')),
            'breakdown' => 'nullable|array',
            'breakdown.*.key' => 'required_with:breakdown|string|max:255',
            'breakdown.*.value' => 'required_with:breakdown|numeric',
            'breakdown.*.type' => 'nullable|in:income,deduction',
        ]);
        $this->enforceBranchScopedUserAccess((int) $request->user_id);

        // Check if salary already exists for this period
        $existingSalary = Salary::where('user_id', $request->user_id)
            ->where('year', $request->year)
            ->where('month', $request->month)
            ->first();

        if ($existingSalary) {
            return back()
                ->withInput()
                ->withErrors(['error' => 'الراتب موجود بالفعل لهذه الفترة']);
        }

        DB::beginTransaction();
        try {
            $salaryData = $request->only(['user_id', 'year', 'month', 'base_salary', 'bonuses', 'deductions', 'overtime', 'notes', 'payment_method', 'bank_account_id']);
            $salaryData['status'] = 'pending';
            $salaryData['processed_by'] = $user->id;
            if ($request->has('breakdown') && is_array($request->breakdown)) {
                $salaryData['breakdown'] = $request->breakdown;
            }

            if ($request->boolean('use_calculation_from_schema')) {
                $service = app(PayrollCalculationService::class);
                $calculated = $service->calculateForUser(
                    (int) $request->user_id,
                    (int) $request->year,
                    (int) $request->month,
                    $request->base_salary ? (float) $request->base_salary : null,
                    $request->bonuses !== null ? (float) $request->bonuses : null,
                    $request->overtime !== null ? (float) $request->overtime : null,
                    $request->deduction_misconduct !== null ? (float) $request->deduction_misconduct : null
                );
                $salaryData['base_salary'] = $calculated['base_salary'];
                $salaryData['bonuses'] = $calculated['bonuses'];
                $salaryData['overtime'] = $calculated['overtime'];
                $salaryData['deductions'] = $calculated['total_deductions'];
                $salaryData['breakdown'] = $calculated['breakdown'];
                $salaryData['net_salary'] = $calculated['net_salary'];
            } else {
                $approved = app(PayrollCalculationService::class)->requestedOvertime((int) $request->user_id, (int) $request->year, (int) $request->month);
                if ($approved !== null) {
                    $salaryData['overtime'] = $approved;
                }
            }

            $salary = Salary::create($salaryData);

            DB::commit();

            if ($request->wantsJson()) {
                return response()->json(['salary' => $salary->fresh()], 201);
            }

            return redirect()
                ->route('hr.salaries.show', $salary)
                ->with('success', 'تم إنشاء الراتب بنجاح');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()
                ->withInput()
                ->withErrors(['error' => 'فشل في إنشاء الراتب: '.$e->getMessage()]);
        }
    }

    /**
     * Display specific salary record
     */
    public function show(Salary $salary): InertiaResponse
    {
        $user = Auth::user();
        $this->enforceBranchScopedSalaryAccess($salary);
        $canViewAll = $user->hasPermission('hr.salaries.view_all') || $user->isSuperAdmin();

        if (! $canViewAll && $salary->user_id !== $user->id) {
            abort(403, 'Unauthorized: You can only view your own salary.');
        }

        $salary->load(['user', 'processor']);

        return Inertia::render('HR/Salaries/Show', [
            'salary' => [
                'id' => $salary->id,
                'user' => [
                    'id' => $salary->user->id,
                    'name' => $salary->user->name,
                    'employee_code' => $salary->user->employee_code,
                ],
                'year' => $salary->year,
                'month' => $salary->month,
                'base_salary' => (float) $salary->base_salary,
                'bonuses' => (float) $salary->bonuses,
                'deductions' => (float) $salary->deductions,
                'overtime' => (float) $salary->overtime,
                'net_salary' => (float) $salary->net_salary,
                'total' => (float) $salary->total,
                'status' => $salary->status,
                'status_label' => $salary->status_label,
                'payment_date' => $salary->payment_date?->format('Y-m-d'),
                'notes' => $salary->notes,
                'payment_method' => $salary->payment_method,
                'bank_account_id' => $salary->bank_account_id,
                'breakdown' => $salary->breakdown ?? [],
                'processor' => $salary->processor ? [
                    'id' => $salary->processor->id,
                    'name' => $salary->processor->name,
                ] : null,
                'created_at' => $salary->created_at?->format('Y-m-d H:i:s') ?? null,
                'updated_at' => $salary->updated_at?->format('Y-m-d H:i:s') ?? null,
            ],
            'breakdown_details' => $salary->getBreakdown(),
            'pay_basis' => $this->payBasis($salary),
            'cost_split' => $this->costSplit($salary),
            'changes' => \App\Models\AuditLog::where('model_type', Salary::class)->where('model_id', $salary->id)->where('action', 'updated')->latest('id')->get()
                ->map(fn ($log) => ['id' => $log->id, 'by' => $log->user_name, 'at' => $log->created_at?->format('Y-m-d H:i'), 'reason' => $log->description,
                    'from' => $log->old_values['net_salary'] ?? null, 'to' => $log->new_values['net_salary'] ?? null]),
        ]);
    }

    /** "20 يوم × 300"؛ null لو تغيّر الحضور أو السعر أو عُدّل الراتب يدوياً بعد حسابه. */
    private function payBasis(Salary $salary): ?string
    {
        if (! $salary->user?->isPaidByAttendance()) {
            return null;
        }
        $wage = app(PayrollCalculationService::class)->attendanceWage($salary->user, (int) $salary->year, (int) $salary->month);

        return abs($wage['amount'] - (float) $salary->base_salary) < 0.01 ? $wage['label'] : null;
    }

    /** مراكز تكلفة الراتب: من القيد لو صُرف، وإلا المتوقع بالساعات المعتمدة حتى الآن. */
    private function costSplit(Salary $salary): array
    {
        $entry = $salary->journalEntries()->with('lines')->first();
        if ($entry) {
            $split = $entry->lines->where('debit_amount', '>', 0)->groupBy(fn ($l) => (int) $l->cost_center_id)->map->sum('debit_amount')->all();
        } else {
            $advance = (float) collect($salary->breakdown ?? [])->whereIn('key', PayrollCalculationService::ADVANCE_KEYS)->sum('value');
            $split = app(\App\Services\Finance\JournalEntryService::class)->salaryCostSplit($salary, (float) $salary->net_salary + $advance);
        }
        $names = \App\Models\Finance\CostCenter::whereIn('id', array_keys($split))->pluck('name', 'id');

        return [
            'posted' => (bool) $entry,
            'basis' => $salary->user?->projectCostBasis(),
            'rows' => collect($split)->map(fn ($amount, $id) => ['name' => $names[$id] ?? null, 'amount' => round((float) $amount, 2)])->values(),
        ];
    }

    /**
     * Show salary edit form
     */
    public function edit(Salary $salary): InertiaResponse
    {
        $this->authorize('hr.salaries.edit');
        $this->enforceBranchScopedSalaryAccess($salary);
        abort_unless(Auth::user()->canSeeSalaryOf(), 403);

        // Only allow editing of pending salaries
        if ($salary->status !== 'pending') {
            abort(403, 'Cannot edit non-pending salary records');
        }

        $salary->load(['user']);

        $u = $salary->user;

        return Inertia::render('HR/Salaries/Edit', [
            'salary' => [
                'id' => $salary->id,
                'user_id' => $salary->user_id,
                'user' => $u ? [
                    'id' => $u->id,
                    'name' => $u->name,
                    'employee_code' => $u->employee_code,
                ] : null,
                'year' => $salary->year,
                'month' => $salary->month,
                'base_salary' => (float) $salary->base_salary,
                'bonuses' => (float) $salary->bonuses,
                'deductions' => (float) $salary->deductions,
                'overtime' => (float) $salary->overtime,
                'net_salary' => (float) $salary->net_salary,
                'status' => $salary->status,
                'notes' => $salary->notes,
                'payment_method' => $salary->payment_method,
                'bank_account_id' => $salary->bank_account_id,
                'breakdown' => $salary->breakdown ?? [],
            ],
        ]);
    }

    /**
     * Update salary record
     */
    public function update(Request $request, Salary $salary): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('hr.salaries.edit');
        abort_unless(Auth::user()->canSeeSalaryOf(), 403);
        $this->enforceBranchScopedSalaryAccess($salary);
        $user = Auth::user();

        // Only allow editing of pending salaries
        if ($salary->status !== 'pending') {
            return back()->withErrors(['error' => 'لا يمكن تعديل الرواتب المدفوعة']);
        }

        $request->validateForm([
            'base_salary' => 'required|numeric|min:0|max:999999.99',
            'bonuses' => 'nullable|numeric|min:0|max:999999.99',
            'deductions' => 'nullable|numeric|min:0|max:999999.99',
            'overtime' => 'nullable|numeric|min:0|max:999999.99',
            'notes' => 'nullable|string|max:1000',
            'payment_method' => 'nullable|in:cash,bank_transfer,instapay,credit_card,cheque,online,other',
            'bank_account_id' => \App\Services\Finance\BankAccountChoice::rules($request->input('payment_method')),
            'breakdown' => 'nullable|array',
            'breakdown.*.key' => 'required_with:breakdown|string|max:255',
            'breakdown.*.value' => 'required_with:breakdown|numeric',
            'breakdown.*.type' => 'nullable|in:income,deduction',
            'change_reason' => 'nullable|string|max:500',
        ]);
        $before = $this->auditValues($salary);

        DB::beginTransaction();
        try {
            if ($request->boolean('use_calculation_from_schema')) {
                $service = app(PayrollCalculationService::class);
                $calculated = $service->calculateForUser(
                    (int) $salary->user_id,
                    (int) $salary->year,
                    (int) $salary->month,
                    $request->base_salary ? (float) $request->base_salary : null,
                    $request->bonuses !== null ? (float) $request->bonuses : null,
                    $request->overtime !== null ? (float) $request->overtime : null,
                    $request->deduction_misconduct !== null ? (float) $request->deduction_misconduct : null
                );
                $salary->base_salary = $calculated['base_salary'];
                $salary->bonuses = $calculated['bonuses'];
                $salary->overtime = $calculated['overtime'];
                $salary->deductions = $calculated['total_deductions'];
                $salary->breakdown = $calculated['breakdown'];
                $salary->net_salary = $calculated['net_salary'];
                $salary->processed_by = $user->id;
                $salary->notes = $request->notes ?? $salary->notes;
                $salary->payment_method = $request->payment_method ?? $salary->payment_method;
                $salary->bank_account_id = $request->bank_account_id;
                $salary->save();
            } else {
                $updateData = $request->only(['base_salary', 'bonuses', 'deductions', 'overtime', 'notes', 'breakdown', 'payment_method', 'bank_account_id']);
                $updateData['processed_by'] = $user->id;
                if (isset($updateData['breakdown'])) {
                    $updateData['breakdown'] = $this->restoreBreakdownKeys($updateData['breakdown'], $salary);
                }
                $approved = app(PayrollCalculationService::class)->requestedOvertime((int) $salary->user_id, (int) $salary->year, (int) $salary->month);
                if ($approved !== null) {
                    $updateData['overtime'] = $approved;
                }
                $salary->update($updateData);
            }
            $after = $this->auditValues($salary->fresh());
            if ($after != $before) {
                \App\Services\AuditService::log(Salary::class, $salary->id, 'updated', $before, $after, $request->input('change_reason'));
            }

            DB::commit();

            return redirect()
                ->route('hr.salaries.show', $salary)
                ->with('success', 'تم تحديث الراتب بنجاح');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()
                ->withInput()
                ->withErrors(['error' => 'فشل في تحديث الراتب: '.$e->getMessage()]);
        }
    }

    /** القيم التي تغيّر الصافي، كما تظهر في سجل التعديلات. */
    private function auditValues(Salary $salary): array
    {
        return array_map('floatval', $salary->only(['base_salary', 'bonuses', 'overtime', 'deductions', 'net_salary']));
    }

    /** نموذج التعديل يرسل اسم البند في key؛ نعيد مفتاحه الأصلي لأن سداد السلف يعتمد عليه. */
    private function restoreBreakdownKeys(array $items, Salary $salary): array
    {
        $keys = collect(PayrollCalculationService::BREAKDOWN_KEYS)->map(fn ($item) => $item['label'])->flip()
            ->merge(collect($salary->breakdown ?? [])->filter(fn ($item) => filled($item['label'] ?? null))->pluck('key', 'label'));

        return array_map(fn ($item) => isset($keys[$item['key']])
            ? ['key' => $keys[$item['key']], 'label' => $item['key']] + $item
            : $item, $items);
    }

    /**
     * Delete salary record
     */
    public function destroy(Salary $salary): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('hr.salaries.delete');
        $this->enforceBranchScopedSalaryAccess($salary);

        // Only allow deletion of pending or cancelled salaries
        if (! in_array($salary->status, ['pending', 'cancelled'])) {
            return back()->with('error', 'لا يمكن حذف الرواتب المدفوعة');
        }

        $hasPostedJe = JournalEntry::where('reference_type', 'salary')
            ->where('reference_id', $salary->id)
            ->where('status', 'posted')
            ->exists();
        if ($hasPostedJe) {
            return back()->with('error', 'لا يمكن حذف الراتب لأنه مرتبط بقيد يومية مرحّل. حفاظاً على سلامة الدفاتر يرجى عدم الحذف.');
        }

        DB::beginTransaction();
        try {
            $salary->delete();

            DB::commit();

            return redirect()
                ->route('hr.salaries.index')
                ->with('success', 'تم حذف الراتب بنجاح');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'فشل في حذف الراتب');
        }
    }

    /**
     * Preview calculation from payroll schema (حضور، إجازات، سلف، تأخير، سوء سلوك) — لا يحفظ
     */
    public function calculatePreview(Request $request): JsonResponse
    {
        $this->authorize('hr.salaries.create');
        $request->validateForm([
            'user_id' => 'required|exists:users,id',
            'year' => 'required|integer|min:2020|max:2030',
            'month' => 'required|integer|min:1|max:12',
        ]);
        $this->enforceBranchScopedUserAccess((int) $request->user_id);
        abort_unless(Auth::user()->canSeeSalaryOf(User::find($request->user_id)), 403);
        $service = app(PayrollCalculationService::class);
        $calculated = $service->calculateForUser(
            (int) $request->user_id,
            (int) $request->year,
            (int) $request->month
        );

        return response()->json([
            'message' => 'تم الحساب بنجاح',
            'breakdown_details' => $calculated['breakdown_details'],
            'breakdown' => $calculated['breakdown'],
            'net_salary' => $calculated['net_salary'],
            'base_salary' => $calculated['base_salary'],
            'pay_basis' => $calculated['pay_basis'],
            'bonuses' => $calculated['bonuses'],
            'overtime' => $calculated['overtime'],
            'total_deductions' => $calculated['total_deductions'],
        ]);
    }

    /**
     * Calculate salary for a user and period (creates or updates with full breakdown from schema)
     */
    public function calculate(Request $request): JsonResponse
    {
        $this->authorize('hr.salaries.create');
        abort_unless(Auth::user()->canSeeSalaryOf(), 403);
        $user = Auth::user();
        $request->validateForm([
            'user_id' => 'required|exists:users,id',
            'year' => 'required|integer|min:2020|max:2030',
            'month' => 'required|integer|min:1|max:12',
        ]);
        $this->enforceBranchScopedUserAccess((int) $request->user_id);
        $service = app(PayrollCalculationService::class);
        $calculated = $service->calculateForUser(
            (int) $request->user_id,
            (int) $request->year,
            (int) $request->month
        );
        $existing = Salary::where('user_id', $request->user_id)
            ->where('year', $request->year)
            ->where('month', $request->month)
            ->first();
        if ($existing && in_array($existing->status, ['approved', 'paid'], true)) {
            return back()->withErrors(['error' => 'لا يمكن إعادة حساب راتب معتمد أو مصروف']);
        }
        DB::beginTransaction();
        try {
            if ($existing) {
                $service->applyToSalary($existing, $calculated);
                $existing->save();
                $salary = $existing;
            } else {
                $salary = new Salary([
                    'user_id' => $request->user_id,
                    'year' => $request->year,
                    'month' => $request->month,
                    'status' => 'pending',
                    'processed_by' => $user->id,
                ]);
                $service->applyToSalary($salary, $calculated);
                $salary->save();
                $created = true;
            }
            $salary->load(['user', 'processor']);
            DB::commit();
            $this->notifyFinancePayrollReady((int) $request->year, (int) $request->month, (int) ($created ?? false));

            return response()->json([
                'message' => 'تم حساب الراتب بنجاح',
                'salary' => $salary,
                'breakdown' => $salary->getBreakdown(),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json(['error' => 'فشل في حساب الراتب: '.$e->getMessage()], 500);
        }
    }

    /** تنبيه من يملك صلاحية صرف الرواتب بأن رواتب شهر جديدة جاهزة (للجديد فقط، فلا تكرار عند إعادة الحساب). */
    private function notifyFinancePayrollReady(int $year, int $month, int $newCount): void
    {
        if ($newCount < 1) {
            return;
        }
        $this->sendPayrollNotification(
            ['hr.salaries.approve'],
            'payroll_ready',
            'رواتب جاهزة للصرف',
            "تم حساب {$newCount} راتب لشهر {$month}/{$year} وهي بانتظار الاعتماد والصرف",
            route('hr.salaries.index', ['status' => 'pending', 'year' => $year, 'month' => $month]),
            ['year' => $year, 'month' => $month],
        );
    }

    /** بعد الاعتماد: تنبيه واحد لمن يصرف (صلاحية الصرف ومعها اعتماد مصروفات المالية). */
    private function notifyFinancePayrollApproved(\Illuminate\Support\Collection $salaries): void
    {
        if ($salaries->isEmpty()) {
            return;
        }
        $months = $salaries->map(fn ($s) => "{$s->month}/{$s->year}")->unique();
        $query = ['status' => 'approved'];
        if ($months->count() === 1) {
            $query += ['year' => $salaries->first()->year, 'month' => $salaries->first()->month];
        }
        $this->sendPayrollNotification(
            ['hr.salaries.approve', 'finance.expenses.approve'],
            'payroll_approved',
            'رواتب معتمدة بانتظار الصرف',
            "تم اعتماد {$salaries->count()} راتب لشهر {$months->implode('، ')} بإجمالي ".number_format((float) $salaries->sum('net_salary'), 2),
            route('hr.salaries.index', $query),
            $query,
        );
        $this->notifyAccountantsPayrollApproved($salaries->count(), $months->implode('، '), $query);
    }

    /** المحاسب ومن يعتمد المصروفات بلا صلاحية صرف الرواتب: إشعار بلا مبالغ، ورابط لمن يفتح الصفحة فقط. */
    private function notifyAccountantsPayrollApproved(int $count, string $months, array $query): void
    {
        try {
            $payers = \App\Services\NotificationService::usersWithPermission('hr.salaries.approve')->pluck('id');
            $users = \App\Models\User::query()->where('status', 'active')->holdingRole('accountant')->get()
                ->concat(\App\Services\NotificationService::usersWithPermission('finance.expenses.approve'))
                ->unique('id')->whereNotIn('id', $payers)->where('id', '!=', Auth::id());
            foreach ($users as $user) {
                $opens = $user->can('hr.salaries.view_all');
                \App\Services\NotificationService::notify($user, 'payroll_approved', 'رواتب معتمدة للإجراء المالي', "تم اعتماد {$count} راتب لشهر {$months}",
                    $opens ? route('hr.salaries.index', $query) : null, $opens ? 'فتح الرواتب' : null, $query, now: true);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Payroll notification failed', ['type' => 'payroll_approved', 'error' => $e->getMessage()]);
        }
    }

    /**
     * تسليم فوري (لا عامل طابور في الإنتاج)، وفشل التنبيه لا يُفشل العملية.
     *
     * @param  array<int, string>  $permissions  المستلم يملكها كلها
     */
    private function sendPayrollNotification(array $permissions, string $type, string $title, string $message, string $url, array $meta): void
    {
        try {
            $users = \App\Services\NotificationService::usersWithPermission(array_shift($permissions));
            foreach ($permissions as $permission) {
                $users = $users->whereIn('id', \App\Services\NotificationService::usersWithPermission($permission)->pluck('id'));
            }
            foreach ($users->where('id', '!=', Auth::id()) as $user) {
                \App\Services\NotificationService::notify($user, $type, $title, $message, $url, 'فتح الرواتب', $meta, now: true);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Payroll notification failed', ['type' => $type, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Bulk calculate salaries
     */
    public function bulkCalculate(Request $request): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('hr.salaries.create');
        abort_unless(Auth::user()->canSeeSalaryOf(), 403);
        $user = Auth::user();

        $request->validateForm([
            'year' => 'required|integer|min:2020|max:2030',
            'month' => 'required|integer|min:1|max:12',
            'user_ids' => 'nullable|array',
            'user_ids.*' => 'exists:users,id',
            'department_id' => 'nullable|exists:departments,id',
        ]);

        DB::beginTransaction();
        try {
            $userIds = $request->user_ids;

            if (! $userIds) {
                // Get all active users or users from specific department
                $query = User::where('status', 'active');
                $scopedBranchId = $this->scopedBranchId();
                if ($scopedBranchId !== null) {
                    $query->where('branch_id', $scopedBranchId);
                }

                if ($request->department_id) {
                    $query->where('department_id', $request->department_id);
                }

                $userIds = $query->pluck('id')->toArray();
            }

            if (is_array($userIds) && $this->scopedBranchId() !== null) {
                foreach ($userIds as $targetUserId) {
                    $this->enforceBranchScopedUserAccess((int) $targetUserId);
                }
            }

            $calculatedCount = 0;
            $createdCount = 0;
            $skippedCount = 0;
            $service = app(PayrollCalculationService::class);

            foreach ($userIds as $userId) {
                $existing = Salary::where('user_id', $userId)
                    ->where('year', $request->year)
                    ->where('month', $request->month)
                    ->first();

                if ($existing && in_array($existing->status, ['approved', 'paid'], true)) {
                    $skippedCount++;

                    continue;
                }

                $calculated = $service->calculateForUser($userId, (int) $request->year, (int) $request->month);

                if ($existing) {
                    $service->applyToSalary($existing, $calculated);
                    $existing->processed_by = $user->id;
                    $existing->save();
                    $calculatedCount++;

                    continue;
                }

                $salary = new Salary([
                    'user_id' => $userId,
                    'year' => $request->year,
                    'month' => $request->month,
                    'status' => 'pending',
                    'processed_by' => $user->id,
                ]);
                $service->applyToSalary($salary, $calculated);
                $salary->save();
                $calculatedCount++;
                $createdCount++;
            }

            DB::commit();
            $this->notifyFinancePayrollReady((int) $request->year, (int) $request->month, $createdCount);

            $message = "تم حساب {$calculatedCount} راتب بنجاح";
            if ($skippedCount > 0) {
                $message .= " (تم تخطي {$skippedCount} راتب موجود مسبقاً)";
            }

            return redirect()
                ->route('hr.salaries.index', ['year' => $request->year, 'month' => $request->month])
                ->with('success', $message);
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['error' => 'فشل في حساب الرواتب: '.$e->getMessage()]);
        }
    }

    /**
     * Approve salary
     */
    public function approve(Request $request, Salary $salary): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('hr.salaries.approve');
        $this->enforceBranchScopedSalaryAccess($salary);
        $user = Auth::user();

        if ($salary->status !== 'pending') {
            return back()->withErrors(['error' => 'يمكن الموافقة على الرواتب قيد الانتظار فقط']);
        }

        $salary->update([
            'status' => 'approved',
            'processed_by' => $user->id,
        ]);
        $this->notifyFinancePayrollApproved(collect([$salary]));

        return redirect()
            ->route('hr.salaries.show', $salary)
            ->with('success', 'تم الموافقة على الراتب بنجاح');
    }

    /**
     * Mark salary as paid
     */
    public function markAsPaid(Request $request, Salary $salary): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('hr.salaries.approve');
        $this->enforceBranchScopedSalaryAccess($salary);
        $user = Auth::user();

        $request->validateForm([
            'payment_date' => 'nullable|date|before_or_equal:today',
            'payment_method' => 'nullable|in:cash,bank_transfer,instapay,credit_card,cheque,online,other',
            'bank_account_id' => \App\Services\Finance\BankAccountChoice::payRules(),
        ]);

        if ($salary->status !== 'approved') {
            return back()->withErrors(['error' => 'لا يمكن صرف الراتب قبل اعتماده']);
        }

        if (! $request->filled('payment_method') && ! $salary->payment_method) {
            return back()->withErrors(['payment_method' => 'طريقة الدفع مطلوبة عند صرف الراتب']);
        }

        $paymentDate = $request->payment_date ?? now();
        $fiscalPeriod = \App\Models\Finance\FiscalPeriod::getPeriodForDate($paymentDate);
        if ($request->filled('bank_account_id')) {
            $salary->bank_account_id = (int) $request->bank_account_id;
        }
        DB::transaction(fn () => $salary->update([
            'status' => 'paid',
            'processed_by' => $user->id,
            'payment_date' => $paymentDate,
            'fiscal_period_id' => $fiscalPeriod?->id,
            'payment_method' => $request->input('payment_method') ?: $salary->payment_method,
        ]));

        return redirect()
            ->route('hr.salaries.show', $salary)
            ->with('success', 'تم تحديث حالة الراتب بنجاح'.$this->unapprovedHoursNote([$salary]));
    }

    /** تنبيه لا يمنع الصرف: ساعات مشاريع غير معتمدة في شهر الراتب لا تدخل توزيع تكلفته. */
    private function unapprovedHoursNote(iterable $salaries): string
    {
        $count = collect($salaries)->filter(fn (Salary $salary) => $salary->year && $salary->month
            && \App\Models\Timesheet::withoutGlobalScopes()->whereNull('deleted_at')->where('user_id', $salary->user_id)
                ->whereNotIn('status', ['approved', 'rejected'])->whereNotNull('project_id')->where('hours', '>', 0)
                ->whereYear('date', $salary->year)->whereMonth('date', $salary->month)->exists())->count();

        return $count ? " — تنبيه: {$count} موظف لديه ساعات مشاريع غير معتمدة في شهر الراتب، فلن تدخل في توزيع تكلفته على المشاريع" : '';
    }

    /**
     * Cancel salary
     */
    public function cancel(Request $request, Salary $salary): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('hr.salaries.delete');
        $this->enforceBranchScopedSalaryAccess($salary);
        $user = Auth::user();

        $request->validateForm([
            'reason' => 'required|string|max:500',
        ]);

        if ($salary->status === 'paid') {
            return back()->withErrors(['error' => 'لا يمكن إلغاء الراتب المدفوع']);
        }

        $salary->update([
            'status' => 'cancelled',
            'processed_by' => $user->id,
            'notes' => ($salary->notes ? $salary->notes."\n" : '').'سبب الإلغاء: '.$request->reason,
        ]);

        return redirect()
            ->route('hr.salaries.show', $salary)
            ->with('success', 'تم إلغاء الراتب بنجاح');
    }

    /**
     * Get user salary history
     */
    public function userHistory(Request $request, User $user): JsonResponse
    {
        $this->authorize('hr.salaries.view');
        $this->enforceBranchScopedUserAccess((int) $user->id);
        abort_unless(Auth::user()->canSeeSalaryOf($user), 403);

        $months = $request->get('months', 12);
        $startDate = now()->subMonths($months);

        $history = Salary::where('user_id', $user->id)
            ->where(function ($q) use ($startDate) {
                $q->where('year', '>', $startDate->year)
                    ->orWhere(function ($q2) use ($startDate) {
                        $q2->where('year', $startDate->year)
                            ->where('month', '>=', $startDate->month);
                    });
            })
            ->orderBy('year', 'desc')
            ->orderBy('month', 'desc')
            ->get()
            ->map(function ($salary) {
                return [
                    'id' => $salary->id,
                    'year' => $salary->year,
                    'month' => $salary->month,
                    'base_salary' => (float) $salary->base_salary,
                    'net_salary' => (float) $salary->net_salary,
                    'status' => $salary->status,
                    'status_label' => $salary->status_label,
                    'payment_date' => $salary->payment_date?->format('Y-m-d'),
                ];
            });

        return response()->json([
            'success' => true,
            'data' => [
                'user' => $user->only(['id', 'name', 'employee_code']),
                'history' => $history,
            ],
        ]);
    }

    /**
     * Get department salary summary
     */
    public function departmentSummary(Request $request, Department $department): JsonResponse
    {
        $this->authorize('hr.salaries.view');
        $canViewAll = (Auth::user()?->hasPermission('hr.salaries.view_all') ?? false) || (Auth::user()?->isSuperAdmin() ?? false);
        if (! $canViewAll) {
            abort(403, 'غير مصرح بعرض ملخص القسم.');
        }

        $request->validateForm([
            'year' => 'required|integer|min:2020|max:2030',
            'month' => 'required|integer|min:1|max:12',
        ]);

        $salaries = Salary::where('year', $request->year)
            ->where('month', $request->month)
            ->whereHas('user', function ($q) use ($department) {
                $q->where('department_id', $department->id);
            });
        if (($scopeId = $this->scopedBranchId()) !== null) {
            $salaries->whereHas('user', fn ($q) => $q->where('branch_id', $scopeId));
        }
        $salaries = $salaries
            ->get();

        $summary = [
            'department_name' => $department->name,
            'total_employees' => $salaries->count(),
            'total_amount' => (float) $salaries->where('status', 'paid')->sum('net_salary'),
            'pending_count' => $salaries->where('status', 'pending')->count(),
            'paid_count' => $salaries->where('status', 'paid')->count(),
            'average_salary' => (float) $salaries->where('status', 'paid')->avg('net_salary'),
        ];

        return response()->json([
            'success' => true,
            'data' => $summary,
        ]);
    }

    /**
     * Bulk approve salaries
     */
    public function bulkApprove(Request $request): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $this->authorize('hr.salaries.approve');

        $request->validateForm([
            'salary_ids' => 'required|array',
            'salary_ids.*' => 'exists:salaries,id',
        ]);

        DB::beginTransaction();
        try {
            $user = Auth::user();
            $scopeId = $this->scopedBranchId();
            $salaries = Salary::whereIn('id', $request->salary_ids)
                ->where('status', 'pending')
                ->when($scopeId !== null, fn ($q) => $q->whereHas('user', fn ($u) => $u->where('branch_id', $scopeId)))
                ->get();

            $approvedCount = 0;
            foreach ($salaries as $salary) {
                $salary->update([
                    'status' => 'approved',
                    'processed_by' => $user->id,
                ]);
                $approvedCount++;
            }

            DB::commit();
            $this->notifyFinancePayrollApproved($salaries);

            $message = "تم الموافقة على {$approvedCount} راتب بنجاح";

            if ($request->header('X-Inertia') || ! $request->wantsJson()) {
                return redirect()
                    ->route('hr.salaries.index')
                    ->with('success', $message);
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'approved_count' => $approvedCount,
                'salary_ids' => $salaries->pluck('id')->values(),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            if ($request->header('X-Inertia') || ! $request->wantsJson()) {
                return back()->withErrors(['error' => 'فشل في الموافقة على الرواتب']);
            }

            return response()->json([
                'success' => false,
                'message' => 'فشل في الموافقة على الرواتب',
            ], 500);
        }
    }

    /**
     * Bulk mark as paid
     */
    public function bulkMarkAsPaid(Request $request): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('hr.salaries.approve');

        $request->validateForm([
            'salary_ids' => 'required|array',
            'salary_ids.*' => 'exists:salaries,id',
            'payment_date' => 'nullable|date|before_or_equal:today',
            'payment_method' => 'nullable|in:cash,bank_transfer,instapay,credit_card,cheque,online,other',
            'bank_account_id' => \App\Services\Finance\BankAccountChoice::payRules(),
        ]);

        if (! $request->filled('payment_method')
            && Salary::whereIn('id', $request->salary_ids)->where('status', 'approved')->whereNull('payment_method')->exists()) {
            return back()->withErrors(['payment_method' => 'بعض الرواتب بلا طريقة دفع؛ حدد طريقة الدفع للصرف']);
        }

        DB::beginTransaction();
        try {
            $user = Auth::user();
            $scopeId = $this->scopedBranchId();
            $salaries = Salary::whereIn('id', $request->salary_ids)
                ->where('status', 'approved')
                ->when($scopeId !== null, fn ($q) => $q->whereHas('user', fn ($u) => $u->where('branch_id', $scopeId)))
                ->get();

            $paymentDate = $request->payment_date ?? now();
            $fiscalPeriod = \App\Models\Finance\FiscalPeriod::getPeriodForDate($paymentDate);
            $paidCount = 0;
            foreach ($salaries as $salary) {
                if ($request->filled('bank_account_id') && ! $salary->bank_account_id) {
                    $salary->bank_account_id = (int) $request->bank_account_id;
                }
                $salary->update([
                    'status' => 'paid',
                    'processed_by' => $user->id,
                    'payment_date' => $paymentDate,
                    'fiscal_period_id' => $fiscalPeriod?->id,
                    'payment_method' => $salary->payment_method ?: $request->payment_method,
                ]);
                $paidCount++;
            }

            DB::commit();

            return redirect()
                ->route('hr.salaries.index')
                ->with('success', "تم تحديث حالة {$paidCount} راتب بنجاح".$this->unapprovedHoursNote($salaries));
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['error' => 'فشل في تحديث حالة الرواتب']);
        }
    }

    /**
     * Get payroll inventory (جرد المرتبات) — تفاصيل المرتب لكل موظف (أدمن/محاسب/موظف حسب الصلاحية)
     */
    public function inventory(Request $request): InertiaResponse
    {
        $this->authorize('hr.salaries.view');
        $user = Auth::user();
        $canViewAll = $user->hasPermission('hr.salaries.view_all') || $user->isSuperAdmin();
        $scopeId = $this->scopedBranchId();

        $year = $request->get('year', now()->year);
        $month = $request->get('month', now()->month);
        $departmentId = $request->get('department_id');

        $query = Salary::with(['user.department', 'processor'])
            ->where('year', $year)
            ->where('month', $month);

        if (! $canViewAll) {
            $query->where('user_id', $user->id);
        }
        if ($scopeId !== null) {
            $query->whereHas('user', fn ($q) => $q->where('branch_id', $scopeId));
        }

        if ($departmentId && $canViewAll) {
            $query->whereHas('user', function ($q) use ($departmentId) {
                $q->where('department_id', $departmentId);
            });
        }

        $salaries = $query->orderBy('user_id')->get()->map(function (Salary $salary) {
            $u = $salary->user;
            $breakdownDetails = $salary->getBreakdown();
            $totalsFromBreakdown = $breakdownDetails['_totals'] ?? [];
            $grossIncome = (float) ($totalsFromBreakdown['total_income'] ?? 0);
            if ($grossIncome <= 0.0001) {
                $grossIncome = (float) $salary->base_salary + (float) $salary->bonuses + (float) $salary->overtime;
            }
            $base = (float) $salary->base_salary;
            $additionsTotal = max(0, round($grossIncome - $base, 2));
            $netDeltaVsBase = round((float) $salary->net_salary - $base, 2);

            return [
                'id' => $salary->id,
                'user' => $u ? [
                    'id' => $u->id,
                    'name' => $u->name,
                    'employee_code' => $u->employee_code,
                    'avatar_url' => $u->profile_picture,
                    'department' => $u->department ? [
                        'id' => $u->department->id,
                        'name' => $u->department->name,
                    ] : null,
                ] : null,
                'base_salary' => $base,
                'bonuses' => (float) $salary->bonuses,
                'deductions' => (float) $salary->deductions,
                'overtime' => (float) $salary->overtime,
                'additions_total' => $additionsTotal,
                'gross_income' => round($grossIncome, 2),
                'net_delta_vs_base' => $netDeltaVsBase,
                'net_salary' => (float) $salary->net_salary,
                'breakdown' => $salary->breakdown ?? [],
                'breakdown_details' => $breakdownDetails,
                'status' => $salary->status,
                'status_label' => $salary->status_label,
                'payment_date' => $salary->payment_date ? system_date($salary->payment_date) : null,
                'notes' => $salary->notes,
                'processor' => $salary->processor ? [
                    'id' => $salary->processor->id,
                    'name' => $salary->processor->name,
                ] : null,
            ];
        });

        $liable = $salaries->filter(fn (array $row) => ($row['status'] ?? '') !== 'cancelled');
        $paidRows = $liable->where('status', 'paid');
        $pendingRows = $liable->whereIn('status', ['pending', 'approved']);

        $totalNetLiable = round((float) $liable->sum('net_salary'), 2);
        $totalNetPaid = round((float) $paidRows->sum('net_salary'), 2);
        $totalNetPending = round((float) $pendingRows->sum('net_salary'), 2);
        $totalDeductionsLiable = round((float) $liable->sum('deductions'), 2);
        $totalBaseLiable = round((float) $liable->sum('base_salary'), 2);
        $totalAdditionsLiable = round((float) $liable->sum('additions_total'), 2);
        $totalGrossLiable = round((float) $liable->sum('gross_income'), 2);

        $totals = [
            'total_employees' => $salaries->count(),
            'total_base_salary' => $totalBaseLiable,
            'total_bonuses' => round((float) $liable->sum('bonuses'), 2),
            'total_overtime' => round((float) $liable->sum('overtime'), 2),
            'total_additions' => $totalAdditionsLiable,
            'total_gross_income' => $totalGrossLiable,
            'total_deductions' => $totalDeductionsLiable,
            'total_net_salary' => $totalNetLiable,
            'total_net_paid' => $totalNetPaid,
            'total_net_pending' => $totalNetPending,
            'paid_count' => $paidRows->count(),
            'pending_count' => $pendingRows->count(),
            'cancelled_count' => $salaries->where('status', 'cancelled')->count(),
        ];

        $byDepartment = $liable
            ->groupBy(fn (array $row) => data_get($row, 'user.department.name') ?: 'غير محدد')
            ->map(function ($deptSalaries, $deptName) {
                return [
                    'department' => $deptName ?: 'غير محدد',
                    'count' => $deptSalaries->count(),
                    'total_net' => round((float) $deptSalaries->sum('net_salary'), 2),
                ];
            })->values();

        $missingPayrollRecords = 0;
        if ($canViewAll) {
            $missingPayrollRecords = User::query()
                ->where('status', 'active')
                ->when($scopeId !== null, fn ($q) => $q->where('branch_id', $scopeId))
                ->where(function ($q) {
                    $q->where('salary', '>', 0)
                        ->orWhereNotNull('payroll_schema_id')
                        ->orWhere('payroll_mode', 'custom');
                })
                ->whereDoesntHave('salaries', function ($q) use ($year, $month) {
                    $q->where('year', $year)->where('month', $month);
                })
                ->count();
        }

        $departments = Department::where('is_active', true)->get(['id', 'name']);

        return Inertia::render('HR/Salaries/Inventory', [
            'salaries' => $salaries,
            'totals' => $totals,
            'by_department' => $byDepartment,
            'departments' => $departments,
            'can_view_all' => $canViewAll,
            'payroll_gap' => [
                'missing_records' => $missingPayrollRecords,
            ],
            'filters' => [
                'year' => $year,
                'month' => $month,
                'department_id' => $departmentId,
            ],
        ]);
    }

    public function generateMissing(Request $request): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('hr.salaries.create');

        $year = (int) $request->get('year', now()->year);
        $month = (int) $request->get('month', now()->month);

        /** @var \App\Services\HR\PayrollCalculationService $payroll */
        $payroll = app(PayrollCalculationService::class);

        $scopeId = $this->scopedBranchId();

        $users = User::query()
            ->where('status', 'active')
            ->when($scopeId !== null, fn ($q) => $q->where('branch_id', $scopeId))
            ->where(function ($q) {
                $q->where('salary', '>', 0)
                    ->orWhereNotNull('payroll_schema_id')
                    ->orWhere('payroll_mode', 'custom');
            })
            ->whereDoesntHave('salaries', fn ($q) => $q->where('year', $year)->where('month', $month))
            ->orderBy('id')
            ->get();

        $created = 0;
        foreach ($users as $user) {
            $calculated = $payroll->calculateForUser((int) $user->id, $year, $month, null, null, null, null);
            Salary::create([
                'tenant_id' => $user->tenant_id,
                'user_id' => $user->id,
                'year' => $year,
                'month' => $month,
                'base_salary' => $calculated['base_salary'] ?? 0,
                'bonuses' => $calculated['bonuses'] ?? 0,
                'deductions' => $calculated['total_deductions'] ?? 0,
                'overtime' => $calculated['overtime'] ?? 0,
                'net_salary' => $calculated['net_salary'] ?? 0,
                'breakdown' => $calculated['breakdown'] ?? [],
                'status' => 'pending',
                'notes' => 'إنشاء يدوي من لوحة التحكم',
                'processed_by' => Auth::id(),
            ]);
            $created++;
        }

        $this->notifyFinancePayrollReady($year, $month, $created);

        return redirect()->route('hr.salaries.inventory', ['year' => $year, 'month' => $month])
            ->with('success', "تم إنشاء {$created} سجل راتب بنجاح.");
    }

    private function normalizeLegacySalaryRequest(Request $request): void
    {
        if ($request->filled('month') && is_string($request->month) && str_contains($request->month, '-') && ! $request->filled('year')) {
            [$year, $month] = explode('-', $request->month, 2);
            $request->merge([
                'year' => (int) $year,
                'month' => (int) $month,
            ]);
        }

        $merge = [];
        if ($request->has('allowances') && ! $request->has('bonuses')) {
            $merge['bonuses'] = $request->input('allowances');
        }
        if ($request->has('overtime_amount') && ! $request->has('overtime')) {
            $merge['overtime'] = $request->input('overtime_amount');
        }
        if ($request->has('bonus')) {
            $merge['bonuses'] = (float) $request->input('bonuses', $request->input('allowances', 0))
                + (float) $request->input('bonus');
        }
        if ($merge !== []) {
            $request->merge($merge);
        }
    }
}
