<?php

namespace App\Http\Controllers;

use App\Events\CustodyApproved;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Traits\AuthorizesCrud;
use App\Listeners\NotifyCustodyAssignee;
use App\Models\Custody;
use App\Models\CustodyDocument;
use App\Models\CustodyExpense;
use App\Models\CustodyRenewal;
use App\Models\Finance\CostCenter;
use App\Models\Finance\JournalEntry;
use App\Models\User;
use App\Services\CustodyService;
use App\Services\Finance\JournalEntryService;
use App\Support\EloquentRelationGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class CustodyController extends Controller
{
    use AuthorizesCrud;

    public function __construct(
        private readonly CustodyService $custodyService
    ) {}

    /**
     * رؤية/تعديل العهدة: إداري مع اعتماد أو منصّة، أو صاحب العهدة، أو من أنشأ السجل.
     */
    private function ensureUserCanAccessCustody(User $user, Custody $custody): void
    {
        if ($user->shouldScopeQueriesToBranch()) {
            $employeeBranchId = (int) ($custody->employee()->value('branch_id') ?? 0);
            if ($employeeBranchId !== (int) $user->branch_id) {
                abort(403, 'ليس لديك صلاحية الوصول لعهدة خارج فرعك.');
            }
        }

        if ($user->isSuperAdminOrAdmin() || $user->hasPermission('finance.custodies.approve')) {
            return;
        }
        if ((int) $custody->employee_id === (int) $user->id) {
            return;
        }
        if ((int) ($custody->created_by ?? 0) === (int) $user->id) {
            return;
        }
        abort(403, 'ليس لديك صلاحية عرض أو إدارة هذه العهدة.');
    }

    /**
     * إضافة مصروف/رسوم: صلاحية المالية أو صاحب العهدة (بعد الاعتماد).
     */
    private function authorizeCustodyExpenseWrite(User $user, Custody $custody): void
    {
        $this->ensureUserCanAccessCustody($user, $custody);
        if ($user->hasPermission('finance.custodies.edit')) {
            return;
        }
        if ((int) $custody->employee_id === (int) $user->id && $custody->canAddExpenses()) {
            return;
        }
        abort(403, 'لا يمكنك تسجيل صرف على هذه العهدة.');
    }

    /**
     * تعديل/حذف بند: المالية أو صاحب العهدة لبنوده التي أنشأها فقط.
     */
    private function authorizeCustodyExpenseRow(User $user, Custody $custody, CustodyExpense $expense): void
    {
        $this->ensureUserCanAccessCustody($user, $custody);
        if ($expense->custody_id !== $custody->id) {
            abort(404);
        }
        if ($user->hasPermission('finance.custodies.edit')) {
            return;
        }
        if (
            (int) $custody->employee_id === (int) $user->id
            && (int) ($expense->created_by ?? 0) === (int) $user->id
            && ! in_array($custody->status, [Custody::STATUS_CLOSED, Custody::STATUS_SETTLED], true)
        ) {
            return;
        }
        abort(403, 'لا يمكنك تعديل أو حذف هذا البند.');
    }

    /** قاعدة exists موحّدة مع scopeForCustodyEmployeeRoster (HR الداخلي فقط). */
    private function custodyEmployeeExistsRule(): \Illuminate\Validation\Rules\Exists
    {
        return Rule::exists('users', 'id')->where(function ($q) {
            $q->where('status', 'active')
                ->where(function ($q2) {
                    $q2->whereNull('role')
                        ->orWhereNotIn('role', ['client', 'partner']);
                });
        });
    }

    private function ensureBranchScopedEmployee(User $actor, int $employeeId): void
    {
        if (! $actor->shouldScopeQueriesToBranch()) {
            return;
        }
        $targetBranchId = (int) (User::query()->whereKey($employeeId)->value('branch_id') ?? 0);
        if ($targetBranchId !== (int) $actor->branch_id) {
            abort(403, 'لا يمكنك اختيار موظف خارج فرعك.');
        }
    }

    /**
     * Display a listing of custodies
     */
    public function index(Request $request): InertiaResponse|RedirectResponse
    {
        $this->authorize('finance.custodies.view');

        // رابط كانوني: ?page=1&per_page=15 — بدونها VDataTableServer يطلق زيارة Inertia ثانية وتظهر شاشة فارغة مؤقتة
        if (! $request->filled('page')) {
            $params = $request->query();
            $params['page'] = 1;
            if (! $request->filled('per_page')) {
                $params['per_page'] = 15;
            }

            $request->session()->reflash(); // التحويلة دي كانت بتضيّع رسائل الحذف

            return redirect()->route('custodies.index', $params);
        }

        $data = $this->custodyService->getIndexData($request, $request->user());
        $data['can'] = $this->crudCan($request, [
            'create' => 'finance.custodies.create',
            'edit' => 'finance.custodies.edit',
            'delete' => 'finance.custodies.delete',
        ]);

        return Inertia::render('Custodies/Index', $data);
    }

    /**
     * عهود الموظف الحالي (بدون صلاحية عرض كل العهد).
     */
    public function mine(Request $request): InertiaResponse|RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        if (! $request->filled('page')) {
            $params = $request->query();
            $params['page'] = 1;
            if (! $request->filled('per_page')) {
                $params['per_page'] = 15;
            }

            $request->session()->reflash(); // التحويلة دي كانت بتضيّع رسائل الحذف

            return redirect()->route('custodies.mine', $params);
        }

        $perPage = min(50, max(5, (int) $request->input('per_page', 15)));

        $custodies = Custody::query()
            ->where('employee_id', $user->id)
            ->whereNotIn('status', [Custody::STATUS_REJECTED])
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return Inertia::render('Custodies/Mine', [
            'custodies' => $custodies,
        ]);
    }

    /**
     * Show the form for creating a new custody
     */
    public function create(): InertiaResponse
    {
        $this->authorize('finance.custodies.create');
        $actor = Auth::user();
        abort_unless($actor instanceof User, 403);
        $data = $this->custodyService->getCreateFormData($actor);

        return Inertia::render('Custodies/Create', $data);
    }

    /**
     * Store a newly created custody (موظف فقط — بدون عميل أو ملف عمل)
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('finance.custodies.create');

        // Inertia/VSelect قد ترسل "" بدل null — قواعد exists تفشل على السلسلة الفارغة
        $normalizeFk = static function ($value): ?int {
            if ($value === null || $value === '' || $value === false) {
                return null;
            }
            if (is_string($value) && ! is_numeric($value)) {
                return null;
            }

            return (int) $value;
        };

        $request->merge([
            'employee_id' => $normalizeFk($request->input('employee_id')),
            'client_id' => $normalizeFk($request->input('client_id')),
            'client_file_id' => $normalizeFk($request->input('client_file_id')),
            'cost_center_id' => $normalizeFk($request->input('cost_center_id')),
        ]);

        // سوبر أدمن/أدمن أو صلاحية activate_on_create: تفعيل فوري، فالمال يخرج الآن
        $creator = Auth::user();
        $autoActivate = $creator && (
            $creator->isSuperAdminOrAdmin()
            || $creator->hasPermission('finance.custodies.activate_on_create')
        );

        $validated = $request->validateForm([
            'amount' => 'required|numeric|min:0.01',
            'employee_id' => ['required', 'integer', $this->custodyEmployeeExistsRule()],
            'client_id' => ['nullable', 'integer', \App\Models\Client::existsInFinanceContextRule()],
            'client_file_id' => 'nullable|integer|exists:client_files,id',
            'cost_center_id' => ['nullable', 'integer', CostCenter::existsRule()],
            'company_percentage' => 'nullable|numeric|min:0|max:100',
            'payment_method' => ($autoActivate ? 'required' : 'nullable').'|in:cash,bank_transfer,instapay,credit_card,cheque,online,other',
            'bank_account_id' => \App\Services\Finance\BankAccountChoice::rules($request->input('payment_method')),
            'purpose' => 'nullable|string',
            'notes' => 'nullable|string',
            'given_at' => 'nullable|date',
        ]);

        $validated['deduct_from_project'] = false;
        $actor = Auth::user();
        abort_unless($actor instanceof User, 403);
        $this->ensureBranchScopedEmployee($actor, (int) $validated['employee_id']);
        $validated['branch_id'] = User::query()->whereKey((int) $validated['employee_id'])->value('branch_id');

        $validated['created_by'] = Auth::id();
        $validated['status'] = $autoActivate
            ? Custody::STATUS_APPROVED
            : Custody::STATUS_PENDING_ADMIN_APPROVAL;
        if (Schema::hasColumn('custodies', 'assigned_approver_id')) {
            $validated['assigned_approver_id'] = null;
        }
        $validated['given_at'] = $request->has('given_at') && $request->given_at
            ? \Carbon\Carbon::parse($request->given_at)
            : now();

        DB::beginTransaction();
        try {
            $custody = Custody::create($validated);

            $custody->total_projects_amount = 0;
            $custody->total_deducted_amount = 0;

            if ($autoActivate) {
                $custody->accountant_approved_by = $creator->id;
                $custody->accountant_approved_at = now();
                $custody->admin_approved_by = $creator->id;
                $custody->admin_approved_at = now();
            }

            $custody->save();

            // قيد الصرف مع العهدة في نفس المعاملة
            if ($autoActivate) {
                event(new CustodyApproved($custody->fresh()));
            }

            DB::commit();
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return back()
                ->withInput()
                ->withErrors(['error' => 'فشل في إنشاء العهدة: '.$e->getMessage()]);
        }

        CustodyService::forgetIndexStatsCache();

        HandleInertiaRequests::forgetAuthUserCache((int) $validated['employee_id']);

        if (! $autoActivate) {
            NotifyCustodyAssignee::pendingAssignment($custody->fresh());
        }

        $successMessage = $autoActivate
            ? ($creator && $creator->isSuperAdminOrAdmin()
                ? 'تم إنشاء العهدة وتفعيلها تلقائياً (سوبر أدمن/أدمن). يمكنك تسجيل المصروفات فوراً.'
                : 'تم إنشاء العهدة وتفعيلها فوراً وفق صلاحيتك. يمكنك تسجيل المصروفات.')
            : 'تم إنشاء العهدة. ستُفعّل بعد موافقة أدمن النظام على صفحة العهدة.';

        return redirect()
            ->route('custodies.show', $custody)
            ->with('success', $successMessage);
    }

    /**
     * Display the specified custody
     * تحميل آمن: لا يعتمد على جداول/أعمدة قد تكون غير موجودة بعد (تجديدات، معتمد معيّن).
     * Fault-tolerant: أي استثناء يُسجّل ويُرجع صفحة خطأ بدلاً من 500.
     */
    public function show(Custody $custody): InertiaResponse|SymfonyResponse
    {
        try {
            $viewer = Auth::user();
            abort_unless($viewer instanceof User, 403);
            $this->ensureUserCanAccessCustody($viewer, $custody);

            $relations = [
                'employee',
                'branch',
                'accountantApprover',
                'adminApprover',
                'expenses.creator',
                'expenses.analysis.parent',
                'expenses.documents',
                'documents',
                'creator',
                'client',
                'collectedPayments:id,custody_id,payment_number,client_name,amount,payment_date',
                'collectedFilePayments.invoice:id,invoice_number',
            ];

            if (Schema::hasColumn('custodies', 'assigned_approver_id')) {
                $relations[] = 'assignedApprover';
            }
            if (Schema::hasTable('custody_renewals')) {
                $relations[] = 'renewals.renewedByUser';
            }

            $custody->load($relations);

            if (! Schema::hasTable('custody_renewals')) {
                $custody->setRelation('renewals', collect());
            }
            if (! Schema::hasColumn('custodies', 'assigned_approver_id')) {
                $custody->setRelation('assignedApprover', null);
            }

            foreach (['expenses', 'documents', 'renewals'] as $rel) {
                EloquentRelationGuard::ensureLoadedRelationIsCollection($custody, $rel);
            }

            // حساب المبالغ الإضافية (null-safe)
            $custody->company_amount = $custody->calculateCompanyAmount();
            $custody->client_total = 0.0;

            // روابط المستندات: لا تستخدم $exp->documents — يتعارض مع عمود JSON بنفس الاسم؛ استخدم getRelation بعد ensure.
            foreach ($custody->expenses as $exp) {
                EloquentRelationGuard::ensureLoadedRelationIsCollection($exp, 'documents');
                $exp->analysis_label = $exp->analysis?->label;
                foreach ($exp->getRelation('documents') as $doc) {
                    if ($doc instanceof CustodyDocument) {
                        $doc->file_url = $doc->file_path ? Storage::disk('public')->url($doc->file_path) : null;
                    }
                }
            }
            foreach ($custody->getRelation('documents') as $doc) {
                if ($doc instanceof CustodyDocument) {
                    $doc->file_url = $doc->file_path ? Storage::disk('public')->url($doc->file_path) : null;
                }
            }

            return Inertia::render('Custodies/Show', [
                'custody' => $custody,
                'costCenters' => CostCenter::options([$custody->cost_center_id, ...$custody->expenses->pluck('cost_center_id')]),
                'accounts' => \App\Models\Finance\ChartOfAccount::where('account_type', 'expenses')->active()
                    ->orderBy('account_code')->get(['id', 'account_code', 'account_name']),
                'analyses' => \App\Models\Finance\AccountAnalysis::options(),
            ]);
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('CustodyController@show failed', [
                'custody_id' => $custody->id ?? null,
                'message' => $e->getMessage(),
                'exception' => get_class($e),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
            report($e);

            return Inertia::render('errors/UnifiedErrorPage', [
                'type' => 'server_unavailable',
                'message' => 'حدث خطأ أثناء تحميل العهدة. يرجى المحاولة لاحقاً أو العودة للقائمة.',
            ])->toResponse(request())->setStatusCode(500);
        }
    }

    /**
     * Show the form for editing the specified custody
     */
    public function edit(Custody $custody): InertiaResponse
    {
        $this->authorize('finance.custodies.edit');
        $actor = Auth::user();
        abort_unless($actor instanceof User, 403);
        $this->ensureUserCanAccessCustody($actor, $custody);
        $employeesQuery = User::forCustodyEmployeeRoster()->select('id', 'name', 'email');
        if ($actor->shouldScopeQueriesToBranch()) {
            $employeesQuery->where('branch_id', (int) $actor->branch_id);
        }
        $employees = $employeesQuery->orderBy('name')->get();

        $clientFiles = \App\Models\ClientFile::with('client:id,name,company')
            ->select('id', 'file_number', 'client_id', 'activity', 'funder_name')
            ->orderByDesc('id')
            ->get()
            ->map(fn ($f) => [
                'id' => $f->id,
                'file_number' => $f->file_number,
                'client_id' => $f->client_id,
                'client_name' => $f->client?->name ?? $f->funder_name ?? '—',
                'client_company' => $f->client?->company ?? '',
                'activity' => $f->activity ?? '',
                'label' => ($f->file_number ?? '#'.$f->id).' — '.($f->client?->name ?? $f->funder_name ?? '—'),
            ]);

        return Inertia::render('Custodies/Edit', [
            'custody' => $custody,
            'employees' => $employees,
            'clientFiles' => $clientFiles,
            'costCenters' => CostCenter::options([$custody->cost_center_id]),
            'clients' => \App\Models\Client::select('id', 'name', 'company', 'phone', 'sort_order')
                ->registryOrdered()
                ->get(),
        ]);
    }

    /**
     * Update the specified custody
     */
    public function update(Request $request, Custody $custody): RedirectResponse
    {
        $this->authorize('finance.custodies.edit');
        $actor = Auth::user();
        abort_unless($actor instanceof User, 403);
        $this->ensureUserCanAccessCustody($actor, $custody);
        if (in_array($custody->status, [Custody::STATUS_CLOSED, Custody::STATUS_SETTLED], true)) {
            return back()->withErrors(['error' => 'لا يمكن تعديل العهدة بعد الإغلاق أو التسوية.']);
        }

        $normalizeFk = static function ($value): ?int {
            if ($value === null || $value === '' || $value === false) {
                return null;
            }
            if (is_string($value) && ! is_numeric($value)) {
                return null;
            }

            return (int) $value;
        };

        $request->merge([
            'employee_id' => $normalizeFk($request->input('employee_id')),
            'client_id' => $normalizeFk($request->input('client_id')),
            'client_file_id' => $normalizeFk($request->input('client_file_id')),
            'cost_center_id' => $normalizeFk($request->input('cost_center_id')),
        ]);

        $validated = $request->validateForm([
            'amount' => 'required|numeric|min:0.01',
            'employee_id' => ['required', 'integer', $this->custodyEmployeeExistsRule()],
            'client_id' => ['nullable', 'integer', \App\Models\Client::existsInFinanceContextRule()],
            'client_file_id' => 'nullable|integer|exists:client_files,id',
            'cost_center_id' => ['nullable', 'integer', CostCenter::existsRule()],
            'payment_method' => ($custody->status === Custody::STATUS_APPROVED ? 'required' : 'nullable').'|in:cash,bank_transfer,instapay,credit_card,cheque,online,other',
            'bank_account_id' => \App\Services\Finance\BankAccountChoice::rules($request->input('payment_method')),
            'purpose' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);
        $this->ensureBranchScopedEmployee($actor, (int) $validated['employee_id']);
        $validated['branch_id'] = User::query()->whereKey((int) $validated['employee_id'])->value('branch_id');

        if ($custody->total_expenses > (float) $validated['amount'] + (float) $custody->collected_amount) {
            return back()->withErrors(['amount' => 'المبلغ الجديد أقل من إجمالي المصروفات الحالية.']);
        }

        $previousEmployeeId = (int) $custody->employee_id;
        $newEmployeeId = (int) $validated['employee_id'];

        DB::beginTransaction();
        try {
            $custody->update(array_merge($validated, [
                'deduct_from_project' => false,
            ]));
            if ($custody->status === Custody::STATUS_APPROVED && $custody->wasChanged(['amount', 'cost_center_id', 'client_id', 'payment_method', 'bank_account_id'])) {
                app(\App\Services\Finance\JournalEntryService::class)->repostCustody($custody->refresh(), $actor->id);
            }

            DB::commit();
            CustodyService::forgetIndexStatsCache();

            HandleInertiaRequests::forgetAuthUserCache($previousEmployeeId);
            if ($newEmployeeId !== $previousEmployeeId) {
                HandleInertiaRequests::forgetAuthUserCache($newEmployeeId);
                NotifyCustodyAssignee::reassigned($custody->fresh(), $previousEmployeeId);
            }

            return redirect()
                ->route('custodies.show', $custody)
                ->with('success', 'تم تحديث العهدة بنجاح.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return back()
                ->withInput()
                ->withErrors(['error' => 'فشل في تحديث العهدة: '.$e->getMessage()]);
        }
    }

    /**
     * Remove the specified custody
     */
    public function destroy(Custody $custody): RedirectResponse
    {
        $this->authorize('finance.custodies.delete');
        $this->ensureUserCanAccessCustody(Auth::user(), $custody);

        $expensesTotal = (float) $custody->total_expenses;
        if ($expensesTotal > 0.00001) {
            return redirect()
                ->route('custodies.index')
                ->withErrors(['error' => 'لا يمكن حذف العهدة بعد تسجيل مصروفات عليها.']);
        }

        $hasPostedJe = JournalEntry::where('reference_type', Custody::class)
            ->where('reference_id', $custody->id)
            ->where('status', 'posted')
            ->exists();
        if ($hasPostedJe) {
            return redirect()
                ->route('custodies.index')
                ->withErrors(['error' => 'لا يمكن حذف العهدة لأنها مرتبطة بقيد يومية مرحّل.']);
        }

        DB::transaction(fn () => $custody->delete());
        CustodyService::forgetIndexStatsCache();

        return redirect()
            ->route('custodies.index')
            ->with('success', 'تم حذف العهدة بنجاح.');
    }

    /**
     * اعتماد/رفض مرحلة المحاسب (عهود قديمة أو مسارات خاصة): صلاحية اعتماد العهد أو أدمن/سوبر أدمن منصة.
     */
    private function authorizeCustodyAccountantPhase(Custody $custody): void
    {
        $user = Auth::user();
        if (! $user) {
            abort(403);
        }
        if ($user->can('finance.custodies.approve')) {
            return;
        }
        if ($user->isSuperAdminOrAdmin()) {
            return;
        }
        abort(403, 'ليس لديك صلاحية اعتماد أو رفض هذه العهدة في مرحلة المحاسب.');
    }

    /**
     * اعتماد نهائي / رفض أدمن / إغلاق / تسوية: صلاحية finance.custodies.approve أو أدمن/سوبر أدمن منصة (كما في الواجهة).
     */
    private function authorizeFinanceCustodyApproveOrPlatformAdmin(): void
    {
        $user = Auth::user();
        if (! $user) {
            abort(403);
        }
        if ($user->can('finance.custodies.approve')) {
            return;
        }
        if ($user->isSuperAdminOrAdmin()) {
            return;
        }
        abort(403, 'ليس لديك صلاحية اعتماد العهد أو إتمام إجراءات الإدارة عليها.');
    }

    /**
     * Approve custody by accountant
     */
    public function approveByAccountant(Request $request, Custody $custody): RedirectResponse
    {
        $this->authorizeCustodyAccountantPhase($custody);
        $user = Auth::user();
        $this->ensureUserCanAccessCustody($user, $custody);

        if ($custody->status !== Custody::STATUS_PENDING_ACCOUNTANT_APPROVAL) {
            return back()->withErrors(['error' => 'لا يمكن الموافقة على هذه العهدة في حالتها الحالية']);
        }

        $request->validateForm([
            'notes' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            // سوبر أدمن / أدمن: موافقة محاسب = اعتماد نهائي (نفس منطق «يتجاوز القيد» في الإنشاء)
            if ($user->isSuperAdminOrAdmin()) {
                $this->ensureCustodyHasPaymentMethod($custody);
                $custody->update([
                    'status' => Custody::STATUS_APPROVED,
                    'accountant_approved_by' => $user->id,
                    'accountant_approved_at' => now(),
                    'admin_approved_by' => $user->id,
                    'admin_approved_at' => now(),
                ]);
                event(new \App\Events\CustodyApproved($custody));
                DB::commit();
                CustodyService::forgetIndexStatsCache();

                return back()->with('success', 'تم اعتماد العهدة بالكامل (محاسب وأدمن). يمكن الآن تسجيل المصروفات.');
            }

            $custody->update([
                'status' => Custody::STATUS_PENDING_ADMIN_APPROVAL,
                'accountant_approved_by' => $user->id,
                'accountant_approved_at' => now(),
            ]);

            DB::commit();
            CustodyService::forgetIndexStatsCache();

            return back()->with('success', 'تم اعتماد العهدة من المحاسب. في انتظار موافقة الأدمن.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['error' => 'فشل في اعتماد العهدة: '.$e->getMessage()]);
        }
    }

    /**
     * Reject custody by accountant
     */
    public function rejectByAccountant(Request $request, Custody $custody): RedirectResponse
    {
        $this->authorizeCustodyAccountantPhase($custody);
        $user = Auth::user();
        $this->ensureUserCanAccessCustody($user, $custody);

        if ($custody->status !== Custody::STATUS_PENDING_ACCOUNTANT_APPROVAL) {
            return back()->withErrors(['error' => 'لا يمكن رفض هذه العهدة في حالتها الحالية']);
        }

        $validated = $request->validateForm([
            'rejection_reason' => 'required|string|max:1000',
        ]);

        DB::beginTransaction();
        try {
            $custody->update([
                'status' => Custody::STATUS_REJECTED,
                'accountant_rejection_reason' => $validated['rejection_reason'],
            ]);

            DB::commit();
            CustodyService::forgetIndexStatsCache();

            return back()->with('success', 'تم رفض العهدة من المحاسب.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['error' => 'فشل في رفض العهدة: '.$e->getMessage()]);
        }
    }

    /** الاعتماد النهائي هو لحظة خروج المال. */
    private function ensureCustodyHasPaymentMethod(Custody $custody): void
    {
        if (! $custody->payment_method) {
            throw \Illuminate\Validation\ValidationException::withMessages(['error' => 'حدد طريقة الدفع من تعديل العهدة قبل اعتمادها']);
        }
    }

    /**
     * Approve custody by admin
     */
    public function approveByAdmin(Request $request, Custody $custody): RedirectResponse
    {
        $this->authorizeFinanceCustodyApproveOrPlatformAdmin();
        $user = Auth::user();
        $this->ensureUserCanAccessCustody($user, $custody);

        if ($custody->status !== Custody::STATUS_PENDING_ADMIN_APPROVAL) {
            return back()->withErrors(['error' => 'لا يمكن الموافقة على هذه العهدة في حالتها الحالية']);
        }

        $validated = $request->validateForm([
            'notes' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            $this->ensureCustodyHasPaymentMethod($custody);
            $custody->update([
                'status' => Custody::STATUS_APPROVED,
                'admin_approved_by' => $user->id,
                'admin_approved_at' => now(),
            ]);

            event(new \App\Events\CustodyApproved($custody));

            DB::commit();
            CustodyService::forgetIndexStatsCache();

            return back()->with('success', 'تم اعتماد العهدة من الأدمن. يمكن الآن تسجيل المصروفات.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['error' => 'فشل في اعتماد العهدة: '.$e->getMessage()]);
        }
    }

    /**
     * Reject custody by admin
     */
    public function rejectByAdmin(Request $request, Custody $custody): RedirectResponse
    {
        $this->authorizeFinanceCustodyApproveOrPlatformAdmin();
        $user = Auth::user();
        $this->ensureUserCanAccessCustody($user, $custody);

        if ($custody->status !== Custody::STATUS_PENDING_ADMIN_APPROVAL) {
            return back()->withErrors(['error' => 'لا يمكن رفض هذه العهدة في حالتها الحالية']);
        }

        $validated = $request->validateForm([
            'rejection_reason' => 'required|string|max:1000',
        ]);

        DB::beginTransaction();
        try {
            $custody->update([
                'status' => Custody::STATUS_REJECTED,
                'admin_rejection_reason' => $validated['rejection_reason'],
            ]);

            DB::commit();
            CustodyService::forgetIndexStatsCache();

            return back()->with('success', 'تم رفض العهدة من الأدمن.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['error' => 'فشل في رفض العهدة: '.$e->getMessage()]);
        }
    }

    /**
     * Add expense to custody
     */
    public function addExpense(Request $request, Custody $custody): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);
        $this->authorizeCustodyExpenseWrite($user, $custody);
        if (! $custody->canAddExpenses()) {
            return back()->withErrors(['error' => 'لا يمكن إضافة مصروفات. العهدة غير معتمدة بعد.']);
        }

        $maxKb = (int) config('uploads.max_file_kb', 61440);
        $validated = $request->validateForm([
            'type' => 'required|in:fees,expenses',
            'account_id' => ['nullable', 'integer', \App\Models\Finance\ChartOfAccount::existsActiveInFinanceContextRule()],
            'analysis_id' => ['nullable', 'integer', \App\Models\Finance\AccountAnalysis::ruleFor($request->input('account_id'))],
            'expense_category' => 'required|in:fees,transportation,other',
            'amount' => 'required|numeric|min:0.01',
            'description' => 'required|string|max:1000',
            'expense_date' => 'required|date',
            'notes' => 'nullable|string',
            'payment_method' => 'required|in:cash,bank_transfer,instapay,credit_card,cheque,online,other',
            'cost_center_id' => ['nullable', 'integer', CostCenter::existsRule()],
            'project_id' => ['nullable', 'integer', fn ($a, $v, $fail) => \App\Models\Project::whereKey($v)->exists() ?: $fail('المشروع غير موجود.')],
            'client_id' => ['nullable', 'integer', fn ($a, $v, $fail) => \App\Models\Client::whereKey($v)->exists() ?: $fail('العميل غير موجود.')],
            'documents' => 'nullable|array',
            'documents.*' => 'nullable|file|max:'.$maxKb,
            // حقول الفاتورة الحكومية (اختياري)
            'create_gov_invoice' => 'nullable|boolean',
            'gov_entity' => 'required_if:create_gov_invoice,1,true|nullable|string|max:255',
            'gov_invoice_number' => 'nullable|string|max:100',
            'gov_items' => 'required_if:create_gov_invoice,1,true|nullable|array|min:1',
            'gov_items.*.description' => 'nullable|string|max:500',
            'gov_items.*.quantity' => 'nullable|numeric|min:0',
            'gov_items.*.rate' => 'nullable|numeric|min:0',
            'gov_tax_rate' => 'nullable|numeric|min:0|max:100',
            'gov_currency' => 'nullable|string|max:10',
            'gov_status' => 'nullable|in:draft,submitted,approved,rejected,paid',
            'gov_invoice_date' => 'nullable|date',
            'gov_due_date' => 'nullable|date',
            'gov_description' => 'nullable|string|max:2000',
            'gov_notes' => 'nullable|string|max:2000',
        ]);

        // المعلّق يحجز من المتاح حتى يُعتمد أو يُرفض
        $newTotal = $custody->expenses()->where('status', '!=', 'rejected')->sum('amount') + $validated['amount'];
        if ($newTotal > $custody->availableAmount()) {
            return back()->withErrors(['error' => 'المبلغ يتجاوز المبلغ المتبقي في العهدة']);
        }

        DB::beginTransaction();
        try {
            $expense = CustodyExpense::create([
                'payment_method' => $validated['payment_method'],
                'custody_id' => $custody->id,
                'type' => $validated['type'],
                'expense_category' => $validated['expense_category'],
                'amount' => $validated['amount'],
                'description' => $validated['description'],
                'expense_date' => $validated['expense_date'],
                'notes' => $validated['notes'] ?? null,
                // العهدة لا تحمل مشروعاً: المشروع/العميل يُترجمان إلى مركز تكلفة
                'cost_center_id' => $validated['cost_center_id']
                    ?? CostCenter::idForProject($validated['project_id'] ?? null)
                    ?? CostCenter::idForClient($validated['client_id'] ?? null),
                'account_id' => $validated['account_id'] ?? null,
                'analysis_id' => $validated['analysis_id'] ?? null,
                'created_by' => Auth::id(),
                'status' => 'pending',
            ]);

            // إنشاء فاتورة حكومية مرتبطة إذا طلب الموظف ذلك
            $createGov = filter_var($request->input('create_gov_invoice'), FILTER_VALIDATE_BOOLEAN);
            if ($createGov && ! empty($validated['gov_entity'])) {
                $govItems = collect($validated['gov_items'] ?? [])
                    ->map(fn ($item) => [
                        'description' => $item['description'] ?? '',
                        'quantity' => (float) ($item['quantity'] ?? 1),
                        'rate' => (float) ($item['rate'] ?? $validated['amount']),
                        'amount' => (float) ($item['quantity'] ?? 1) * (float) ($item['rate'] ?? $validated['amount']),
                    ])
                    ->values()
                    ->all();

                // إذا لم تُحدَّد أصناف، أنشئ صنفاً واحداً من بيانات المصروف تلقائياً
                if (empty($govItems)) {
                    $govItems = [[
                        'description' => $validated['description'],
                        'quantity' => 1,
                        'rate' => (float) $validated['amount'],
                        'amount' => (float) $validated['amount'],
                    ]];
                }

                $govSubtotal = array_sum(array_column($govItems, 'amount'));
                $govTaxRate = (float) ($validated['gov_tax_rate'] ?? 0);
                $govTaxAmount = round($govSubtotal * ($govTaxRate / 100), 2);
                $govTotal = $govSubtotal + $govTaxAmount;

                $govInvoice = new \App\Models\Finance\GovernmentInvoice([
                    'government_entity' => $validated['gov_entity'],
                    'items' => $govItems,
                    'subtotal' => $govSubtotal,
                    'tax_rate' => $govTaxRate,
                    'tax_amount' => $govTaxAmount,
                    'total' => $govTotal,
                    'currency' => $validated['gov_currency'] ?? 'EGP',
                    'status' => $validated['gov_status'] ?? 'draft',
                    'invoice_date' => $validated['gov_invoice_date'] ?? $validated['expense_date'],
                    'due_date' => $validated['gov_due_date'] ?? null,
                    'description' => $validated['gov_description'] ?? $validated['description'],
                    'notes' => $validated['gov_notes'] ?? null,
                    'created_by' => Auth::id(),
                    'custody_id' => $custody->id,
                    'custody_expense_id' => $expense->id,
                    'employee_id' => $custody->employee_id,
                    'source' => 'custody',
                ]);

                if (! empty($validated['gov_invoice_number'])) {
                    $govInvoice->invoice_number = $validated['gov_invoice_number'];
                }
                $govInvoice->save();

                // ربط المصروف بالفاتورة
                $expense->update(['government_invoice_id' => $govInvoice->id]);
            }

            // Upload documents if provided (يدعم ملف واحد أو مصفوفة documents[])
            $documentsArray = [];
            $uploadedFiles = $request->file('documents');
            if ($uploadedFiles) {
                $filesList = is_array($uploadedFiles) ? $uploadedFiles : [$uploadedFiles];
                foreach ($filesList as $file) {
                    if (! $file || ! $file->isValid()) {
                        continue;
                    }
                    $path = $file->store('custody-documents', 'public');

                    CustodyDocument::create([
                        'custody_id' => $custody->id,
                        'custody_expense_id' => $expense->id,
                        'type' => 'invoice',
                        'file_path' => $path,
                        'file_name' => $file->getClientOriginalName(),
                        'mime_type' => $file->getMimeType(),
                        'file_size' => $file->getSize(),
                        'uploaded_by' => Auth::id(),
                    ]);

                    $documentsArray[] = [
                        'path' => $path,
                        'name' => $file->getClientOriginalName(),
                        'mime' => $file->getMimeType(),
                    ];
                }
                if (! empty($documentsArray)) {
                    $expense->update(['documents' => $documentsArray]);
                }
            }

            // Update custody totals
            $custody->updateTotalExpenses();

            DB::commit();

            $successMsg = 'تم إضافة المصروف وهو في انتظار اعتماد الحسابات.';
            if ($createGov && ! empty($validated['gov_entity'])) {
                $successMsg = 'تم إضافة المصروف وإنشاء الفاتورة الحكومية بنجاح.';
            }

            return back()->with('success', $successMsg);
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['error' => 'فشل في إضافة المصروف: '.$e->getMessage()]);
        }
    }

    /**
     * Update a custody expense
     */
    public function updateExpense(Request $request, Custody $custody, CustodyExpense $expense): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);
        $this->authorizeCustodyExpenseRow($user, $custody, $expense);
        if (in_array($custody->status, [Custody::STATUS_CLOSED, Custody::STATUS_SETTLED], true)) {
            return back()->withErrors(['error' => 'لا يمكن تعديل المصروفات بعد إغلاق أو تسوية العهدة.']);
        }
        if ($expense->journal_entry_id) {
            return back()->withErrors(['error' => 'لا يمكن تعديل مصروف معتمد ومرحّل.']);
        }

        $validated = $request->validateForm([
            'type' => 'required|in:fees,expenses',
            'account_id' => ['nullable', 'integer', \App\Models\Finance\ChartOfAccount::existsActiveInFinanceContextRule()],
            'analysis_id' => ['nullable', 'integer', \App\Models\Finance\AccountAnalysis::ruleFor($request->input('account_id'))],
            'cost_center_id' => ['nullable', 'integer', CostCenter::existsRule()],
            'expense_category' => 'required|in:fees,transportation,other',
            'amount' => 'required|numeric|min:0.01',
            'description' => 'required|string|max:1000',
            'expense_date' => 'required|date',
            'notes' => 'nullable|string',
            'payment_method' => 'required|in:cash,bank_transfer,instapay,credit_card,cheque,online,other',
        ]);

        $newTotal = $custody->expenses()->where('status', '!=', 'rejected')->whereKeyNot($expense->id)->sum('amount') + $validated['amount'];
        if ($newTotal > $custody->availableAmount()) {
            return back()->withErrors(['error' => 'المبلغ يتجاوز المبلغ المتبقي في العهدة']);
        }

        // تعديل المرفوض يعيد إرساله للاعتماد
        if ($expense->status === 'rejected') {
            $validated += ['status' => 'pending', 'rejection_reason' => null];
        }

        DB::beginTransaction();
        try {
            $expense->update($validated);
            DB::commit();

            return back()->with('success', 'تم تحديث المصروف بنجاح.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['error' => 'فشل في تحديث المصروف: '.$e->getMessage()]);
        }
    }

    /**
     * Delete a custody expense
     */
    public function destroyExpense(Custody $custody, CustodyExpense $expense): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);
        $this->authorizeCustodyExpenseRow($user, $custody, $expense);
        if (in_array($custody->status, [Custody::STATUS_CLOSED, Custody::STATUS_SETTLED], true)) {
            return back()->withErrors(['error' => 'لا يمكن حذف المصروفات بعد إغلاق أو تسوية العهدة.']);
        }
        if ($expense->journal_entry_id) {
            return back()->withErrors(['error' => 'لا يمكن حذف مصروف معتمد ومرحّل.']);
        }

        DB::beginTransaction();
        try {
            $documents = $expense->documents()->get();
            foreach ($documents as $doc) {
                if ($doc->file_path && Storage::disk('public')->exists($doc->file_path)) {
                    Storage::disk('public')->delete($doc->file_path);
                }
                $doc->delete();
            }

            $expense->delete();

            DB::commit();

            return back()->with('success', 'تم حذف المصروف بنجاح.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['error' => 'فشل في حذف المصروف: '.$e->getMessage()]);
        }
    }

    /** اعتماد مصروف العهدة: هنا فقط يُرحّل القيد ويُخصم من العهدة. */
    public function approveExpense(Custody $custody, CustodyExpense $expense): RedirectResponse
    {
        return $this->reviewExpense($custody, $expense, function (CustodyExpense $row) {
            $journal = app(JournalEntryService::class);
            $entry = $journal->createCustodyExpenseEntry($row);
            $journal->postEntry($entry, Auth::id());
            $row->update(['status' => 'approved', 'approved_by' => Auth::id(), 'approved_at' => now(), 'journal_entry_id' => $entry->id]);

            return 'تم اعتماد المصروف وترحيل قيده.';
        });
    }

    public function rejectExpense(Request $request, Custody $custody, CustodyExpense $expense): RedirectResponse
    {
        $reason = $request->validateForm(['rejection_reason' => 'required|string|max:1000'])['rejection_reason'];

        return $this->reviewExpense($custody, $expense, function (CustodyExpense $row) use ($reason) {
            $row->update(['status' => 'rejected', 'rejection_reason' => $reason, 'approved_by' => Auth::id(), 'approved_at' => now()]);

            return 'تم رفض المصروف.';
        });
    }

    /** إلغاء مصروف معتمد من مصدره: يعكس قيده ويعيده لرصيد العهدة. */
    public function voidExpense(Custody $custody, CustodyExpense $expense): RedirectResponse
    {
        if ($custody->status !== Custody::STATUS_APPROVED) {
            return back()->withErrors(['error' => 'لا يمكن إلغاء مصروف من عهدة غير مفتوحة.']);
        }

        return $this->reviewExpense($custody, $expense, function (CustodyExpense $row) {
            $journal = app(JournalEntryService::class);
            $journal->liveEntries(CustodyExpense::class, $row->id)->each(fn ($entry) => $journal->reversePosted($entry, Auth::id(), 'إلغاء اعتماد مصروف عهدة'));
            $row->update(['status' => 'rejected', 'rejection_reason' => 'أُلغي بعد الاعتماد', 'approved_by' => Auth::id(), 'approved_at' => now(), 'journal_entry_id' => null]);

            return 'تم إلغاء المصروف وعكس قيده.';
        }, from: 'approved');
    }

    private function reviewExpense(Custody $custody, CustodyExpense $expense, \Closure $decide, string $from = 'pending'): RedirectResponse
    {
        $this->authorizeFinanceCustodyApproveOrPlatformAdmin();
        $this->ensureUserCanAccessCustody(Auth::user(), $custody);
        abort_unless((int) $expense->custody_id === (int) $custody->id, 404);

        try {
            $message = DB::transaction(function () use ($expense, $decide, $from) {
                $row = CustodyExpense::whereKey($expense->id)->lockForUpdate()->firstOrFail();

                return $row->status === $from ? $decide($row) : null;
            });
        } catch (\Exception $e) {
            return back()->withErrors(['error' => 'فشل في مراجعة المصروف: '.$e->getMessage()]);
        }
        if (! $message) {
            return back()->withErrors(['error' => 'تمت مراجعة هذا المصروف من قبل.']);
        }
        CustodyService::forgetIndexStatsCache();

        return back()->with('success', $message);
    }

    /**
     * Close custody (عهدة موظف فقط — بدون فواتير عميل أو ربط مشروع)
     */
    public function close(Request $request, Custody $custody): RedirectResponse
    {
        $this->authorizeFinanceCustodyApproveOrPlatformAdmin();
        $this->ensureUserCanAccessCustody(Auth::user(), $custody);
        if (! $custody->canBeClosed()) {
            return back()->withErrors(['error' => 'لا يمكن إغلاق العهدة. يجب أن تكون معتمدة ولها مصروفات.']);
        }

        if ($custody->expenses()->where('status', 'pending')->exists()) {
            return back()->withErrors(['error' => 'توجد مصروفات في انتظار الاعتماد. اعتمدها أو ارفضها أولاً.']);
        }

        DB::beginTransaction();
        try {
            $custody->update(['status' => Custody::STATUS_CLOSED]);

            DB::commit();
            CustodyService::forgetIndexStatsCache();

            return back()->with('success', 'تم إغلاق العهدة.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['error' => 'فشل في إغلاق العهدة: '.$e->getMessage()]);
        }
    }

    /**
     * Settle custody (requires accountant and manager approval)
     */
    public function settle(Request $request, Custody $custody): RedirectResponse
    {
        $this->authorizeFinanceCustodyApproveOrPlatformAdmin();
        $this->ensureUserCanAccessCustody(Auth::user(), $custody);
        $user = Auth::user();

        if ($custody->status !== Custody::STATUS_CLOSED) {
            return back()->withErrors(['error' => 'يجب إغلاق العهدة أولاً قبل التسوية']);
        }

        $validated = $request->validateForm([
            'settlement_notes' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            // التسوية توقيعان من مستخدمين مختلفين
            if (! $custody->settled_by_accountant) {
                $custody->update([
                    'settled_by_accountant' => $user->id,
                    'settlement_notes' => $validated['settlement_notes'] ?? null,
                ]);
            } elseif ((int) $custody->settled_by_accountant === (int) $user->id) {
                DB::rollBack();

                return back()->withErrors(['error' => 'التسوية تحتاج موافقة مستخدم ثانٍ غير صاحب الموافقة الأولى.']);
            } elseif (! $custody->settled_by_manager) {
                $custody->update([
                    'settled_by_manager' => $user->id,
                    'settlement_notes' => $validated['settlement_notes'] ?? $custody->settlement_notes,
                ]);
            }

            // If both approved, mark as settled
            if ($custody->settled_by_accountant && $custody->settled_by_manager) {
                $custody->update([
                    'status' => Custody::STATUS_SETTLED,
                    'settled_at' => now(),
                ]);
                $custody->refresh();

                // ربط بموديول المحاسبة: قيد تسوية العهدة (مصروفات مستهلكة من العهدة)
                $hasSettlementEntry = $custody->journalEntries()
                    ->where('narration', 'قيد تلقائي من تسوية العهدة')
                    ->exists();
                if (! $hasSettlementEntry) {
                    try {
                        $journalService = app(JournalEntryService::class);
                        $entries = [
                            $journalService->createCustodySettlementEntry($custody),
                            $journalService->createCustodyReturnEntry($custody),
                        ];
                        foreach (array_filter($entries) as $entry) {
                            $journalService->postEntry($entry, Auth::id());
                        }
                    } catch (\Throwable $e) {
                        DB::rollBack();

                        return back()->withErrors(['error' => 'فشل في ترحيل قيد التسوية: '.$e->getMessage()]);
                    }
                }
            }

            DB::commit();
            CustodyService::forgetIndexStatsCache();

            return back()->with('success', 'تم تسجيل موافقتك على التسوية.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['error' => 'فشل في تسوية العهدة: '.$e->getMessage()]);
        }
    }

    /**
     * تجديد العهدة (تسجيل في سجل التجديد: متى، بكم، من مين)
     */
    public function renew(Request $request, Custody $custody): RedirectResponse
    {
        $this->authorize('finance.custodies.edit');
        $this->ensureUserCanAccessCustody(Auth::user(), $custody);

        $validated = $request->validateForm([
            'amount_added' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        $amountAdded = max(0, (float) ($validated['amount_added'] ?? 0));

        DB::beginTransaction();
        try {
            $row = Custody::whereKey($custody->id)->lockForUpdate()->firstOrFail();

            if (in_array($row->status, [Custody::STATUS_CLOSED, Custody::STATUS_SETTLED], true)) {
                DB::rollBack();

                return back()->withErrors(['error' => 'لا يمكن تجديد عهدة مغلقة أو مسواة.']);
            }

            CustodyRenewal::create([
                'custody_id' => $row->id,
                'renewed_at' => now(),
                'amount_added' => $amountAdded,
                'renewed_by' => Auth::id(),
                'notes' => $validated['notes'] ?? null,
            ]);

            if ($amountAdded > 0) {
                $row->amount = round((float) $row->amount + $amountAdded, 2);
            }
            $row->renewed_at = now();
            $row->save();

            if ($amountAdded > 0 && $row->status === Custody::STATUS_APPROVED) {
                $journal = app(JournalEntryService::class);
                $journal->postEntry($journal->createFromCustody($row, $amountAdded), Auth::id());
            }

            DB::commit();
            CustodyService::forgetIndexStatsCache();

            $msg = $amountAdded > 0
                ? 'تم تجديد العهدة وزيادة مبلغها بمقدار '.number_format((float) $amountAdded, 2).' ج.م.'
                : 'تم تسجيل تجديد العهدة في السجل.';

            return back()->with('success', $msg);
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['error' => 'فشل في تسجيل التجديد: '.$e->getMessage()]);
        }
    }

    /**
     * ملف العهدة حسب الموظف: قائمة الموظفين مع إجمالي العهد (أعطيت / صرف / متبقي)
     */
    public function employeeCustodyFile(Request $request): InertiaResponse
    {
        $this->authorize('finance.custodies.view');
        $actor = Auth::user();
        abort_unless($actor instanceof User, 403);

        $employeesQuery = User::forCustodyEmployeeRoster()
            ->select('id', 'name', 'email')
            ->withCount(['custodies as custodies_count' => function ($q) {
                $q->whereNotIn('status', [Custody::STATUS_REJECTED]);
            }])
            ->withSum(['custodies as total_custody_amount' => function ($q) {
                $q->whereNotIn('status', [Custody::STATUS_REJECTED]);
            }], 'amount')
            ->withSum(['custodies as total_custody_collected' => function ($q) {
                $q->whereNotIn('status', [Custody::STATUS_REJECTED]);
            }], 'collected_amount')
            ->withSum(['custodies as total_custody_spent' => function ($q) {
                $q->whereNotIn('status', [Custody::STATUS_REJECTED]);
            }], 'total_expenses')
            ->withSum(['custodies as total_custody_remaining' => function ($q) {
                $q->whereNotIn('status', [Custody::STATUS_REJECTED, Custody::STATUS_SETTLED]);
            }], 'remaining_amount')
            ->orderBy('name');
        if ($actor->shouldScopeQueriesToBranch()) {
            $employeesQuery->where('branch_id', (int) $actor->branch_id);
        }
        $employees = $employeesQuery->get()
            ->map(function ($user) {
                $totalGiven = (float) ($user->total_custody_amount ?? 0) + (float) ($user->total_custody_collected ?? 0);
                $totalSpent = (float) ($user->total_custody_spent ?? 0);

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'total_given' => $totalGiven,
                    'total_spent' => $totalSpent,
                    'total_remaining' => (float) ($user->total_custody_remaining ?? 0),
                    'custodies_count' => (int) ($user->custodies_count ?? 0),
                ];
            })
            ->sortByDesc('total_remaining')
            ->values();

        return Inertia::render('Custodies/EmployeeCustodyFile', [
            'employees' => $employees,
            'filters' => $request->only([]),
        ]);
    }

    /**
     * ملف العهدة لموظف واحد: تفصيل كامل (إعطاء، تجديد، مصروفات بنوع ووقت)
     */
    public function employeeCustodyFileShow(Request $request, User $user): InertiaResponse
    {
        $this->authorize('finance.custodies.view');
        $actor = Auth::user();
        abort_unless($actor instanceof User, 403);
        $this->ensureBranchScopedEmployee($actor, (int) $user->id);

        $custodies = Custody::where('employee_id', $user->id)
            ->whereNotIn('status', [Custody::STATUS_REJECTED])
            ->with(['expenses' => function ($q) {
                $q->orderBy('expense_date')->orderBy('created_at');
            }, 'branch:id,name'])
            ->orderByDesc('given_at')
            ->orderByDesc('created_at')
            ->get();

        $totalGiven = $custodies->sum('amount') + $custodies->sum('collected_amount');
        $totalSpent = $custodies->sum('total_expenses');
        $totalRemaining = $custodies->sum(fn ($c) => (float) $c->remaining_amount);

        $custodiesPayload = $custodies->map(function ($c) {
            return [
                'id' => $c->id,
                'code' => $c->code,
                'amount' => (float) $c->amount,
                'collected_amount' => (float) $c->collected_amount,
                'total_expenses' => (float) $c->total_expenses,
                'remaining_amount' => (float) $c->remaining_amount,
                'status' => $c->status,
                'status_label' => $c->status_label,
                'given_at' => $c->given_at?->format('Y-m-d H:i'),
                'renewed_at' => $c->renewed_at?->format('Y-m-d H:i'),
                'branch_id' => $c->branch?->id,
                'branch_name' => $c->branch?->name,
                'expenses' => $c->expenses->map(function ($e) {
                    return [
                        'id' => $e->id,
                        'expense_category' => $e->expense_category ?? 'other',
                        'expense_category_label' => $e->expense_category_label,
                        'type' => $e->type,
                        'type_label' => $e->type_label,
                        'amount' => (float) $e->amount,
                        'description' => $e->description,
                        'expense_date' => $e->expense_date?->format('Y-m-d'),
                        'expense_datetime' => $e->created_at?->format('Y-m-d H:i'),
                        'notes' => $e->notes,
                    ];
                }),
            ];
        });

        return Inertia::render('Custodies/EmployeeCustodyFileShow', [
            'employee' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
            'summary' => [
                'total_given' => $totalGiven,
                'total_spent' => $totalSpent,
                'total_remaining' => $totalRemaining,
                'custodies_count' => $custodies->count(),
            ],
            'custodies' => $custodiesPayload,
        ]);
    }
}
