<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\EmployeeShift;
use App\Models\PayrollSchema;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use App\Services\HR\PayrollCalculationService;
use App\Services\NotificationService;
use App\Services\JobTitleSync;
use App\Services\Security\RbacEscalationGuard;
use App\Support\Exports\StructuredListExportResponder;
use App\Support\HrTenantScopedCache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class EmployeeController extends Controller
{
    use AuthorizesCrud;

    /**
     * مدير فرع: يرى موظفي فرعه فقط.
     */
    private function assertBranchManagerMayAccessEmployee(Request $request, User $employee): void
    {
        $auth = $request->user();
        if ($auth && $auth->shouldScopeQueriesToBranch()) {
            if ((int) ($employee->branch_id ?? 0) !== (int) $auth->branch_id) {
                abort(403, 'لا يمكنك الوصول إلى موظف خارج فرعك.');
            }
        }
    }

    /**
     * بعد الحذف: إعادة المستخدم لنفس صفحة القائمة (فلاتر + صفحة) لتجربة أسرع وأكثر احترافية.
     */
    private function redirectAfterEmployeeDeleted(Request $request): RedirectResponse
    {
        $success = 'تم حذف الموظف بنجاح';
        $prev = url()->previous();
        if ($prev) {
            $appUrl = rtrim((string) config('app.url'), '/');
            if ($appUrl !== '' && str_starts_with($prev, $appUrl)) {
                $path = parse_url($prev, PHP_URL_PATH);
                $path = $path !== null && $path !== '' ? '/'.ltrim($path, '/') : '';
                if ($path === '/hr/employees') {
                    return redirect()->to($prev)->with('success', $success);
                }
            }
        }

        return redirect()
            ->route('hr.employees.index')
            ->with('success', $success);
    }

    public function index(Request $request): InertiaResponse
    {
        if (config('rbac.audit_employee_routes')) {
            $u = $request->user();
            $slugs = $u ? $u->getPermissionSlugs() : [];
            Log::info('HR EmployeeController@index RBAC audit', [
                'user_id' => $u?->id,
                'authenticated' => $u !== null,
                'role_column' => $u?->role,
                'is_super_admin' => $u?->isSuperAdmin() ?? false,
                'can_hr_employees_view' => $u?->can('hr.employees.view') ?? false,
                'permission_slugs_count' => count($slugs),
                'permission_slugs_sample' => array_slice($slugs, 0, 40),
                'all_permissions_models_count' => $u ? $u->getAllPermissions()->count() : 0,
            ]);
        }

        $this->authorize('hr.employees.view');
        $query = User::whereHrEmployeesRoster()->with(['department', 'designation', 'branch']);

        if ($request->user()?->shouldScopeQueriesToBranch()) {
            $query->where('branch_id', $request->user()->branch_id);
        }

        if ($request->has('search') && $request->get('search') !== '') {
            $search = $request->get('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('employee_code', 'like', "%{$search}%");
            });
        }

        if ($request->has('status') && $request->get('status') !== '') {
            $query->where('status', $request->get('status'));
        }

        if ($request->has('department_id') && $request->get('department_id') !== '') {
            $query->where('department_id', $request->get('department_id'));
        }
        if (($request->user()?->shouldScopeQueriesToBranch() ?? false) === false
            && $request->has('branch_id')
            && $request->get('branch_id') !== '') {
            $query->where('branch_id', (int) $request->get('branch_id'));
        }

        $employees = $query->latest()->paginate($this->perPage($request, 15))->withQueryString();

        try {
            $tid = HrTenantScopedCache::tenantIdFromRequest($request);
            $departments = Cache::remember(
                HrTenantScopedCache::departmentsListKey($tid),
                300,
                fn () => Department::select('id', 'name')->orderBy('name')->get()
            );
        } catch (\Throwable $e) {
            $departments = collect([]);
        }
        try {
            $branchesQuery = Branch::query()
                ->select('id', 'name')
                ->where('is_active', true)
                ->orderBy('name');
            if ($request->user()?->shouldScopeQueriesToBranch()) {
                $branchesQuery->where('id', $request->user()->branch_id);
            }
            $branches = $branchesQuery->get();
        } catch (\Throwable $e) {
            $branches = collect([]);
        }

        $can = $this->crudCan($request, [
            'create' => 'hr.employees.create',
            'edit' => 'hr.employees.edit',
            'delete' => 'hr.employees.delete',
        ]);

        return Inertia::render('HR/Employees/Index', [
            'employees' => $employees,
            'departments' => $departments,
            'branches' => $branches,
            'filters' => $request->only(['search', 'status', 'department_id', 'branch_id']),
            'can' => $can,
        ]);
    }

    public function export(Request $request)
    {
        $this->authorize('hr.employees.export');

        return StructuredListExportResponder::respond(
            $request,
            'employees',
            ['search', 'status', 'department_id', 'branch_id'],
            'تقرير الموظفين',
            'جاري إعداد تقرير الموظفين PDF؛ ستتلقى إشعاراً عند الانتهاء مع رابط التحميل.',
        );
    }

    public function create(Request $request): InertiaResponse
    {
        $this->authorize('hr.employees.create');
        $roles = Role::where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'name_ar', 'slug']);
        $permissions = Permission::where('is_active', true)
            ->inSubscription()
            ->orderBy('module')
            ->orderBy('name')
            ->get(['id', 'name', 'name_ar', 'slug', 'module']);
        $branches = Branch::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']);
        $tid = HrTenantScopedCache::tenantIdFromRequest();
        $departments = Cache::remember(
            HrTenantScopedCache::departmentsListKey($tid),
            300,
            fn () => Department::select('id', 'name')->orderBy('name')->get()
        );
        $designations = Cache::remember(
            HrTenantScopedCache::designationsListKey($tid),
            300,
            fn () => Designation::select('id', 'name', 'name_ar')->orderBy('name')->get()
        );
        $payrollSchemas = PayrollSchema::query()
            ->orderByDesc('is_default')
            ->orderBy('name_ar')
            ->orderBy('name')
            ->get(['id', 'name', 'name_ar', 'is_default']);
        $user = request()->user();
        $canListShifts = $user->can('hr.shifts.view')
            || $user->can('hr.employees.create');
        $shifts = $canListShifts
            ? Shift::query()->active()->orderBy('name_ar')->orderBy('name')->get([
                'id', 'name', 'name_ar', 'start_time', 'end_time', 'shift_type', 'working_days',
            ])
            : collect();

        // تعيين متقدم كموظف: الرابط يحمل رقمه فقط، والبيانات تُقرأ هنا
        $applicant = $request->query('applicant') && $user->can('hr.recruitment.view')
            ? \App\Models\JobApplicant::find((int) $request->query('applicant'))
            : null;

        return Inertia::render('HR/Employees/Create', [
            'prefill' => $applicant ? [
                ...$applicant->only(['name', 'phone', 'email', 'experience_years', 'marital_status', 'gender']),
                'date_of_birth' => $applicant->date_of_birth?->toDateString(),
            ] : null,
            'departments' => $departments,
            'designations' => $designations,
            'branches' => $branches,
            'roles' => $roles,
            'permissions' => $permissions,
            'payrollSchemas' => $payrollSchemas,
            'shifts' => $shifts,
            'canEditSalary' => auth()->user()->canEditSalaries(),
            'managers' => $this->managerOptions(null),
            'costCenters' => \App\Models\Finance\CostCenter::options(),
            'workSites' => \App\Models\WorkSite::orderBy('name')->get(['id', 'name']),
            'medicalPlans' => \App\Models\MedicalInsurancePlan::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('hr.employees.create');
        $validated = $request->validateForm(User::profileRules() + $this->insuranceRules($request) + [
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
            'role' => 'required|exists:roles,slug',
            'department_id' => 'nullable|exists:departments,id',
            'manager_id' => ['nullable', 'integer', $this->managerRule(null)],
            'default_cost_center_id' => ['nullable', \App\Models\Finance\CostCenter::existsRule()],
            'project_cost_basis' => 'sometimes|required|in:hours,days',
            'work_site_id' => ['nullable', \Illuminate\Validation\Rule::exists('work_sites', 'id')->where('tenant_id', $request->user()->tenant_id)],
            'extra_work_site_ids' => 'sometimes|array',
            'extra_work_site_ids.*' => ['integer', 'distinct', \Illuminate\Validation\Rule::exists('work_sites', 'id')->where('tenant_id', $request->user()->tenant_id)],
            'designation_id' => 'nullable|exists:designations,id',
            'branch_id' => 'nullable|exists:branches,id',
            'joining_date' => 'nullable|date',
            'employment_type' => 'nullable|in:full-time,part-time,contract',
            'pay_type' => 'sometimes|required|in:monthly,daily,hourly',
            'salary' => $this->payRateRules($request),
            'status' => 'required|in:active,inactive,suspended,on_leave,terminated',
            'address' => 'nullable|string',
            'emergency_contact_name' => 'nullable|string|max:255',
            'emergency_contact_phone' => 'nullable|string|max:20',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|exists:permissions,slug',
            'payroll_mode' => 'nullable|in:schema,custom',
            'payroll_schema_id' => 'nullable|exists:payroll_schema,id',
            'payroll_custom_json' => 'nullable|array',
            'shift_id' => $this->shiftRule(),
            'shift_effective_from' => 'nullable|date|required_with:shift_id',
        ]);

        if ($request->user()?->shouldScopeQueriesToBranch()) {
            $validated['branch_id'] = $request->user()->branch_id;
        }

        $validated['portal_password_recoverable'] = (string) $request->input('password');
        $validated['password'] = Hash::make($validated['password']);

        $this->normalizeEmployeePayroll($validated);
        if (! $request->user()->canEditSalaries()) {
            unset($validated['salary'], $validated['pay_type'], $validated['payroll_mode'], $validated['payroll_schema_id'], $validated['payroll_custom_json']);
        }

        $shiftId = isset($validated['shift_id']) ? (int) $validated['shift_id'] : null;
        $shiftEffectiveFrom = $validated['shift_effective_from'] ?? null;
        unset($validated['shift_id'], $validated['shift_effective_from']);

        $directPermissions = $validated['permissions'] ?? null;
        unset($validated['permissions']);

        $extraSiteIds = $validated['extra_work_site_ids'] ?? null;
        unset($validated['extra_work_site_ids']);

        if ($directPermissions !== null) {
            RbacEscalationGuard::assertCanGrantPermissionSlugs($request->user(), array_values($directPermissions));
        }

        $roleModel = Role::where('slug', $validated['role'])->first();
        if ($roleModel) {
            RbacEscalationGuard::assertCanAssignRole($request->user(), $roleModel);
        }
        $this->assertCanAssignDesignation($request, $validated);

        $user = DB::transaction(function () use ($validated, $directPermissions, $shiftId, $shiftEffectiveFrom, $extraSiteIds) {
            $user = User::createTrusted($validated);
            $this->syncExtraWorkSites($user, $extraSiteIds);
            $role = Role::where('slug', $validated['role'])->first();
            if ($role) {
                $this->syncEmployeeRole($user, $role, ! empty($validated['designation_id']));
            }
            if ($directPermissions !== null) {
                $user->forceFill(['permissions' => array_values($directPermissions)])->save();
                $user->clearPermissionSlugsCache();
            }
            if (in_array((string) $validated['role'], ['employee', 'client'], true) && ! $user->hasPermission('dashboard.view')) {
                $user->ensureDirectPermission('dashboard.view');
            }
            if ($shiftId !== null) {
                $from = $shiftEffectiveFrom ?? $user->joining_date?->toDateString() ?? now()->toDateString();
                $this->syncEmployeeShiftAssignment($user, $shiftId, $from);
            }

            return $user;
        });

        // Notify the new user that their account was created
        \App\Services\NotificationService::info(
            $user,
            'تم إنشاء حسابك',
            'تم إنشاء حسابك في النظام. يمكنك تسجيل الدخول باستخدام البريد الإلكتروني وكلمة المرور.',
            route('dashboard'),
            'لوحة التحكم',
            \App\Enums\NotificationPriority::NORMAL->value
        );
        // Notify users with HR view permission that a new employee was added
        \App\Services\NotificationService::notifyUsersWithPermission(
            'hr.employees.view',
            'activity',
            'موظف جديد',
            $user->name.' – تمت إضافته إلى الموظفين',
            route('hr.employees.show', $user),
            'عرض الملف',
            null,
            auth()->id()
        );

        return redirect()
            ->route('hr.employees.index')
            ->with('success', 'تم إنشاء الموظف بنجاح');
    }

    public function show(Request $request, User $employee): InertiaResponse
    {
        $this->authorize('hr.employees.view');
        $this->assertBranchManagerMayAccessEmployee($request, $employee);
        $canViewSalary = $request->user()->canSeeSalaryOf($employee);
        $employee->load(['department', 'designation', 'leaves', 'attendances', 'roles']);
        if ($canViewSalary) {
            $employee->load('salaries')->makeVisible(['salary', 'payroll_custom_json', 'social_insurable_wage']);
        }
        $now = now();
        $year = (int) $now->year;
        $month = (int) $now->month;

        $payrollService = app(PayrollCalculationService::class);
        $payrollPreview = $canViewSalary ? $payrollService->calculateForUser($employee->id, $year, $month) : null;
        $schemaConfig = $payrollService->resolveConfigForUser($employee);

        $graceMinutes = (bool) ($schemaConfig['late_strict_mode'] ?? false)
            ? 0
            : max(0, (int) ($schemaConfig['late_grace_minutes'] ?? 0));

        $lateMovements = Attendance::query()
            ->where('user_id', $employee->id)
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->where('is_late', true)
            ->orderByDesc('date')
            ->limit(12)
            ->get()
            ->map(function (Attendance $row) use ($graceMinutes, $schemaConfig, $canViewSalary) {
                $lateMinutes = max(0, (int) ($row->late_minutes ?? 0));
                $effectiveLate = max(0, $lateMinutes - $graceMinutes);
                $deductionType = (string) ($schemaConfig['late_deduction_type'] ?? 'per_occurrence');
                $deductionValue = (float) ($schemaConfig['late_deduction_value'] ?? 0);
                $deductionAmount = $effectiveLate <= 0
                    ? 0
                    : ($deductionType === 'per_minute' ? round($effectiveLate * $deductionValue, 2) : round($deductionValue, 2));

                return [
                    'id' => $row->id,
                    'date' => $row->date?->format('Y-m-d'),
                    'check_in' => $row->check_in ? system_time_12(\Carbon\Carbon::parse($row->check_in)) : null,
                    'late_minutes' => $lateMinutes,
                    'effective_late_minutes' => $effectiveLate,
                    'grace_applied_minutes' => max(0, $lateMinutes - $effectiveLate),
                    'deduction_amount' => $canViewSalary ? $deductionAmount : null,
                ];
            })
            ->values();

        $documents = \App\Models\EmployeeDocument::query()
            ->where('user_id', $employee->id)
            ->with('uploader:id,name')
            ->latest()
            ->get()
            ->map(fn ($doc) => [
                'id' => $doc->id,
                'document_type' => $doc->document_type,
                'type_label' => $doc->type_label,
                'name' => $doc->name,
                'original_filename' => $doc->original_filename,
                'formatted_file_size' => $doc->formatted_file_size,
                'mime_type' => $doc->mime_type,
                'is_image' => $doc->is_image,
                'is_pdf' => $doc->is_pdf,
                'notes' => $doc->notes,
                'uploader_name' => $doc->uploader?->name,
                'created_at' => $doc->created_at?->toISOString(),
            ]);

        return Inertia::render('HR/Employees/Show', [
            'employee' => $employee,
            'insurance' => [
                'plan' => \App\Models\MedicalInsurancePlan::find($employee->medical_plan_id)?->name,
                'shares' => $canViewSalary ? $payrollService->insuranceShares($employee, $now->copy()->endOfMonth()) : null,
            ],
            'documents' => $documents,
            'documentTypes' => \App\Models\EmployeeDocument::TYPES,
            'canManageDocuments' => (bool) $request->user()?->can('hr.employees.edit'),
            'penalties' => \App\Models\Penalty::query()->where('user_id', $employee->id)->with(['user', 'type', 'adjustment', 'creator'])
                ->latest('penalty_date')->latest('id')->get()->map(fn ($p) => $p->toRow($request->user())),
            'canManagePenalties' => $request->user()->can('hr.penalties.manage') && $request->user()->id !== $employee->id,
            // آخر شهر مكتمل: الشهر الجاري لم تكتمل أيامه فنسبة حضوره مضللة
            'performance' => \App\Models\EmployeePerformance::calculateMetrics($employee->id, $now->copy()->subMonthNoOverflow()->year, $now->copy()->subMonthNoOverflow()->month)
                ->only(['year', 'month', 'performance_score', 'attendance_percentage', 'late_count', 'leave_days', 'total_appreciations']),
            'employee_credentials_view' => $this->employeeCredentialsViewPayload($employee),
            'attendanceLateSummary' => [
                'year' => $year,
                'month' => $month,
                'strict_mode' => (bool) ($schemaConfig['late_strict_mode'] ?? false),
                'grace_minutes' => $graceMinutes,
                'late_deduction_type' => (string) ($schemaConfig['late_deduction_type'] ?? 'per_occurrence'),
                'late_deduction_value' => $canViewSalary ? (float) ($schemaConfig['late_deduction_value'] ?? 0) : null,
                'late_movements' => $lateMovements,
                'total_late_minutes' => (int) $lateMovements->sum('late_minutes'),
                'total_effective_late_minutes' => (int) $lateMovements->sum('effective_late_minutes'),
                'total_late_deduction' => $canViewSalary ? (float) $payrollPreview['deduction_late'] : null,
            ],
            'payrollPreview' => $canViewSalary ? array_merge($payrollPreview, [
                'year' => $year,
                'month' => $month,
            ]) : null,
            'canViewSalary' => $canViewSalary,
            'effective_permissions' => $employee->getPermissionSlugs(),
            'canManageAccess' => request()->user()?->can('settings.roles.view') ?? false,
            'canEditAccess' => request()->user()?->can('settings.roles.edit') ?? false,
        ]);
    }

    public function edit(Request $request, User $employee): InertiaResponse
    {
        $this->authorize('hr.employees.edit');
        $this->assertBranchManagerMayAccessEmployee($request, $employee);
        $roles = Role::where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'name_ar', 'slug']);
        $permissions = Permission::where('is_active', true)
            ->inSubscription()
            ->orderBy('module')
            ->orderBy('name')
            ->get(['id', 'name', 'name_ar', 'slug', 'module']);
        $branches = Branch::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']);
        $activeRoleSlugs = Role::where('is_active', true)->pluck('slug')->toArray();
        $roleForEdit = \in_array($employee->role, $activeRoleSlugs, true)
            ? $employee->role
            : ($employee->roles()->where('is_active', true)->value('slug') ?? (Role::where('is_active', true)->value('slug') ?: 'employee'));
        $rawPermissions = $employee->permissions;
        $directPermissionSlugs = \is_array($rawPermissions)
            ? array_values(array_filter($rawPermissions, fn ($p) => \is_string($p) && $p !== '' && ! str_starts_with($p, '!')))
            : [];
        $canViewSalary = $request->user()->canSeeSalaryOf($employee);
        if ($canViewSalary) {
            $employee->makeVisible(['salary', 'payroll_custom_json', 'social_insurable_wage']);
        }
        $employeeForView = array_merge($employee->toArray(), [
            'date_of_birth' => $employee->date_of_birth?->toDateString(),
            'role' => $roleForEdit,
            'permissions' => $directPermissionSlugs,
        ]);
        $tid = HrTenantScopedCache::tenantIdFromRequest(request());
        $departments = Cache::remember(
            HrTenantScopedCache::departmentsListKey($tid),
            300,
            fn () => Department::select('id', 'name')->orderBy('name')->get()
        );
        $designations = Cache::remember(
            HrTenantScopedCache::designationsListKey($tid),
            300,
            fn () => Designation::select('id', 'name', 'name_ar')->orderBy('name')->get()
        );
        $payrollSchemas = PayrollSchema::query()
            ->orderByDesc('is_default')
            ->orderBy('name_ar')
            ->orderBy('name')
            ->get(['id', 'name', 'name_ar', 'is_default']);
        $canListShifts = request()->user()->can('hr.shifts.view')
            || request()->user()->can('hr.employees.edit');
        $shifts = $canListShifts
            ? Shift::query()->active()->orderBy('name_ar')->orderBy('name')->get([
                'id', 'name', 'name_ar', 'start_time', 'end_time', 'shift_type', 'working_days',
            ])
            : collect();
        $currentShiftRow = $employee->shifts()
            ->wherePivot('is_active', true)
            ->orderByPivot('effective_from', 'desc')
            ->first();
        $employeeForView['extra_work_site_ids'] = $employee->extraWorkSites()->pluck('work_sites.id');
        $employeeForView['shift_id'] = $currentShiftRow?->id;
        $employeeForView['shift_effective_from'] = $currentShiftRow?->pivot?->effective_from
            ? \Carbon\Carbon::parse($currentShiftRow->pivot->effective_from)->toDateString()
            : null;

        return Inertia::render('HR/Employees/Edit', [
            'employee' => $employeeForView,
            'canEditSalary' => $request->user()->canEditSalaries(),
            'managers' => $this->managerOptions($employee),
            'departments' => $departments,
            'designations' => $designations,
            'branches' => $branches,
            'roles' => $roles,
            'permissions' => $permissions,
            'payrollSchemas' => $payrollSchemas,
            'shifts' => $shifts,
            'costCenters' => \App\Models\Finance\CostCenter::options([$employee->default_cost_center_id]),
            'workSites' => \App\Models\WorkSite::orderBy('name')->get(['id', 'name']),
            'medicalPlans' => \App\Models\MedicalInsurancePlan::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** null = الطلب لم يرسل الحقل فيبقى كما هو؛ والأساسي لا يُكرَّر في الإضافية. */
    private function syncExtraWorkSites(User $employee, ?array $ids): void
    {
        if ($ids !== null) {
            $employee->extraWorkSites()->sync(array_diff($ids, [$employee->work_site_id]));
        }
    }

    private function managerOptions(?User $employee)
    {
        return User::query()
            ->where('tenant_id', $employee?->tenant_id ?? auth()->user()->tenant_id)
            ->where('status', 'active')
            ->when($employee, fn ($q) => $q->whereKeyNot($employee->id))
            ->orderBy('name')
            ->get(['id', 'name', 'employee_code']);
    }

    /** المدير موظف من نفس الشركة، وليس الموظف نفسه ولا أحداً تحت إدارته (منع الحلقة). */
    private function managerRule(?User $employee): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($employee): void {
            $manager = User::query()->where('tenant_id', $employee?->tenant_id ?? auth()->user()->tenant_id)->find($value);
            if (! $manager) {
                $fail('المدير المختار غير موجود');

                return;
            }
            $seen = [];
            for ($node = $manager; $employee && $node && ! isset($seen[$node->id]); $node = $node->manager) {
                if ($node->id === $employee->id) {
                    $fail('لا يمكن أن يكون الموظف مديراً لنفسه أو أحد مرؤوسيه مديراً له');

                    return;
                }
                $seen[$node->id] = true;
            }
        };
    }

    /** كل موظف على وردية، متى وُجدت ورديات فعّالة. */
    private function shiftRule(): string
    {
        return (Shift::query()->active()->exists() ? 'required' : 'nullable').'|exists:shifts,id';
    }

    /** اليومية أو الساعة بلا سعر تعني راتباً صفراً، فالسعر إلزامي لمن يملك تعديله. */
    private function payRateRules(Request $request): string
    {
        return in_array($request->input('pay_type'), ['daily', 'hourly'], true) && $request->user()->canEditSalaries()
            ? 'required|numeric|gt:0'
            : 'nullable|numeric|min:0';
    }

    /** التأمينات تغيّر الصافي مثل الراتب، فلا تُقرأ من طلب من لا يعدّل الرواتب. */
    private function insuranceRules(Request $request): array
    {
        if (! $request->user()->canEditSalaries()) {
            return [];
        }
        $min = (float) \App\Models\ModuleSetting::get('hr.insurance_min_wage');
        $max = (float) \App\Models\ModuleSetting::get('hr.insurance_max_wage');

        return [
            'social_insured' => 'sometimes|boolean',
            'social_insurance_number' => 'nullable|string|max:50',
            'social_insurable_wage' => $request->boolean('social_insured') ? "required|numeric|min:{$min}|max:{$max}" : 'nullable|numeric|min:0',
            'social_insurance_start_date' => 'nullable|date',
            'medical_insured' => 'sometimes|boolean',
            'medical_card_number' => 'nullable|string|max:50',
            'medical_plan_id' => [$request->boolean('medical_insured') ? 'required' : 'nullable',
                \Illuminate\Validation\Rule::exists('medical_insurance_plans', 'id')->where('tenant_id', $request->user()->tenant_id)],
            'medical_insurance_start_date' => 'nullable|date',
        ];
    }

    public function update(Request $request, User $employee): RedirectResponse
    {
        $this->authorize('hr.employees.edit');
        $this->assertBranchManagerMayAccessEmployee($request, $employee);
        $validated = $request->validateForm(User::profileRules() + $this->insuranceRules($request) + [
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,'.$employee->id,
            'password' => 'nullable|string|min:8',
            'role' => 'required|exists:roles,slug',
            'department_id' => 'nullable|exists:departments,id',
            'manager_id' => ['nullable', 'integer', $this->managerRule($employee)],
            'designation_id' => 'nullable|exists:designations,id',
            'branch_id' => 'nullable|exists:branches,id',
            'default_cost_center_id' => ['nullable', \App\Models\Finance\CostCenter::existsRule()],
            'project_cost_basis' => 'sometimes|required|in:hours,days',
            'work_site_id' => ['nullable', \Illuminate\Validation\Rule::exists('work_sites', 'id')->where('tenant_id', $request->user()->tenant_id)],
            'extra_work_site_ids' => 'sometimes|array',
            'extra_work_site_ids.*' => ['integer', 'distinct', \Illuminate\Validation\Rule::exists('work_sites', 'id')->where('tenant_id', $request->user()->tenant_id)],
            'joining_date' => 'nullable|date',
            'employment_type' => 'nullable|in:full-time,part-time,contract',
            'pay_type' => 'sometimes|required|in:monthly,daily,hourly',
            'salary' => $this->payRateRules($request),
            'status' => 'required|in:active,inactive,suspended,on_leave,terminated',
            'address' => 'nullable|string',
            'emergency_contact_name' => 'nullable|string|max:255',
            'emergency_contact_phone' => 'nullable|string|max:20',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|exists:permissions,slug',
            'payroll_mode' => 'nullable|in:schema,custom',
            'payroll_schema_id' => 'nullable|exists:payroll_schema,id',
            'payroll_custom_json' => 'nullable|array',
            'shift_id' => $this->shiftRule(),
            'shift_effective_from' => 'nullable|date|required_with:shift_id',
        ]);

        // هنا لا في managerRule: قواعد الـ closure لا تعمل على null، وتفريغ المدير يلغي مرحلته
        if ($employee->is($request->user()) && ! $request->user()->isSuperAdmin()
            && array_key_exists('manager_id', $validated) && (int) $validated['manager_id'] !== (int) $employee->manager_id) {
            throw \Illuminate\Validation\ValidationException::withMessages(['manager_id' => 'لا يمكنك تغيير مديرك المباشر']);
        }

        if (! empty($validated['password'])) {
            $validated['portal_password_recoverable'] = (string) $request->input('password');
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
        }

        $this->normalizeEmployeePayroll($validated);
        // النموذج لا يستلم الراتب لمن لا يراه، فلا يُكتب من طلبه
        if (! $request->user()->canEditSalaries()) {
            unset($validated['salary'], $validated['pay_type'], $validated['payroll_mode'], $validated['payroll_schema_id'], $validated['payroll_custom_json']);
        }

        $shiftId = isset($validated['shift_id']) ? (int) $validated['shift_id'] : null;
        $shiftEffectiveFrom = $validated['shift_effective_from'] ?? null;
        unset($validated['shift_id'], $validated['shift_effective_from']);

        $directPermissions = $validated['permissions'] ?? null;
        unset($validated['permissions']);

        $extraSiteIds = $validated['extra_work_site_ids'] ?? null;
        unset($validated['extra_work_site_ids']);

        $newRoleModel = Role::where('slug', $validated['role'])->first();
        if ($newRoleModel) {
            RbacEscalationGuard::assertCanAssignRole($request->user(), $newRoleModel);
        }
        $this->assertCanAssignDesignation($request, $validated);
        if ($directPermissions !== null) {
            RbacEscalationGuard::assertCanGrantPermissionSlugs($request->user(), array_values($directPermissions));
        }

        if ($request->user()?->shouldScopeQueriesToBranch()) {
            $validated['branch_id'] = $request->user()->branch_id;
        }

        $previousRole = $employee->role;
        $previousStatus = $employee->status;

        DB::transaction(function () use ($employee, $validated, $directPermissions, $shiftId, $shiftEffectiveFrom, $extraSiteIds) {
            $roleSlug = $validated['role'];
            $designationChanged = array_key_exists('designation_id', $validated)
                && (int) $validated['designation_id'] !== (int) $employee->designation_id;
            $safe = Arr::except($validated, ['role', 'salary']);
            $employee->update($safe);
            $this->syncExtraWorkSites($employee, $extraSiteIds);
            $privileged = ['role' => $roleSlug];
            if (array_key_exists('salary', $validated)) {
                $privileged['salary'] = $validated['salary'];
            }
            $employee->forceFill($privileged)->save();
            $role = Role::where('slug', $validated['role'])->first();
            if ($role) {
                $this->syncEmployeeRole($employee, $role, $designationChanged);
            }
            if ($directPermissions !== null) {
                // The form never shows what is blocked (!slug), so a save keeps it. Only newly picking a permission lifts its block.
                $had = array_filter((array) $employee->permissions, 'is_string');
                $blocked = array_filter($had, fn ($p) => str_starts_with($p, '!') && (\in_array(substr($p, 1), $had, true) || ! \in_array(substr($p, 1), $directPermissions, true)));
                $employee->forceFill(['permissions' => [...array_values($directPermissions), ...array_values($blocked)]])->save();
                $employee->clearPermissionSlugsCache();
            }
            if ($shiftId !== null) {
                $employee->refresh();
                $from = $shiftEffectiveFrom ?? $employee->joining_date?->toDateString() ?? now()->toDateString();
                $this->syncEmployeeShiftAssignment($employee, $shiftId, $from);
            }
        });

        $employee->refresh();
        if ($previousRole !== $employee->role || $previousStatus !== $employee->status) {
            NotificationService::notifyAuditorsImportantActivity(
                'تحديث حساب موظف',
                $employee->name.' — دور: '.$previousRole.' → '.$employee->role.' | الحالة: '.$previousStatus.' → '.$employee->status,
                route('hr.employees.show', $employee),
                'عرض الموظف',
                auth()->id(),
            );
        }

        return redirect()
            ->route('hr.employees.show', $employee)
            ->with('success', 'تم تحديث الموظف بنجاح');
    }

    public function destroy(Request $request, User $employee): RedirectResponse
    {
        $this->authorize('hr.employees.delete');
        $this->assertBranchManagerMayAccessEmployee($request, $employee);

        if ($employee->isPrimaryProtectedSuperadminEmail()) {
            return redirect()
                ->back()
                ->with('error', 'لا يمكن حذف حساب المدير الأساسي للنظام (superadmin@admin.com).');
        }

        $name = $employee->name;
        $email = $employee->email;

        DB::transaction(fn () => $employee->delete());

        NotificationService::notifyAuditorsImportantActivity(
            'حذف موظف',
            'تم حذف الحساب: '.$name.' ('.$email.')',
            route('hr.employees.index'),
            'قائمة الموظفين',
            auth()->id(),
        );

        return $this->redirectAfterEmployeeDeleted($request);
    }

    /**
     * Terminate an employee
     */
    public function terminate(User $employee): RedirectResponse
    {
        $this->authorize('hr.employees.edit');
        $employee->update([
            'status' => 'inactive',
            'termination_date' => now(),
        ]);

        return redirect()
            ->route('hr.employees.show', $employee)
            ->with('success', 'تم إنهاء خدمة الموظف بنجاح');
    }

    /**
     * Reactivate an employee
     */
    public function reactivate(User $employee): RedirectResponse
    {
        $this->authorize('hr.employees.edit');
        $employee->update([
            'status' => 'active',
            'termination_date' => null,
        ]);

        return redirect()
            ->route('hr.employees.show', $employee)
            ->with('success', 'تم إعادة تفعيل الموظف بنجاح');
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function normalizeEmployeePayroll(array &$validated): void
    {
        $svc = app(PayrollCalculationService::class);
        $mode = $validated['payroll_mode'] ?? 'schema';
        if (! in_array($mode, ['schema', 'custom'], true)) {
            $mode = 'schema';
        }
        $validated['payroll_mode'] = $mode;

        if ($mode === 'custom') {
            $validated['payroll_schema_id'] = null;
            $normalized = $svc->normalizeCustomJson($validated['payroll_custom_json'] ?? []);
            $validated['payroll_custom_json'] = $normalized === [] ? null : $normalized;

            return;
        }

        $normalized = $svc->normalizeCustomJson($validated['payroll_custom_json'] ?? []);
        $validated['payroll_custom_json'] = $normalized === [] ? null : $normalized;
    }

    /**
     * بيانات دخول الموظف (إيميل + كلمة مرور قابلة للاسترجاع) لمن يملك الصلاحية الحساسة فقط.
     *
     * @return array{email: string, password: string}|null
     */
    private function employeeCredentialsViewPayload(User $employee): ?array
    {
        if (! request()->user()?->can('hr.employees.copy_credentials')) {
            return null;
        }
        $plain = $employee->portal_password_recoverable;
        if (! is_string($plain) || trim($plain) === '') {
            return null;
        }

        return [
            'email' => (string) $employee->email,
            'password' => $plain,
        ];
    }

    /**
     * ربط وردية الموظف: يُستخدم عند الإنشاء والتعديل.
     * يغلق التعيينات المفتوحة التي تتقاطع مع تاريخ البداية الجديد، ثم ينشئ سجلاً فعّالاً.
     * الحضور والغياب والتأخير والإضافي يعتمدون على User::currentShift() و Attendance.
     */
    private function syncEmployeeShiftAssignment(User $user, int $shiftId, string $effectiveFrom): void
    {
        $from = \Carbon\Carbon::parse($effectiveFrom)->toDateString();
        $dayBefore = \Carbon\Carbon::parse($from)->subDay()->toDateString();

        $already = EmployeeShift::query()
            ->where('user_id', $user->id)
            ->where('shift_id', $shiftId)
            ->whereDate('effective_from', $from)
            ->where('is_active', true)
            ->exists();
        if ($already) {
            return;
        }

        EmployeeShift::query()
            ->where('user_id', $user->id)
            ->whereDate('effective_from', $from)
            ->delete();

        EmployeeShift::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->whereDate('effective_from', '<', $from)
            ->where(function ($q) use ($from) {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from);
            })
            ->update(['effective_to' => $dayBefore, 'updated_at' => now()]);

        $user->shifts()->attach($shiftId, [
            'effective_from' => $from,
            'effective_to' => null,
            'is_active' => true,
        ]);
    }

    /** A job title carries a role, so choosing one is an RBAC grant. */
    private function assertCanAssignDesignation(Request $request, array $validated): void
    {
        $role = JobTitleSync::roleFor($validated['designation_id'] ?? null);
        if ($role) {
            RbacEscalationGuard::assertCanAssignRole($request->user(), $role);
        }
    }

    /** A changed job title wins over the role field; otherwise a chosen job role moves the title. */
    private function syncEmployeeRole(User $user, Role $chosen, bool $designationChanged): void
    {
        $chosenIsJob = JobTitleSync::isJobRole($chosen);
        if ($chosenIsJob && ! $designationChanged) {
            $user->syncRoles([$chosen->id]);

            return;
        }

        $titleRole = JobTitleSync::roleFor($user->designation_id);
        $keep = $titleRole && $user->roles()->where('roles.id', $titleRole->id)->exists() ? [$titleRole->id] : [];
        $user->syncRoles($chosenIsJob ? $keep : [$chosen->id, ...$keep]);
        if ($chosenIsJob) {
            $user->forceFill(['role' => $titleRole?->slug ?? 'employee'])->save();
        }
    }

    /**
     * Import employees from Excel file
     */
    public function import(Request $request): RedirectResponse
    {
        $this->authorize('hr.employees.create');

        $request->validateForm([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        $role = Role::where('slug', 'employee')->first();
        if ($role) {
            RbacEscalationGuard::assertCanAssignRole($request->user(), $role);
        }

        $import = new \App\Imports\EmployeesImport(
            $request->user()->shouldScopeQueriesToBranch() ? $request->user()->branch_id : null
        );
        \Maatwebsite\Excel\Facades\Excel::import($import, $request->file('file'));

        $errors = $import->getErrors();
        $message = 'تم استيراد '.$import->getImportedCount().' موظف';

        if ($errors !== []) {
            return redirect()->back()->with('error', $message.'. لم يتم استيراد '.count($errors).': '
                .implode(' | ', array_slice($errors, 0, 5)));
        }

        return redirect()->back()->with('success', $message.' بنجاح');
    }

    /**
     * Download employees import template
     */
    public function downloadTemplate()
    {
        return app(\App\Http\Controllers\ImportTemplateController::class)->employeesTemplate();
    }
}
