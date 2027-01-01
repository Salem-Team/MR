<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\Appreciation;
use App\Models\AwardType;
use App\Models\EmployeePerformance;
use App\Models\Leave;
use App\Models\Task;
use App\Models\User;
use App\Notifications\SystemNotification;
use App\Support\Pdf\PdfExportHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class AppreciationController extends Controller
{
    /**
     * أدوار يُسمح بمنحهم تقديرات HR (متسق مع قائمة الموظفين + المديرين العاملين).
     *
     * @return list<string>
     */
    private function hrAppreciationRecipientRoleSlugs(): array
    {
        return ['superadmin', 'admin', 'manager', 'employee', 'staff', 'accountant'];
    }

    /**
     * قائمة موظفين/مدراء نشطين لاختيار المستلم.
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function employeesForAppreciationPicker()
    {
        return User::query()
            ->where('status', 'active')
            ->whereIn('role', $this->hrAppreciationRecipientRoleSlugs())
            ->with(['designation:id,name', 'department:id,name'])
            ->orderBy('name')
            ->get(['id', 'name', 'employee_code', 'designation_id', 'department_id'])
            ->map(static fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'employee_code' => $u->employee_code,
                'designation_name' => $u->designation?->name,
                'department_name' => $u->department?->name,
            ]);
    }

    /**
     * Display appreciation dashboard
     */
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('hr.appreciations.view');
        $user = Auth::user();
        $canViewAll = $user->hasPermission('hr.employees.view') || $user->isSuperAdmin();

        $query = Appreciation::with(['user:id,name,email,phone,employee_code', 'awardType:id,name,icon,color', 'awardedBy:id,name'])
            ->orderByDesc('award_date');

        if (! $canViewAll) {
            $query->where('user_id', $user->id);
        } elseif ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('award_type_id')) {
            $query->where('award_type_id', $request->award_type_id);
        }

        if ($request->filled('year')) {
            $query->whereYear('award_date', $request->year);
        }

        if ($request->filled('month')) {
            $query->whereMonth('award_date', $request->month);
        }

        if ($request->filled('is_public')) {
            $query->where('is_public', $request->boolean('is_public'));
        }

        $appreciations = $query->paginate(15);

        return Inertia::render('HR/Appreciations/Index', [
            'appreciations' => $appreciations,
            'awardTypes' => AwardType::active()->orderBy('name_ar')->orderBy('name')->get(['id', 'name', 'name_ar', 'icon', 'color']),
            'employees' => ! $canViewAll ? [] : $this->employeesForAppreciationPicker(),
            'filters' => $request->only(['user_id', 'award_type_id', 'year', 'month', 'is_public']),
        ]);
    }

    /**
     * Show appreciation creation form
     */
    public function create(): InertiaResponse
    {
        $this->authorize('hr.appreciations.create');

        return Inertia::render('HR/Appreciations/Create', [
            'awardTypes' => AwardType::active()->orderBy('name_ar')->orderBy('name')->get()->map(static fn (AwardType $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'name_ar' => $t->name_ar,
                'display_name' => $t->display_name,
                'icon' => $t->icon,
                'color' => $t->color,
                'default_amount' => $t->default_amount,
                'type' => $t->type,
            ]),
            'employees' => $this->employeesForAppreciationPicker(),
        ]);
    }

    /**
     * Store new appreciation
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $this->authorize('hr.appreciations.create');
        $request->validateForm([
            'user_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(function ($q) {
                    $q->where('status', 'active')
                        ->whereIn('role', $this->hrAppreciationRecipientRoleSlugs());
                }),
            ],
            'award_type_id' => [
                'required',
                'integer',
                Rule::exists('award_types', 'id')->where(fn ($q) => $q->where('is_active', true)),
            ],
            'award_name' => 'required|string|max:255',
            'description' => 'required|string|max:1000',
            'value' => 'nullable|numeric|min:0|max:999999.99',
            'award_date' => 'required|date|before_or_equal:today',
            'achievement' => 'required|string|max:500',
            'notes' => 'nullable|string|max:1000',
            'certificate' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120', // 5MB max
            'is_public' => 'nullable|boolean',
        ], [
            'user_id.exists' => 'الموظف غير صالح أو غير مفعّل أو لا يندرج ضمن قائمة الموظفين.',
            'award_type_id.exists' => 'نوع التقدير غير صالح أو غير مفعّل.',
        ]);

        DB::beginTransaction();
        try {
            $awardType = AwardType::findOrFail($request->award_type_id);

            $appreciationData = $request->only([
                'user_id', 'award_type_id', 'award_name', 'description',
                'value', 'award_date', 'achievement', 'notes',
            ]);
            $appreciationData['is_public'] = $request->boolean('is_public', true);

            // Set default value from award type if not provided
            if (! $request->filled('value') && $awardType->default_amount > 0) {
                $appreciationData['value'] = $awardType->default_amount;
            }

            $appreciationData['awarded_by'] = Auth::id();

            // Handle certificate upload
            if ($request->hasFile('certificate')) {
                $file = $request->file('certificate');
                $path = $file->store('hr/certificates', 'public');
                $appreciationData['certificate_path'] = $path;
            }

            $appreciation = Appreciation::create($appreciationData);
            $appreciation->loadMissing(['user:id,name', 'awardType:id,name,name_ar']);

            // Generate a professional certificate PDF when no file is uploaded.
            if (empty($appreciation->certificate_path)) {
                $generatedCertificatePath = $this->generateCertificatePdf($appreciation);
                if ($generatedCertificatePath !== null) {
                    $appreciation->update(['certificate_path' => $generatedCertificatePath]);
                }
            }

            // Update employee performance metrics for the award month
            $awardDate = \Carbon\Carbon::parse($request->award_date);
            EmployeePerformance::calculateMetrics(
                (int) $request->user_id,
                $awardDate->year,
                $awardDate->month
            );

            // Notify employee that a new appreciation has been granted.
            $recipient = User::find($appreciation->user_id);
            if ($recipient) {
                $awardTypeLabel = $appreciation->awardType?->name_ar ?: $appreciation->awardType?->name ?: 'تقدير';
                $recipient->notify(new SystemNotification(
                    type: 'success',
                    title: 'تم منحك تقديراً جديداً',
                    message: sprintf('حصلت على %s بعنوان: %s', $awardTypeLabel, (string) $appreciation->award_name),
                    actionUrl: route('hr.appreciations.show', $appreciation),
                    actionLabel: 'عرض الشهادة',
                    meta: ['appreciation_id' => $appreciation->id, 'award_type' => $awardTypeLabel],
                    icon: 'tabler-award'
                ));
            }

            DB::commit();

            if ($request->header('X-Inertia')) {
                return redirect()
                    ->route('hr.appreciations.show', $appreciation)
                    ->with('success', 'تم حفظ التقدير بنجاح وإنشاء الشهادة.');
            }

            return response()->json([
                'message' => 'تم إنشاء التقدير بنجاح',
                'appreciation' => $appreciation->load(['user', 'awardType', 'awardedBy']),
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::channel('single')->error('Appreciation store failed', [
                'message' => $e->getMessage(),
                'user_id' => Auth::id(),
            ]);

            if ($request->header('X-Inertia')) {
                return redirect()
                    ->back()
                    ->with('error', 'تعذّر حفظ التقدير. حاول مرة أخرى أو راجع السجلات.');
            }

            return response()->json(['message' => 'تعذّر حفظ التقدير'], 500);
        }
    }

    /**
     * Display specific appreciation
     */
    public function show(Appreciation $appreciation): InertiaResponse
    {
        $user = Auth::user();
        $canViewAll = $user->hasPermission('hr.employees.view') || $user->isSuperAdmin();

        if (! $canViewAll && $appreciation->user_id !== $user->id) {
            abort(403, 'Unauthorized: You can only view your own appreciations.');
        }
        $appreciation->load(['user', 'awardType', 'awardedBy']);

        return Inertia::render('HR/Appreciations/Show', [
            'appreciation' => $appreciation,
        ]);
    }

    /**
     * Show appreciation edit form
     */
    public function edit(Appreciation $appreciation): InertiaResponse
    {
        $this->authorize('hr.appreciations.edit');
        $appreciation->load(['user', 'awardType']);

        return Inertia::render('HR/Appreciations/Edit', [
            'appreciation' => $appreciation,
            'awardTypes' => AwardType::active()->get(),
            'employees' => $this->employeesForAppreciationPicker(),
        ]);
    }

    /**
     * ملخص سريع للموظف من بيانات النظام (تقديرات، مهام، أداء الشهر) لدعم قرار المنح.
     */
    public function employeeContext(Request $request): JsonResponse
    {
        $this->authorize('hr.appreciations.create');
        $validated = $request->validateForm([
            'user_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(function ($q) {
                    $q->where('status', 'active')
                        ->whereIn('role', $this->hrAppreciationRecipientRoleSlugs());
                }),
            ],
        ]);

        $userId = (int) $validated['user_id'];
        $year = now()->year;
        $month = now()->month;

        $ytdQuery = Appreciation::query()->where('user_id', $userId)->whereYear('award_date', $year);

        $last = Appreciation::query()
            ->where('user_id', $userId)
            ->orderByDesc('award_date')
            ->orderByDesc('id')
            ->first(['award_date', 'award_name', 'value']);

        $tasksCompletedYtd = Task::query()
            ->where('assigned_to', $userId)
            ->whereNotNull('completed_at')
            ->whereYear('completed_at', $year)
            ->count();

        $tasksOpen = Task::query()
            ->where('assigned_to', $userId)
            ->whereNull('completed_at')
            ->count();

        $leaveDaysYtd = (float) Leave::query()
            ->where('user_id', $userId)
            ->where('status', 'approved')
            ->whereYear('start_date', $year)
            ->sum('total_days');

        $performance = EmployeePerformance::query()
            ->where('user_id', $userId)
            ->forPeriod($year, $month)
            ->first(['performance_score', 'attendance_percentage', 'total_appreciations', 'late_count', 'leave_days']);

        return response()->json([
            'success' => true,
            'data' => [
                'appreciations_ytd_count' => (clone $ytdQuery)->count(),
                'appreciations_ytd_value' => (float) (clone $ytdQuery)->sum('value'),
                'last_appreciation' => $last ? [
                    'award_date' => $last->award_date?->format('Y-m-d'),
                    'award_name' => $last->award_name,
                    'value' => $last->value,
                ] : null,
                'tasks_completed_ytd' => $tasksCompletedYtd,
                'tasks_open' => $tasksOpen,
                'leave_days_ytd' => $leaveDaysYtd,
                'performance_current_month' => $performance ? [
                    'performance_score' => (float) $performance->performance_score,
                    'attendance_percentage' => (int) $performance->attendance_percentage,
                    'total_appreciations' => (int) $performance->total_appreciations,
                    'late_count' => (int) $performance->late_count,
                    'leave_days' => (int) $performance->leave_days,
                ] : null,
            ],
        ]);
    }

    /**
     * Update appreciation
     */
    public function update(Request $request, Appreciation $appreciation): JsonResponse
    {
        $this->authorize('hr.appreciations.edit');
        $request->validateForm([
            'award_name' => 'required|string|max:255',
            'description' => 'required|string|max:1000',
            'value' => 'nullable|numeric|min:0|max:999999.99',
            'award_date' => 'required|date|before_or_equal:today',
            'achievement' => 'required|string|max:500',
            'notes' => 'nullable|string|max:1000',
            'certificate' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'is_public' => 'boolean',
        ]);

        DB::beginTransaction();
        try {
            $updateData = $request->only([
                'award_name', 'description', 'value', 'award_date',
                'achievement', 'notes', 'is_public',
            ]);

            // Handle certificate upload
            if ($request->hasFile('certificate')) {
                // Delete old certificate if exists
                if ($appreciation->certificate_path) {
                    Storage::disk('public')->delete($appreciation->certificate_path);
                }

                $file = $request->file('certificate');
                $path = $file->store('hr/certificates', 'public');
                $updateData['certificate_path'] = $path;
            }

            $appreciation->update($updateData);

            // Recalculate performance metrics if award date changed
            $awardDate = \Carbon\Carbon::parse($request->award_date);
            EmployeePerformance::calculateMetrics(
                $appreciation->user_id,
                $awardDate->year,
                $awardDate->month
            );

            DB::commit();

            return response()->json([
                'message' => 'Appreciation updated successfully',
                'appreciation' => $appreciation->fresh(['user', 'awardType', 'awardedBy']),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json(['error' => 'Failed to update appreciation'], 500);
        }
    }

    /**
     * Delete appreciation
     */
    public function destroy(Appreciation $appreciation): JsonResponse
    {
        $this->authorize('hr.appreciations.edit');
        DB::beginTransaction();
        try {
            // Delete certificate file if exists
            if ($appreciation->certificate_path) {
                Storage::disk('public')->delete($appreciation->certificate_path);
            }

            $userId = $appreciation->user_id;
            $awardDate = $appreciation->award_date;

            $appreciation->delete();

            // Recalculate performance metrics
            EmployeePerformance::calculateMetrics(
                $userId,
                $awardDate->year,
                $awardDate->month
            );

            DB::commit();

            return response()->json([
                'message' => 'Appreciation deleted successfully',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json(['error' => 'Failed to delete appreciation'], 500);
        }
    }

    /**
     * Display public appreciation board
     */
    public function board(Request $request): InertiaResponse
    {
        $query = Appreciation::public()
            ->with(['user:id,name,employee_code', 'awardType:id,name,icon,color', 'awardedBy:id,name'])
            ->orderByDesc('award_date');

        // Apply filters
        if ($request->filled('award_type_id')) {
            $query->where('award_type_id', $request->award_type_id);
        }

        if ($request->filled('year')) {
            $query->whereYear('award_date', $request->year);
        }

        $appreciations = $query->paginate(12);

        return Inertia::render('HR/Appreciations/Board', [
            'appreciations' => $appreciations,
            'awardTypes' => AwardType::active()->orderBy('name_ar')->orderBy('name')->get(['id', 'name', 'name_ar', 'icon', 'color']),
            'filters' => $request->only(['award_type_id', 'year']),
        ]);
    }

    /**
     * Get appreciation statistics
     */
    public function statistics(Request $request): JsonResponse
    {
        $this->authorize('hr.appreciations.view');
        $year = $request->get('year', now()->year);
        $userId = $request->get('user_id');

        $query = Appreciation::whereYear('award_date', $year);

        if ($userId) {
            $query->where('user_id', $userId);
        }

        $totalAppreciations = $query->count();
        $totalValue = $query->sum('value');
        $publicAppreciations = (clone $query)->where('is_public', true)->count();
        $withCertificates = (clone $query)->whereNotNull('certificate_path')->count();

        // Monthly distribution
        $monthlyData = (clone $query)
            ->selectRaw('substr(CAST(award_date AS CHAR(10)), 6, 2) as month, COUNT(*) as count, SUM(value) as total_value')
            ->groupBy('month')
            ->orderBy('month')
            ->get();

        $monthlyDistribution = [];
        for ($i = 1; $i <= 12; $i++) {
            $monthData = $monthlyData->firstWhere('month', $i);
            $monthlyDistribution[] = [
                'month' => $i,
                'month_name' => date('F', mktime(0, 0, 0, $i, 1)),
                'count' => $monthData ? $monthData->count : 0,
                'total_value' => $monthData ? $monthData->total_value : 0,
            ];
        }

        // Award type distribution
        $awardTypeData = (clone $query)
            ->select('award_type_id')
            ->selectRaw('COUNT(*) as count, SUM(value) as total_value')
            ->with('awardType:id,name,icon,color')
            ->groupBy('award_type_id')
            ->orderByDesc('count')
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'year' => $year,
                'total_appreciations' => $totalAppreciations,
                'total_value' => $totalValue,
                'public_appreciations' => $publicAppreciations,
                'with_certificates' => $withCertificates,
                'monthly_distribution' => $monthlyDistribution,
                'award_type_distribution' => $awardTypeData,
            ],
        ]);
    }

    /**
     * Get performance tracking data
     */
    public function performance(Request $request): JsonResponse
    {
        $this->authorize('hr.performance.view');
        $request->validateForm([
            'user_id' => 'nullable|exists:users,id',
            'year' => 'nullable|integer|min:2020|max:2030',
            'month' => 'nullable|integer|min:1|max:12',
        ]);

        $year = $request->get('year', now()->year);
        $month = $request->get('month', now()->month);
        $userId = $request->get('user_id');

        if ($userId) {
            // Individual performance
            $performance = EmployeePerformance::where('user_id', $userId)
                ->forPeriod($year, $month)
                ->with('user:id,name,employee_code')
                ->first();

            if (! $performance) {
                // Calculate metrics if not exists
                $performance = EmployeePerformance::calculateMetrics($userId, $year, $month);
                $performance->load('user:id,name,employee_code');
            }

            $trend = EmployeePerformance::getPerformanceTrend($userId, 6);

            return response()->json([
                'success' => true,
                'data' => [
                    'performance' => $performance->getPerformanceSummary(),
                    'trend' => $trend,
                ],
            ]);
        } else {
            // Department/company-wide performance
            $performances = EmployeePerformance::forPeriod($year, $month)
                ->with('user:id,name,employee_code,department_id')
                ->get();

            $summary = [
                'total_employees' => $performances->count(),
                'average_score' => $performances->avg('performance_score'),
                'average_attendance' => $performances->avg('attendance_percentage'),
                'total_appreciations' => $performances->sum('total_appreciations'),
                'top_performers' => $performances->sortByDesc('performance_score')
                    ->take(5)
                    ->map(function ($p) {
                        return $p->getPerformanceSummary();
                    })
                    ->values(),
            ];

            return response()->json([
                'success' => true,
                'data' => $summary,
            ]);
        }
    }

    /**
     * Download certificate
     */
    public function downloadCertificate(Appreciation $appreciation)
    {
        $user = Auth::user();
        $canViewAll = $user->hasPermission('hr.employees.view') || $user->isSuperAdmin();

        if (! $canViewAll && $appreciation->user_id !== $user->id) {
            abort(403, 'Unauthorized: You can only download your own certificates.');
        }
        if (! $appreciation->certificate_path || ! Storage::disk('public')->exists($appreciation->certificate_path)) {
            abort(404, 'Certificate not found');
        }

        $fileName = branding()->exportFilename(
            'certificate_'.$appreciation->user->employee_code.'_'.$appreciation->id,
            pathinfo($appreciation->certificate_path, PATHINFO_EXTENSION) ?: 'pdf'
        );

        return Storage::disk('public')->download($appreciation->certificate_path, $fileName);
    }

    private function generateCertificatePdf(Appreciation $appreciation): ?string
    {
        try {
            $awardTypeLabel = $appreciation->awardType?->name_ar ?: $appreciation->awardType?->name;
            $logoDataUri = PdfExportHelper::logoDataUri();
            $pdf = PdfExportHelper::generatePdf('hr.appreciations.certificate-pdf', [
                'recipient_name' => $appreciation->user?->name,
                'award_name' => $appreciation->award_name,
                'award_type' => $awardTypeLabel,
                'award_date' => optional($appreciation->award_date)->format('Y-m-d'),
                'achievement' => $appreciation->achievement,
                'description' => $appreciation->description,
                'awarded_by' => optional(Auth::user())->name,
                'office_name' => branding()->displayName(),
                'logo_data_uri' => $logoDataUri,
            ], 'a4', 'landscape');

            $safeEmployee = Str::slug((string) ($appreciation->user?->name ?? 'employee')) ?: 'employee';
            $filename = sprintf('hr/certificates/certificate_%d_%s_%s.pdf', $appreciation->id, $safeEmployee, now()->format('YmdHis'));
            Storage::disk('public')->put($filename, $pdf->output());

            return $filename;
        } catch (\Throwable $e) {
            Log::warning('Appreciation certificate generation failed', [
                'appreciation_id' => $appreciation->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Get top performers
     */
    public function topPerformers(Request $request): JsonResponse
    {
        $this->authorize('hr.performance.view');
        $year = $request->get('year', now()->year);
        $limit = $request->get('limit', 10);

        $topPerformers = Appreciation::getTopPerformers($year, $limit);

        return response()->json([
            'success' => true,
            'data' => $topPerformers,
        ]);
    }

    /**
     * Bulk calculate performance metrics
     */
    public function calculatePerformanceMetrics(Request $request): JsonResponse
    {
        $this->authorize('hr.performance.manage');
        $request->validateForm([
            'year' => 'required|integer|min:2020|max:2030',
            'month' => 'required|integer|min:1|max:12',
            'user_ids' => 'nullable|array',
            'user_ids.*' => 'exists:users,id',
        ]);

        $year = $request->year;
        $month = $request->month;
        $userIds = $request->user_ids;

        DB::beginTransaction();
        try {
            if ($userIds) {
                // Calculate for specific users
                foreach ($userIds as $userId) {
                    EmployeePerformance::calculateMetrics($userId, $year, $month);
                }
                $count = count($userIds);
            } else {
                // Calculate for all active employees
                $activeUsers = User::where('status', 'active')->pluck('id');
                foreach ($activeUsers as $userId) {
                    EmployeePerformance::calculateMetrics($userId, $year, $month);
                }
                $count = $activeUsers->count();
            }

            DB::commit();

            return response()->json([
                'message' => "Performance metrics calculated for {$count} employees",
                'period' => $year.'-'.str_pad($month, 2, '0', STR_PAD_LEFT),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json(['error' => 'Failed to calculate performance metrics'], 500);
        }
    }
}
