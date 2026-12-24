<?php

namespace App\Http\Controllers;

use App\Exports\SimpleTableExport;
use App\Jobs\ExportReportJob;
use App\Services\ComprehensiveReportService;
use App\Support\Exports\CsvExporter;
use App\Support\Exports\ExportUserFeedback;
use App\Support\Queue\ExportHeavyJobConnection;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Maatwebsite\Excel\Facades\Excel;

class ComprehensiveReportController extends Controller
{
    protected ComprehensiveReportService $reportService;

    public function __construct(ComprehensiveReportService $reportService)
    {
        $this->reportService = $reportService;
    }

    /**
     * Display reports index page — حل جذري: أي استثناء يُرجع صفحة خطأ أو توجيه ولا 500.
     */
    public function index(Request $request): InertiaResponse|\Illuminate\Http\RedirectResponse|\Symfony\Component\HttpFoundation\Response
    {
        try {
            $user = auth()->user();
            if (! $user) {
                return redirect()->route('login');
            }
            if ($user->role === 'client') {
                $clientId = $user->resolveLinkedClientId();

                return redirect()->route('finance.reports.client-statement', $clientId ? ['client_id' => $clientId] : []);
            }

            return Inertia::render('Reports/Index');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Reports index failed', ['error' => $e->getMessage()]);
            if ($request->header('X-Inertia')) {
                return Inertia::render('errors/UnifiedErrorPage', [
                    'type' => 'server_unavailable',
                    'message' => 'حدث خطأ في تحميل التقارير.',
                ])->toResponse($request)->setStatusCode(503);
            }

            return redirect()->route('dashboard')->with('error', 'حدث خطأ في تحميل التقارير.');
        }
    }

    /**
     * HR Reports
     */
    public function employeeSummary(Request $request): InertiaResponse
    {
        $this->ensureNoBranchScopeForGlobalReports($request);

        $startDate = $request->has('start_date') && $request->start_date
            ? Carbon::parse($request->start_date)
            : null;
        $endDate = $request->has('end_date') && $request->end_date
            ? Carbon::parse($request->end_date)
            : null;

        $data = $this->reportService->getEmployeeSummary(
            $startDate,
            $endDate,
            $request->get('department_id'),
            $request->get('designation_id')
        );

        $departments = \App\Models\Department::select('id', 'name')->orderBy('name')->get();
        $designations = \App\Models\Designation::select('id', 'name')->orderBy('name')->get();

        return Inertia::render('Reports/HR/EmployeeSummary', [
            'data' => $data,
            'departments' => $departments,
            'designations' => $designations,
            'filters' => $request->only(['start_date', 'end_date', 'department_id', 'designation_id']),
        ]);
    }

    /**
     * تصدير ملخص الموظفين (Excel أو CSV) — نفس فلاتر صفحة التقرير.
     */
    public function employeeSummaryExport(Request $request)
    {
        $this->authorize('reports.view');
        $this->ensureNoBranchScopeForGlobalReports($request);

        $departmentId = $request->filled('department_id') ? (int) $request->get('department_id') : null;
        $designationId = $request->filled('designation_id') ? (int) $request->get('designation_id') : null;
        $startDate = $request->filled('start_date') ? Carbon::parse($request->get('start_date')) : null;
        $endDate = $request->filled('end_date') ? Carbon::parse($request->get('end_date')) : null;

        $data = $this->reportService->getEmployeeSummary($startDate, $endDate, $departmentId, $designationId);
        $employees = $data['employees'] ?? [];

        if (count($employees) === 0) {
            return ExportUserFeedback::redirectBackWithExportFailure($request, __('exports.no_data'), 'لا توجد بيانات');
        }

        $headings = ['ID', 'الاسم', 'البريد', 'القسم', 'المسمى', 'الفرع', 'الحالة', 'نوع التوظيف', 'تاريخ الالتحاق'];
        $rows = [];
        foreach ($employees as $e) {
            $rows[] = [
                $e['id'],
                $e['name'],
                $e['email'],
                $e['department'] ?? '',
                $e['designation'] ?? '',
                $e['branch'] ?? '',
                $e['status'] ?? '',
                $e['employment_type'] ?? '',
                $e['joining_date'] ?? '',
            ];
        }

        $format = strtolower((string) $request->get('format', 'xlsx'));
        $basename = 'employee_summary_'.now()->format('Y-m-d_His');

        if ($format === 'csv') {
            $csv = CsvExporter::build($headings, $rows);

            return CsvExporter::downloadResponse(
                branding()->exportFilename($basename, 'csv'),
                $csv,
                'text/csv; charset=UTF-8'
            );
        }

        return Excel::download(
            new SimpleTableExport($headings, $rows, 'ملخص الموظفين'),
            branding()->exportFilename($basename, 'xlsx')
        );
    }

    public function salaryReport(Request $request): InertiaResponse
    {
        $this->ensureNoBranchScopeForGlobalReports($request);

        $startDate = $request->has('start_date') && $request->start_date
            ? Carbon::parse($request->start_date)
            : null;
        $endDate = $request->has('end_date') && $request->end_date
            ? Carbon::parse($request->end_date)
            : null;

        $data = $this->reportService->getSalaryReport(
            $startDate,
            $endDate,
            $request->get('department_id'),
            $request->get('fiscal_period_id')
        );

        $departments = \App\Models\Department::select('id', 'name')->orderBy('name')->get();
        $periods = \App\Models\Finance\FiscalPeriod::orderBy('fiscal_year', 'desc')
            ->orderBy('period_number', 'desc')
            ->get();

        return Inertia::render('Reports/HR/SalaryReport', [
            'data' => $data,
            'departments' => $departments,
            'periods' => $periods,
            'filters' => $request->only(['start_date', 'end_date', 'department_id', 'fiscal_period_id']),
        ]);
    }

    public function attendanceReport(Request $request): InertiaResponse
    {
        $this->ensureNoBranchScopeForGlobalReports($request);

        $startDate = $request->has('start_date') && $request->start_date
            ? Carbon::parse($request->start_date)
            : Carbon::now()->startOfMonth();
        $endDate = $request->has('end_date') && $request->end_date
            ? Carbon::parse($request->end_date)
            : Carbon::now()->endOfMonth();

        $data = $this->reportService->getAttendanceReport(
            $startDate,
            $endDate,
            $request->get('department_id'),
            $request->get('employee_id')
        );

        $departments = \App\Models\Department::select('id', 'name')->orderBy('name')->get();
        $employees = \App\Models\User::where('role', '!=', 'client')
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return Inertia::render('Reports/HR/AttendanceReport', [
            'data' => $data,
            'departments' => $departments,
            'employees' => $employees,
            'filters' => $request->only(['start_date', 'end_date', 'department_id', 'employee_id']),
        ]);
    }

    public function leaveReport(Request $request): InertiaResponse
    {
        $this->ensureNoBranchScopeForGlobalReports($request);

        $startDate = $request->has('start_date') && $request->start_date
            ? Carbon::parse($request->start_date)
            : null;
        $endDate = $request->has('end_date') && $request->end_date
            ? Carbon::parse($request->end_date)
            : null;

        $data = $this->reportService->getLeaveReport(
            $startDate,
            $endDate,
            $request->get('department_id')
        );

        $departments = \App\Models\Department::select('id', 'name')->orderBy('name')->get();

        return Inertia::render('Reports/HR/LeaveReport', [
            'data' => $data,
            'departments' => $departments,
            'filters' => $request->only(['start_date', 'end_date', 'department_id']),
        ]);
    }

    /**
     * Project Reports
     */
    public function projectPerformance(Request $request): InertiaResponse
    {
        $this->ensureNoBranchScopeForGlobalReports($request);

        $startDate = $request->has('start_date') && $request->start_date
            ? Carbon::parse($request->start_date)
            : null;
        $endDate = $request->has('end_date') && $request->end_date
            ? Carbon::parse($request->end_date)
            : null;

        $data = $this->reportService->getProjectPerformanceReport(
            $startDate,
            $endDate,
            $request->get('client_id')
        );

        $clients = \App\Models\Client::active()->select('id', 'name', 'sort_order')->registryOrdered()->get();

        return Inertia::render('Reports/Projects/ProjectPerformance', [
            'data' => $data,
            'clients' => $clients,
            'filters' => $request->only(['start_date', 'end_date', 'client_id']),
        ]);
    }

    public function taskReport(Request $request): InertiaResponse
    {
        $this->ensureNoBranchScopeForGlobalReports($request);

        $startDate = $request->has('start_date') && $request->start_date
            ? Carbon::parse($request->start_date)
            : null;
        $endDate = $request->has('end_date') && $request->end_date
            ? Carbon::parse($request->end_date)
            : null;

        $data = $this->reportService->getTaskReport(
            $startDate,
            $endDate,
            $request->get('project_id'),
            $request->get('assigned_to')
        );

        $projects = \App\Models\Project::select('id', 'name')->orderBy('name')->get();
        $employees = \App\Models\User::where('role', '!=', 'client')
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return Inertia::render('Reports/Projects/TaskReport', [
            'data' => $data,
            'projects' => $projects,
            'employees' => $employees,
            'filters' => $request->only(['start_date', 'end_date', 'project_id', 'assigned_to']),
        ]);
    }

    /**
     * Inventory Reports
     */
    public function inventorySummary(Request $request): InertiaResponse
    {
        $this->ensureNoBranchScopeForGlobalReports($request);

        $data = $this->reportService->getInventorySummary($request->get('category_id'));

        return Inertia::render('Reports/Inventory/InventorySummary', [
            'data' => $data,
            'filters' => $request->only(['category_id']),
        ]);
    }

    public function assetUtilization(Request $request): InertiaResponse
    {
        $this->ensureNoBranchScopeForGlobalReports($request);

        $data = $this->reportService->getAssetUtilization();

        return Inertia::render('Reports/Inventory/AssetUtilization', [
            'data' => $data,
        ]);
    }

    /**
     * Branch & Custody Reports
     */
    public function branchPerformance(Request $request): InertiaResponse
    {
        $startDate = $request->has('start_date') && $request->start_date
            ? Carbon::parse($request->start_date)
            : null;
        $endDate = $request->has('end_date') && $request->end_date
            ? Carbon::parse($request->end_date)
            : null;

        $scopedBranchId = $this->scopedBranchId($request);
        $data = $this->reportService->getBranchPerformanceReport($startDate, $endDate, $scopedBranchId);

        return Inertia::render('Reports/Branches/BranchPerformance', [
            'data' => $data,
            'filters' => $request->only(['start_date', 'end_date']),
        ]);
    }

    public function custodyReport(Request $request): InertiaResponse
    {
        $startDate = $this->parseOptionalDate($request->input('start_date'));
        $endDate = $this->parseOptionalDate($request->input('end_date'));
        $scopedBranchId = $this->scopedBranchId($request);
        $effectiveBranchId = $scopedBranchId ?? ($request->filled('branch_id') ? (int) $request->get('branch_id') : null);

        $data = $this->reportService->getCustodyReport(
            $startDate,
            $endDate,
            $effectiveBranchId,
            $request->get('employee_id')
        );

        $branchesQuery = \App\Models\Branch::active()->select('id', 'name')->orderBy('name');
        if ($scopedBranchId !== null) {
            $branchesQuery->whereKey($scopedBranchId);
        }
        $branches = $branchesQuery->get();

        $employeesQuery = \App\Models\User::where('role', '!=', 'client')
            ->select('id', 'name')
            ->orderBy('name');
        if ($scopedBranchId !== null) {
            $employeesQuery->where('branch_id', $scopedBranchId);
        }
        $employees = $employeesQuery->get();

        return Inertia::render('Reports/Custodies/CustodyReport', [
            'data' => $data,
            'branches' => $branches,
            'employees' => $employees,
            'filters' => array_merge(
                $request->only(['start_date', 'end_date', 'branch_id', 'employee_id']),
                ['branch_id' => $effectiveBranchId]
            ),
        ]);
    }

    /**
     * Export custody report to Excel (queued to avoid blocking request).
     * Query params: start_date, end_date (Y-m-d), branch_id, employee_id.
     */
    public function custodyReportExport(Request $request)
    {
        $startDate = $this->parseOptionalDate($request->input('start_date'));
        $endDate = $this->parseOptionalDate($request->input('end_date'));
        $scopedBranchId = $this->scopedBranchId($request);
        $effectiveBranchId = $scopedBranchId ?? ($request->filled('branch_id') ? (int) $request->get('branch_id') : null);
        $suffix = ($startDate && $endDate)
            ? '_'.$startDate->format('Y-m-d').'_'.$endDate->format('Y-m-d')
            : '_'.now()->format('Y-m-d');
        $filename = 'custody_report'.$suffix.'.xlsx';

        $pending = ExportReportJob::dispatchAfterResponse(
            'custody_excel',
            [
                'start_date' => $startDate?->format('Y-m-d'),
                'end_date' => $endDate?->format('Y-m-d'),
                'branch_id' => $effectiveBranchId,
                'employee_id' => $request->get('employee_id'),
                'filename' => $filename,
            ],
            (int) auth()->id(),
            'تقرير العهدة',
        );
        if ($conn = ExportHeavyJobConnection::forDispatchAfterResponse()) {
            $pending->onConnection($conn);
        }

        return redirect()->back()->with('success', 'تم بدء تصدير التقرير. سنقوم بإشعارك عند الجاهزية.');
    }

    /**
     * Parse a date string safely; returns null if empty or invalid.
     */
    private function parseOptionalDate(?string $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function scopedBranchId(Request $request): ?int
    {
        $user = $request->user();
        if (! $user || ! $user->shouldScopeQueriesToBranch()) {
            return null;
        }

        return (int) $user->branch_id;
    }

    private function ensureNoBranchScopeForGlobalReports(Request $request): void
    {
        if ($this->scopedBranchId($request) !== null) {
            abort(403, 'هذا التقرير العام غير متاح خارج نطاق فرعك.');
        }
    }

    /**
     * Financial Summary Report
     */
    public function financialSummary(Request $request): InertiaResponse
    {
        $this->ensureNoBranchScopeForGlobalReports($request);

        $startDate = $request->has('start_date') && $request->start_date
            ? Carbon::parse($request->start_date)
            : Carbon::now()->startOfMonth();
        $endDate = $request->has('end_date') && $request->end_date
            ? Carbon::parse($request->end_date)
            : Carbon::now()->endOfMonth();

        $data = $this->reportService->getFinancialSummary($startDate, $endDate);

        return Inertia::render('Reports/Finance/FinancialSummary', [
            'data' => $data,
            'filters' => $request->only(['start_date', 'end_date']),
        ]);
    }

    /**
     * Financial Reports - Delegates to existing finance reports
     */
    public function trialBalance(Request $request)
    {
        $this->ensureNoBranchScopeForGlobalReports($request);

        $filters = $request->only(['period_id', 'start_date', 'end_date']);
        $periodId = $request->get('period_id');
        $startDate = $request->get('start_date') ? Carbon::parse($request->get('start_date')) : null;
        $endDate = $request->get('end_date') ? Carbon::parse($request->get('end_date')) : null;

        $data = $this->reportService->getTrialBalance(\App\Models\Finance\FiscalPeriod::find($periodId), $startDate, $endDate);
        $periods = \App\Models\Finance\FiscalPeriod::orderBy('fiscal_year', 'desc')
            ->orderBy('period_number', 'desc')
            ->get();

        return Inertia::render('Finance/Reports/TrialBalance', [
            'data' => $data,
            'periods' => $periods,
            'filters' => $filters,
        ]);
    }

    public function balanceSheet(Request $request)
    {
        $this->ensureNoBranchScopeForGlobalReports($request);

        $filters = $request->only(['period_id', 'date']);
        $periodId = $request->get('period_id');
        $date = $request->get('date') ? Carbon::parse($request->get('date')) : null;

        $data = $this->reportService->getBalanceSheet(\App\Models\Finance\FiscalPeriod::find($periodId), $date);
        $periods = \App\Models\Finance\FiscalPeriod::orderBy('fiscal_year', 'desc')
            ->orderBy('period_number', 'desc')
            ->get();

        return Inertia::render('Finance/Reports/BalanceSheet', [
            'data' => $data,
            'periods' => $periods,
            'filters' => $filters,
        ]);
    }

    public function incomeStatement(Request $request)
    {
        $this->ensureNoBranchScopeForGlobalReports($request);

        $filters = $request->only(['period_id', 'start_date', 'end_date']);
        $periodId = $request->get('period_id');
        $startDate = $request->get('start_date') ? Carbon::parse($request->get('start_date')) : null;
        $endDate = $request->get('end_date') ? Carbon::parse($request->get('end_date')) : null;

        $data = $this->reportService->getIncomeStatement(\App\Models\Finance\FiscalPeriod::find($periodId), $startDate, $endDate);
        $periods = \App\Models\Finance\FiscalPeriod::orderBy('fiscal_year', 'desc')
            ->orderBy('period_number', 'desc')
            ->get();

        return Inertia::render('Finance/Reports/IncomeStatement', [
            'data' => $data,
            'periods' => $periods,
            'filters' => [
                'period_id' => $periodId ?? '',
                'start_date' => $startDate?->toDateString() ?? '',
                'end_date' => $endDate?->toDateString() ?? '',
            ],
        ]);
    }

    public function cashFlow(Request $request)
    {
        $this->ensureNoBranchScopeForGlobalReports($request);

        $filters = $request->only(['period_id', 'start_date', 'end_date']);
        $periodId = $request->get('period_id');
        $startDate = $request->get('start_date') ? Carbon::parse($request->get('start_date')) : null;
        $endDate = $request->get('end_date') ? Carbon::parse($request->get('end_date')) : null;

        $data = $this->reportService->getCashFlow(\App\Models\Finance\FiscalPeriod::find($periodId), $startDate, $endDate);
        $periods = \App\Models\Finance\FiscalPeriod::orderBy('fiscal_year', 'desc')
            ->orderBy('period_number', 'desc')
            ->get();

        return Inertia::render('Finance/Reports/CashFlow', [
            'data' => $data,
            'periods' => $periods,
            'filters' => $filters,
        ]);
    }

    public function accountsReceivable(Request $request)
    {
        $this->ensureNoBranchScopeForGlobalReports($request);

        $filters = $request->only(['date']);
        $date = $request->get('date') ? Carbon::parse($request->get('date')) : null;

        $data = $this->reportService->getAccountsReceivable($date);

        return Inertia::render('Finance/Reports/AccountsReceivable', [
            'data' => $data,
            'filters' => $filters,
        ]);
    }

    public function accountsPayable(Request $request)
    {
        $this->ensureNoBranchScopeForGlobalReports($request);

        $filters = $request->only(['date']);
        $date = $request->get('date') ? Carbon::parse($request->get('date')) : null;

        $data = $this->reportService->getAccountsPayable($date);

        return Inertia::render('Finance/Reports/AccountsPayable', [
            'data' => $data,
            'filters' => $filters,
        ]);
    }

    public function expenseReport(Request $request)
    {
        $this->ensureNoBranchScopeForGlobalReports($request);

        $filters = $request->only(['period_id', 'start_date', 'end_date', 'project_id', 'department_id']);
        $periodId = $request->get('period_id');
        $startDate = $request->get('start_date') ? Carbon::parse($request->get('start_date')) : null;
        $endDate = $request->get('end_date') ? Carbon::parse($request->get('end_date')) : null;
        $projectId = $request->get('project_id');
        $departmentId = $request->get('department_id');

        $data = $this->reportService->getExpenseReport(\App\Models\Finance\FiscalPeriod::find($periodId), $startDate, $endDate, $projectId, $departmentId);
        $periods = \App\Models\Finance\FiscalPeriod::orderBy('fiscal_year', 'desc')
            ->orderBy('period_number', 'desc')
            ->get();
        $projects = \App\Models\Project::orderBy('name')->get(['id', 'name', 'code']);
        $departments = \App\Models\Department::orderBy('name')->get(['id', 'name']);

        return Inertia::render('Finance/Reports/ExpenseReport', [
            'data' => $data,
            'periods' => $periods,
            'projects' => $projects,
            'departments' => $departments,
            'filters' => $filters,
        ]);
    }

    public function projectProfitability(Request $request)
    {
        $this->ensureNoBranchScopeForGlobalReports($request);

        $filters = $request->only(['period_id', 'start_date', 'end_date', 'project_id']);
        $periodId = $request->get('period_id');
        $startDate = $request->get('start_date') ? Carbon::parse($request->get('start_date')) : null;
        $endDate = $request->get('end_date') ? Carbon::parse($request->get('end_date')) : null;
        $projectId = $request->filled('project_id') ? (int) $request->get('project_id') : null;

        $data = $this->reportService->getProjectProfitability(\App\Models\Finance\FiscalPeriod::find($periodId), $startDate, $endDate, $projectId);
        $periods = \App\Models\Finance\FiscalPeriod::orderBy('fiscal_year', 'desc')
            ->orderBy('period_number', 'desc')
            ->get();
        $projects = \App\Models\Project::query()->select('id', 'name', 'code')->orderBy('name')->get();

        return Inertia::render('Finance/Reports/ProjectProfitability', [
            'data' => $data,
            'periods' => $periods,
            'projects' => $projects,
            'filters' => $filters,
        ]);
    }
}
