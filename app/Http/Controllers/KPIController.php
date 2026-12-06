<?php

namespace App\Http\Controllers;

use App\Http\Traits\AuthorizesCrud;
use App\Models\Department;
use App\Models\KPI;
use App\Models\KPIMeasurement;
use App\Models\KPIPeriod;
use App\Models\KPITask;
use App\Models\Project;
use App\Models\Task;
use App\Services\Kpi\KpiUiService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class KPIController extends Controller
{
    use AuthorizesCrud;

    /**
     * @return array<string, mixed>
     */
    protected function kpiBaseValidationRules(Request $request): array
    {
        $lists = KpiUiService::validationLists();
        $ruleTypes = $lists['rule_types'];
        $calcTypes = $lists['calculation_types'];
        $perfDirs = $lists['performance_directions'];
        $hrMetrics = $lists['hr_metrics'];
        $units = $lists['units'];

        return [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'department_id' => 'nullable|exists:departments,id',
            'calculation_type' => ['required', Rule::in($calcTypes)],
            'calculation_rule' => 'nullable|array|required_if:calculation_type,dynamic',
            'calculation_rule.type' => ['required_if:calculation_type,dynamic', 'string', Rule::in($ruleTypes)],
            'calculation_rule.project_id' => 'nullable|exists:projects,id',
            'calculation_rule.performance_direction' => ['nullable', Rule::in($perfDirs)],
            'calculation_rule.metric' => ['nullable', Rule::in($hrMetrics)],
            'calculation_rule.count_incomplete_as_present' => 'nullable|boolean',
            'calculation_rule.invoice_statuses' => 'nullable|array',
            'calculation_rule.invoice_statuses.*' => 'string',
            'calculation_rule.expense_statuses' => 'nullable|array',
            'calculation_rule.expense_statuses.*' => 'string',
            'calculation_rule.status_filter' => 'nullable|array',
            'calculation_rule.status_filter.*' => 'string',
            'target_value' => 'required|numeric|min:0',
            'unit' => ['required', 'string', 'max:50', Rule::in($units)],
            'is_active' => 'boolean',
            'periods' => 'nullable|array',
            'periods.*.name' => 'required_with:periods|string|max:255',
            'periods.*.period_type' => 'nullable|string|max:50',
            'periods.*.start_date' => 'required_with:periods|date',
            'periods.*.end_date' => 'required_with:periods|date',
            'periods.*.target_value' => 'nullable|numeric|min:0',
        ];
    }

    protected function validatePeriodsAfter(Request $request): void
    {
        if (! $request->has('periods') || ! is_array($request->periods)) {
            return;
        }
        $messages = [];
        foreach ($request->periods as $i => $periodData) {
            if (empty($periodData['start_date']) || empty($periodData['end_date'])) {
                continue;
            }
            if (Carbon::parse($periodData['end_date'])->lt(Carbon::parse($periodData['start_date']))) {
                $messages["periods.{$i}.end_date"] = 'تاريخ الانتهاء يجب أن يكون بعد أو يساوي تاريخ البدء';
            }
        }
        if ($messages !== []) {
            throw ValidationException::withMessages($messages);
        }
    }

    /**
     * Display a listing of KPIs
     */
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('kpis.view');

        if ($request->filled('context_start') || $request->filled('context_end')) {
            $request->validateForm([
                'context_start' => 'required|date',
                'context_end' => 'required|date|after_or_equal:context_start',
            ]);
        }

        $contextStart = $request->filled('context_start') ? $request->input('context_start') : null;
        $contextEnd = $request->filled('context_end') ? $request->input('context_end') : null;

        $query = KPI::with(['department', 'creator']);

        if ($request->filled('department_id')) {
            $query->where('department_id', $request->department_id);
        }

        if ($request->filled('project_id')) {
            $query->where('calculation_rule->project_id', (int) $request->project_id);
        }

        if ($request->filled('calculation_type')) {
            $query->where('calculation_type', $request->calculation_type);
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->is_active === '1');
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('department', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%");
                    });
            });
        }

        $sortable = ['name', 'target_value', 'created_at', 'is_active', 'calculation_type'];
        $sort = $request->get('sort', 'created_at');
        $direction = strtolower((string) $request->get('direction', 'desc')) === 'asc' ? 'asc' : 'desc';
        if (! in_array($sort, $sortable, true)) {
            $sort = 'created_at';
        }
        $query->orderBy($sort, $direction);

        $kpis = $query->paginate($this->perPage($request, 15))->withQueryString()
            ->through(function ($kpi) use ($contextStart, $contextEnd) {
                $row = $kpi->computeDashboardRow($contextStart, $contextEnd);

                return [
                    'id' => $kpi->id,
                    'name' => $kpi->name,
                    'description' => $kpi->description,
                    'department' => $kpi->department ? [
                        'id' => $kpi->department->id,
                        'name' => $kpi->department->name,
                    ] : null,
                    'calculation_type' => $kpi->calculation_type,
                    'target_value' => (float) $kpi->target_value,
                    'current_value' => $row['current_value'],
                    'unit' => $kpi->unit,
                    'is_active' => $kpi->is_active,
                    'performance_status' => $row['performance_status'],
                    'achievement_percent' => $row['achievement_percent'],
                ];
            });

        $pageStatusMix = ['on_track' => 0, 'at_risk' => 0, 'off_track' => 0];
        foreach ($kpis->items() as $row) {
            $st = $row['performance_status'] ?? 'off_track';
            if (isset($pageStatusMix[$st])) {
                $pageStatusMix[$st]++;
            }
        }

        $pageItems = collect($kpis->items());
        $pageInsights = [
            'avg_achievement_percent' => round((float) ($pageItems->avg(fn ($r) => (float) ($r['achievement_percent'] ?? 0)) ?? 0), 1),
            'on_track_count' => $pageItems->where('performance_status', 'on_track')->count(),
            'page_count' => $pageItems->count(),
        ];

        $tenantId = (int) ($request->user()?->tenant_id ?? 0);
        $measurementTrendStart = now()->subDays(30)->toDateString();
        $measurementsByDay = Cache::remember(
            "kpi:index:meas_by_day:{$tenantId}",
            60,
            fn () => KPIMeasurement::query()
                ->where('measured_at', '>=', $measurementTrendStart)
                ->selectRaw('DATE(measured_at) as d, COUNT(*) as c')
                ->groupBy('d')
                ->orderBy('d')
                ->get()
                ->map(fn ($r) => ['date' => $r->d, 'count' => (int) $r->c])
                ->all()
        );

        $stats = Cache::remember("kpi:index:stats:{$tenantId}", 60, fn () => [
            'total' => KPI::count(),
            'active' => KPI::where('is_active', true)->count(),
            'dynamic' => KPI::where('calculation_type', 'dynamic')->count(),
            'manual' => KPI::where('calculation_type', 'manual')->count(),
        ]);

        $departments = Department::active()->select('id', 'name')->orderBy('name')->get();
        $projects = Project::query()
            ->whereNotIn('status', ['cancelled'])
            ->select('id', 'name', 'code')
            ->orderBy('name')
            ->limit(500)
            ->get();

        $can = $this->crudCan($request, [
            'create' => 'kpis.create',
            'edit' => 'kpis.edit',
            'delete' => 'kpis.delete',
        ]);
        $can['manage'] = $request->user()?->can('kpis.manage') ?? false;

        return Inertia::render('KPIs/Index', [
            'kpis' => $kpis,
            'stats' => $stats,
            'departments' => $departments,
            'projects' => $projects,
            'filters' => $request->only([
                'search', 'department_id', 'project_id', 'calculation_type', 'is_active',
                'sort', 'direction', 'context_start', 'context_end',
            ]),
            'pageStatusMix' => $pageStatusMix,
            'pageInsights' => $pageInsights,
            'measurementsByDay' => $measurementsByDay,
            'can' => $can,
            'kpiUi' => KpiUiService::indexPayload(),
        ]);
    }

    /**
     * Show the form for creating a new KPI
     */
    public function create(): InertiaResponse
    {
        $this->authorize('kpis.create');
        $departments = Department::active()->select('id', 'name')->orderBy('name')->get();
        $tasks = Task::with('assignedUser.department')
            ->select('id', 'name', 'status', 'assigned_to')
            ->latest()
            ->limit(100)
            ->get();
        $projects = Project::query()
            ->whereNotIn('status', ['cancelled'])
            ->select('id', 'name', 'code')
            ->orderBy('name')
            ->limit(500)
            ->get();

        return Inertia::render('KPIs/Create', [
            'departments' => $departments,
            'tasks' => $tasks,
            'projects' => $projects,
            'kpiUi' => KpiUiService::formPayload(),
        ]);
    }

    /**
     * Store a newly created KPI
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('kpis.create');
        if ($request->input('calculation_type') === 'manual') {
            $request->merge(['calculation_rule' => null]);
        }
        $validated = $request->validateForm($this->kpiBaseValidationRules($request));
        $this->validatePeriodsAfter($request);

        if ($validated['calculation_type'] === 'manual') {
            $validated['calculation_rule'] = null;
        }

        $validated['created_by'] = auth()->id();
        $periods = $validated['periods'] ?? null;
        unset($validated['periods']);

        $kpi = KPI::create($validated);

        if (is_array($periods)) {
            foreach ($periods as $index => $periodData) {
                KPIPeriod::create([
                    'kpi_id' => $kpi->id,
                    'name' => $periodData['name'] ?? '',
                    'period_type' => $periodData['period_type'] ?? 'month',
                    'start_date' => $periodData['start_date'],
                    'end_date' => $periodData['end_date'],
                    'target_value' => $periodData['target_value'] ?? $kpi->target_value,
                    'order' => $index,
                ]);
            }
        }

        return redirect()
            ->route('kpis.show', $kpi)
            ->with('success', 'تم إنشاء مؤشر الأداء بنجاح');
    }

    /**
     * Display the specified KPI
     */
    public function show(Request $request, KPI $kpi): InertiaResponse
    {
        $this->authorize('kpis.view');
        $kpi->load([
            'department',
            'creator',
            'periods' => function ($q) {
                $q->orderBy('order');
            },
            'measurements' => function ($q) {
                $q->latest('measured_at')->limit(10);
            },
            'kpiTasks.task.assignedUser',
        ]);

        $currentValue = $kpi->getCurrentValue();
        $performanceStatus = $kpi->getPerformanceStatus();

        $periodsData = $kpi->periods->map(function ($period) {
            return [
                'id' => $period->id,
                'name' => $period->name,
                'period_type' => $period->period_type,
                'start_date' => $period->start_date->format('Y-m-d'),
                'end_date' => $period->end_date->format('Y-m-d'),
                'target_value' => (float) $period->target_value,
                'current_value' => $period->getCurrentValue(),
                'performance_percentage' => $period->getPerformancePercentage(),
                'performance_status' => $period->getPerformanceStatus(),
                'order' => $period->order,
            ];
        });

        $measurements = $kpi->measurements()->with('creator')->latest('measured_at')->limit(20)->get()->map(function ($measurement) {
            return [
                'id' => $measurement->id,
                'measured_value' => (float) $measurement->measured_value,
                'measured_at' => $measurement->measured_at->format('Y-m-d'),
                'calculation_method' => $measurement->calculation_method,
                'notes' => $measurement->notes,
                'creator' => $measurement->creator ? [
                    'id' => $measurement->creator->id,
                    'name' => $measurement->creator->name,
                ] : null,
            ];
        });

        $kpiTasks = $kpi->kpiTasks()->with(['task.assignedUser', 'creator'])->get()->map(function ($kpiTask) {
            return [
                'id' => $kpiTask->id,
                'task_id' => $kpiTask->task_id,
                'task_name' => $kpiTask->getRawOriginal('task_name'),
                'task' => $kpiTask->task ? [
                    'id' => $kpiTask->task->id,
                    'name' => $kpiTask->task->name,
                    'status' => $kpiTask->task->status,
                    'assigned_user' => $kpiTask->task->assignedUser ? [
                        'name' => $kpiTask->task->assignedUser->name,
                    ] : null,
                ] : null,
                'is_completed' => $kpiTask->is_completed,
                'completed_at' => $kpiTask->completed_at?->format('Y-m-d'),
                'notes' => $kpiTask->notes,
            ];
        });

        $can = $this->crudCan($request, [
            'create' => 'kpis.create',
            'edit' => 'kpis.edit',
            'delete' => 'kpis.delete',
        ]);
        $can['manage'] = $request->user()?->can('kpis.manage') ?? false;

        return Inertia::render('KPIs/Show', [
            'kpiUi' => KpiUiService::showPayload(),
            'kpi' => [
                'id' => $kpi->id,
                'name' => $kpi->name,
                'description' => $kpi->description,
                'department' => $kpi->department ? [
                    'id' => $kpi->department->id,
                    'name' => $kpi->department->name,
                ] : null,
                'calculation_type' => $kpi->calculation_type,
                'calculation_rule' => $kpi->calculation_rule,
                'target_value' => (float) $kpi->target_value,
                'current_value' => $currentValue,
                'unit' => $kpi->unit,
                'is_active' => $kpi->is_active,
                'performance_status' => $performanceStatus,
                'performance_percentage' => $kpi->getAchievementRatioPercent(),
            ],
            'periods' => $periodsData,
            'measurements' => $measurements,
            'kpiTasks' => $kpiTasks,
            'can' => $can,
        ]);
    }

    /**
     * Show the form for editing the specified KPI
     */
    public function edit(KPI $kpi): InertiaResponse
    {
        $this->authorize('kpis.edit');
        $kpi->load('periods');
        $departments = Department::active()->select('id', 'name')->orderBy('name')->get();
        $tasks = Task::with('assignedUser.department')
            ->select('id', 'name', 'status', 'assigned_to')
            ->latest()
            ->limit(100)
            ->get();
        $projects = Project::query()
            ->whereNotIn('status', ['cancelled'])
            ->select('id', 'name', 'code')
            ->orderBy('name')
            ->limit(500)
            ->get();

        return Inertia::render('KPIs/Edit', [
            'kpi' => [
                'id' => $kpi->id,
                'name' => $kpi->name,
                'description' => $kpi->description,
                'department_id' => $kpi->department_id,
                'calculation_type' => $kpi->calculation_type,
                'calculation_rule' => $kpi->calculation_rule ?? config('kpi.default_calculation_rule', []),
                'target_value' => (float) $kpi->target_value,
                'unit' => $kpi->unit,
                'is_active' => $kpi->is_active,
                'periods' => $kpi->periods->map(function ($period) {
                    return [
                        'id' => $period->id,
                        'name' => $period->name,
                        'period_type' => $period->period_type,
                        'start_date' => $period->start_date->format('Y-m-d'),
                        'end_date' => $period->end_date->format('Y-m-d'),
                        'target_value' => (float) $period->target_value,
                        'order' => $period->order,
                    ];
                }),
            ],
            'departments' => $departments,
            'tasks' => $tasks,
            'projects' => $projects,
            'kpiUi' => KpiUiService::formPayload(),
        ]);
    }

    /**
     * Update the specified KPI
     */
    public function update(Request $request, KPI $kpi): RedirectResponse
    {
        $this->authorize('kpis.edit');
        if ($request->input('calculation_type') === 'manual') {
            $request->merge(['calculation_rule' => null]);
        }
        $validated = $request->validateForm($this->kpiBaseValidationRules($request));
        $this->validatePeriodsAfter($request);

        if ($validated['calculation_type'] === 'manual') {
            $validated['calculation_rule'] = null;
        }

        $periods = $validated['periods'] ?? null;
        unset($validated['periods']);

        $kpi->update($validated);

        if (is_array($periods)) {
            $kpi->periods()->delete();
            foreach ($periods as $index => $periodData) {
                KPIPeriod::create([
                    'kpi_id' => $kpi->id,
                    'name' => $periodData['name'] ?? '',
                    'period_type' => $periodData['period_type'] ?? 'month',
                    'start_date' => $periodData['start_date'],
                    'end_date' => $periodData['end_date'],
                    'target_value' => $periodData['target_value'] ?? $kpi->target_value,
                    'order' => $index,
                ]);
            }
        }

        return redirect()
            ->route('kpis.show', $kpi)
            ->with('success', 'تم تحديث مؤشر الأداء بنجاح');
    }

    /**
     * Remove the specified KPI
     */
    public function destroy(KPI $kpi): RedirectResponse
    {
        $this->authorize('kpis.delete');
        $kpi->delete();

        return redirect()
            ->route('kpis.index')
            ->with('success', 'تم حذف مؤشر الأداء بنجاح');
    }

    /**
     * Record a manual measurement (manual KPIs only).
     */
    public function storeMeasurement(Request $request, KPI $kpi): RedirectResponse
    {
        $this->authorize('kpis.manage');
        if ($kpi->calculation_type !== 'manual') {
            return back()->withErrors(['measured_value' => 'القياس اليدوي متاح فقط للمؤشرات اليدوية']);
        }

        $validated = $request->validateForm([
            'measured_value' => 'required|numeric',
            'measured_at' => 'required|date',
            'notes' => 'nullable|string|max:2000',
            'kpi_period_id' => 'nullable|exists:kpi_periods,id',
        ]);

        if (! empty($validated['kpi_period_id'])) {
            $belongs = $kpi->periods()->whereKey($validated['kpi_period_id'])->exists();
            if (! $belongs) {
                return back()->withErrors(['kpi_period_id' => 'الفترة غير مرتبطة بهذا المؤشر']);
            }
        }

        KPIMeasurement::create([
            'kpi_id' => $kpi->id,
            'kpi_period_id' => $validated['kpi_period_id'] ?? null,
            'measured_value' => $validated['measured_value'],
            'measured_at' => $validated['measured_at'],
            'calculation_method' => 'manual',
            'notes' => $validated['notes'] ?? null,
            'created_by' => auth()->id(),
        ]);

        return back()->with('success', 'تم تسجيل القياس بنجاح');
    }

    /**
     * Delete a manual measurement.
     */
    public function destroyMeasurement(KPI $kpi, KPIMeasurement $measurement): RedirectResponse
    {
        $this->authorize('kpis.manage');
        if ((int) $measurement->kpi_id !== (int) $kpi->id) {
            abort(404);
        }

        $measurement->delete();

        return back()->with('success', 'تم حذف القياس');
    }

    /**
     * Calculate KPI value dynamically
     */
    public function calculate(Request $request, KPI $kpi): RedirectResponse
    {
        $this->authorize('kpis.manage');
        $periodId = $request->get('period_id');

        $value = $kpi->getCurrentValue($periodId);

        if ($kpi->calculation_type === 'dynamic') {
            KPIMeasurement::create([
                'kpi_id' => $kpi->id,
                'kpi_period_id' => $periodId,
                'measured_value' => $value,
                'measured_at' => now(),
                'calculation_method' => 'auto',
                'created_by' => auth()->id(),
            ]);
        }

        return redirect()
            ->route('kpis.show', $kpi)
            ->with('success', 'تم حساب قيمة المؤشر بنجاح');
    }

    /**
     * Update KPI task manually
     */
    public function updateTask(Request $request, KPI $kpi, KPITask $kpiTask): RedirectResponse
    {
        $this->authorize('kpis.manage');
        if ((int) $kpiTask->kpi_id !== (int) $kpi->id) {
            abort(404);
        }

        $validated = $request->validateForm([
            'is_completed' => 'required|boolean',
            'completed_at' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);

        if ($validated['is_completed'] && ! $validated['completed_at']) {
            $validated['completed_at'] = now()->toDateString();
        } elseif (! $validated['is_completed']) {
            $validated['completed_at'] = null;
        }

        $kpiTask->update($validated);

        return back()->with('success', 'تم تحديث حالة المهمة بنجاح');
    }

    /**
     * Add task to KPI manually
     */
    public function addTask(Request $request, KPI $kpi): RedirectResponse
    {
        $this->authorize('kpis.manage');
        $validated = $request->validateForm([
            'task_id' => 'nullable|exists:tasks,id',
            'task_name' => 'nullable|string|max:255',
            'is_completed' => 'boolean',
            'completed_at' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);

        if (! $validated['task_id'] && ! $validated['task_name']) {
            return back()->withErrors(['task_name' => 'يجب تحديد مهمة أو إدخال اسم المهمة']);
        }

        if (($validated['is_completed'] ?? false) && empty($validated['completed_at'])) {
            $validated['completed_at'] = now()->toDateString();
        }

        $validated['kpi_id'] = $kpi->id;
        $validated['created_by'] = auth()->id();

        KPITask::create($validated);

        return back()->with('success', 'تم إضافة المهمة بنجاح');
    }

    /**
     * Remove task from KPI
     */
    public function removeTask(KPI $kpi, KPITask $kpiTask): RedirectResponse
    {
        $this->authorize('kpis.manage');
        if ((int) $kpiTask->kpi_id !== (int) $kpi->id) {
            abort(404);
        }
        $kpiTask->delete();

        return back()->with('success', 'تم حذف المهمة بنجاح');
    }

    /**
     * Get KPI report
     */
    public function report(Request $request, KPI $kpi): InertiaResponse
    {
        $this->authorize('kpis.view');
        $startDate = $request->get('start_date', now()->startOfYear()->format('Y-m-d'));
        $endDate = $request->get('end_date', now()->endOfYear()->format('Y-m-d'));

        $kpi->load([
            'department',
            'periods' => function ($q) use ($startDate, $endDate) {
                $q->inDateRange($startDate, $endDate)->orderBy('order');
            },
            'measurements' => function ($q) use ($startDate, $endDate) {
                $q->whereBetween('measured_at', [$startDate, $endDate])->orderBy('measured_at');
            },
        ]);

        $chartData = $kpi->periods->map(function ($period) {
            return [
                'period' => $period->name,
                'target' => (float) $period->target_value,
                'actual' => $period->getCurrentValue(),
                'percentage' => $period->getPerformancePercentage(),
            ];
        });

        $measurementsSeries = $kpi->measurements->map(fn ($m) => [
            'date' => $m->measured_at->format('Y-m-d'),
            'value' => (float) $m->measured_value,
            'method' => $m->calculation_method,
        ]);

        $statusDistribution = [
            'on_track' => 0,
            'at_risk' => 0,
            'off_track' => 0,
        ];
        foreach ($kpi->periods as $period) {
            $st = $period->getPerformanceStatus();
            if (isset($statusDistribution[$st])) {
                $statusDistribution[$st]++;
            }
        }

        return Inertia::render('KPIs/Report', [
            'kpiUi' => KpiUiService::reportPayload(),
            'kpi' => [
                'id' => $kpi->id,
                'name' => $kpi->name,
                'description' => $kpi->description,
                'department' => $kpi->department ? [
                    'id' => $kpi->department->id,
                    'name' => $kpi->department->name,
                ] : null,
                'calculation_type' => $kpi->calculation_type,
                'target_value' => (float) $kpi->target_value,
                'unit' => $kpi->unit,
            ],
            'chartData' => $chartData,
            'measurementsSeries' => $measurementsSeries,
            'periodStatusDistribution' => $statusDistribution,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
        ]);
    }
}
