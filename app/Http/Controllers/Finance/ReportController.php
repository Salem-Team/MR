<?php

namespace App\Http\Controllers\Finance;

use App\Exceptions\FinanceReportEmptyExportException;
use App\Http\Controllers\Controller;
use App\Http\Traits\ExportsTable;
use App\Jobs\ExportReportJob;
use App\Models\Client;
use App\Models\Finance\FiscalPeriod;
use App\Services\Finance\FinanceReportFileGenerator;
use App\Services\Finance\ReportService;
use App\Support\FinanceBranch;
use App\Support\Pdf\PdfExportHelper;
use App\Support\Queue\ExportHeavyJobConnection;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ReportController extends Controller
{
    use ExportsTable;

    protected ReportService $reportService;

    public function __construct(ReportService $reportService)
    {
        $this->reportService = $reportService;
    }

    /** التقارير للفرع المختار، أو لفرع المستخدم المقصور عليه. */
    private function reports(): ReportService
    {
        return $this->reportService->forBranch(FinanceBranch::current(request()));
    }

    /** أداء كل فرع بجانب الآخر والمركز المالي المجمع. */
    public function branches(Request $request): InertiaResponse
    {
        [$start, $end] = $this->branchRange($request);

        return Inertia::render('Finance/Reports/Branches', $this->branchPerformance($start, $end) + ['filters' => ['start_date' => $start->toDateString(), 'end_date' => $end->toDateString()]]);
    }

    public function exportBranches(Request $request)
    {
        [$start, $end] = $this->branchRange($request);
        ['rows' => $rows, 'total' => $total] = $this->branchPerformance($start, $end);
        $cells = fn (array $r) => [$r['name'], $r['revenue'], $r['expenses'], $r['net'], $r['cash'], $r['receivable'], $r['payable']];

        return $this->exportTable($request, 'أداء الفروع والمركز المجمع', 'branches', ['الفرع', 'الإيرادات', 'المصروفات', 'صافي الربح', 'النقدية والبنوك', 'مستحق على العملاء', 'مستحق للموردين'],
            [...array_map($cells, $rows), $cells(['name' => 'المجمع'] + $total)], ['من' => $start->toDateString(), 'إلى' => $end->toDateString()]);
    }

    /** المقارنة لكل الفروع دائماً؛ إلا المقصور على فرعه. */
    private function branchPerformance(Carbon $start, Carbon $end): array
    {
        return $this->reportService->forBranch(FinanceBranch::lockedTo(request()->user()))->getBranchPerformance($start, $end);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function branchRange(Request $request): array
    {
        $f = $request->validate(['start_date' => 'nullable|date', 'end_date' => 'nullable|date|after_or_equal:start_date']);

        return [Carbon::parse($f['start_date'] ?? now()->startOfYear()), Carbon::parse($f['end_date'] ?? now())];
    }

    /**
     * Display trial balance report
     */
    public function trialBalance(Request $request): InertiaResponse
    {
        $period = null;
        $startDate = null;
        $endDate = null;

        // Prioritize date range over period_id
        if ($request->has('start_date') && $request->start_date && $request->has('end_date') && $request->end_date) {
            $startDate = Carbon::parse($request->start_date);
            $endDate = Carbon::parse($request->end_date);
        } elseif ($request->has('period_id') && $request->period_id) {
            $period = FiscalPeriod::find($request->period_id);
        } else {
            // Default to current period or current month
            $period = FiscalPeriod::getCurrentPeriod();
            if (! $period) {
                $startDate = Carbon::now()->startOfMonth();
                $endDate = Carbon::now()->endOfMonth();
            }
        }

        $data = $this->reports()->getTrialBalance($period, $startDate, $endDate);
        $periods = FiscalPeriod::getCachedList();

        return Inertia::render('Finance/Reports/TrialBalance', [
            'data' => $data,
            'periods' => $periods,
            'filters' => [
                'period_id' => $period?->id ?? '',
                'start_date' => $startDate?->toDateString() ?? '',
                'end_date' => $endDate?->toDateString() ?? '',
            ],
        ]);
    }

    /**
     * Display general ledger report (per-account)
     */
    public function generalLedger(Request $request): InertiaResponse
    {
        $period = null;
        $startDate = null;
        $endDate = null;
        $accountId = (int) $request->get('account_id', 0);
        $analysisId = (int) $request->get('analysis_id', 0);
        $partyFilters = array_map(fn ($v) => (int) $v ?: null, $request->only(['cost_center_id', 'supplier_id', 'client_id']));

        if ($request->has('start_date') && $request->start_date && $request->has('end_date') && $request->end_date) {
            $startDate = Carbon::parse($request->start_date);
            $endDate = Carbon::parse($request->end_date);
        } elseif ($request->has('period_id') && $request->period_id) {
            $period = FiscalPeriod::find($request->period_id);
        } else {
            $period = FiscalPeriod::getCurrentPeriod();
            if (! $period) {
                $startDate = Carbon::now()->startOfMonth();
                $endDate = Carbon::now()->endOfMonth();
            }
        }

        $data = null;
        if ($accountId > 0) {
            try {
                $data = $this->reports()->getGeneralLedger($accountId, $period, $startDate, $endDate, $analysisId ?: null, $partyFilters);
            } catch (\Throwable $e) {
                // invalid account or missing period
            }
        }

        $periods = FiscalPeriod::getCachedList();
        $accounts = \App\Models\Finance\ChartOfAccount::active()
            ->orderBy('account_code')
            ->get(['id', 'account_code', 'account_name', 'account_type']);

        return Inertia::render('Finance/Reports/GeneralLedger', [
            'data' => $data,
            'periods' => $periods,
            'accounts' => $accounts,
            'analyses' => \App\Models\Finance\AccountAnalysis::options(),
            'costCenters' => \App\Models\Finance\CostCenter::options(),
            'suppliers' => \App\Models\Supplier::orderBy('name')->get(['id', 'name']),
            'clients' => \App\Models\Client::orderBy('name')->get(['id', 'name']),
            'filters' => $partyFilters + [
                'account_id' => $accountId ? (string) $accountId : '',
                'analysis_id' => $analysisId ?: null,
                'period_id' => $period?->id ?? '',
                'start_date' => $startDate?->toDateString() ?? '',
                'end_date' => $endDate?->toDateString() ?? '',
            ],
        ]);
    }

    /**
     * Display balance sheet report
     */
    public function balanceSheet(Request $request): InertiaResponse
    {
        $period = null;
        $date = null;

        // Prioritize date range over period_id
        if ($request->has('start_date') && $request->start_date && $request->has('end_date') && $request->end_date) {
            // Use end_date as the balance sheet date
            $date = Carbon::parse($request->end_date);
        } elseif ($request->has('date') && $request->date) {
            $date = Carbon::parse($request->date);
        } elseif ($request->filled('end_date')) {
            $date = Carbon::parse($request->end_date);
        } elseif ($request->has('period_id') && $request->period_id) {
            $period = FiscalPeriod::find($request->period_id);
        } else {
            // Default to current period or today
            $period = FiscalPeriod::getCurrentPeriod();
            if (! $period) {
                $date = Carbon::now();
            }
        }

        $data = $this->reports()->getBalanceSheet($period, $date);
        $periods = FiscalPeriod::getCachedList();

        return Inertia::render('Finance/Reports/BalanceSheet', [
            'data' => $data,
            'periods' => $periods,
            'filters' => [
                'period_id' => $period?->id ?? '',
                'start_date' => $request->get('start_date', ''),
                'end_date' => $request->get('end_date', $date?->toDateString() ?? Carbon::now()->toDateString()),
                'date' => $date?->toDateString() ?? '',
            ],
        ]);
    }

    /**
     * Display income statement report
     * حل جذري: أي استثناء (فترة، خدمة، قاعدة بيانات) يُعالج ولا يُرجع 500.
     */
    public function incomeStatement(Request $request): InertiaResponse|\Symfony\Component\HttpFoundation\Response
    {
        try {
            $period = null;
            $startDate = null;
            $endDate = null;

            if ($request->has('start_date') && $request->start_date && $request->has('end_date') && $request->end_date) {
                $startDate = Carbon::parse($request->start_date);
                $endDate = Carbon::parse($request->end_date);
            } elseif ($request->has('period_id') && $request->period_id) {
                $period = FiscalPeriod::find($request->period_id);
            } else {
                $period = FiscalPeriod::getCurrentPeriod();
                if (! $period) {
                    $startDate = Carbon::now()->startOfMonth();
                    $endDate = Carbon::now()->endOfMonth();
                }
            }

            $data = $this->reports()->getIncomeStatement($period, $startDate, $endDate);
            $periods = FiscalPeriod::getCachedList();

            return Inertia::render('Finance/Reports/IncomeStatement', [
                'data' => $data,
                'periods' => $periods,
                'filters' => [
                    'period_id' => $period?->id ?? '',
                    'start_date' => $startDate?->toDateString() ?? '',
                    'end_date' => $endDate?->toDateString() ?? '',
                ],
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Income statement failed', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            if ($request->header('X-Inertia')) {
                return Inertia::render('errors/UnifiedErrorPage', [
                    'type' => 'server_unavailable',
                    'message' => 'حدث خطأ أثناء تحميل قائمة الدخل. يرجى المحاولة لاحقاً.',
                ])->toResponse($request)->setStatusCode(503);
            }

            return redirect()->route('dashboard')->with('error', 'حدث خطأ في تحميل قائمة الدخل.');
        }
    }

    /**
     * Display cash flow report — حل جذري: أي استثناء يُرجع صفحة خطأ ولا 500.
     */
    public function cashFlow(Request $request): InertiaResponse|\Symfony\Component\HttpFoundation\Response
    {
        try {
            $period = null;
            $startDate = null;
            $endDate = null;

            if ($request->has('start_date') && $request->start_date && $request->has('end_date') && $request->end_date) {
                $startDate = Carbon::parse($request->start_date);
                $endDate = Carbon::parse($request->end_date);
            } elseif ($request->has('period_id') && $request->period_id) {
                $period = FiscalPeriod::find($request->period_id);
                if ($period) {
                    $startDate = $period->start_date;
                    $endDate = $period->end_date;
                }
            } else {
                $period = FiscalPeriod::getCurrentPeriod();
                if ($period) {
                    $startDate = $period->start_date;
                    $endDate = $period->end_date;
                } else {
                    $startDate = Carbon::now()->startOfMonth();
                    $endDate = Carbon::now()->endOfMonth();
                }
            }

            $data = $this->reports()->getCashFlow($period, $startDate, $endDate);
            $periods = FiscalPeriod::getCachedList();

            return Inertia::render('Finance/Reports/CashFlow', [
                'data' => $data,
                'periods' => $periods,
                'filters' => [
                    'period_id' => $period?->id ?? '',
                    'start_date' => $startDate?->toDateString() ?? '',
                    'end_date' => $endDate?->toDateString() ?? '',
                ],
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Cash flow report failed', ['error' => $e->getMessage()]);
            if ($request->header('X-Inertia')) {
                return Inertia::render('errors/UnifiedErrorPage', [
                    'type' => 'server_unavailable',
                    'message' => 'حدث خطأ أثناء تحميل التدفق النقدي.',
                ])->toResponse($request)->setStatusCode(503);
            }

            return redirect()->route('dashboard')->with('error', 'حدث خطأ في تحميل التدفق النقدي.');
        }
    }

    /**
     * كشف حساب العميل
     */
    public function clientStatement(Request $request): InertiaResponse
    {
        try {
            $user = auth()->user();
            if (! $user) {
                abort(401, 'يجب تسجيل الدخول.');
            }

            $clientId = (int) $request->get('client_id', 0);
            $role = $user->role ?? null;

            if ($role === 'client') {
                $clientId = (int) ($user->resolveLinkedClientId() ?? 0);
                if ($clientId <= 0) {
                    return Inertia::render('Finance/Reports/ClientStatement', [
                        'data' => null,
                        'clients' => [],
                        'office_logo_url' => PdfExportHelper::publicLogoAssetUrl(),
                        'filters' => [
                            'client_id' => '',
                            'start_date' => now()->startOfMonth()->toDateString(),
                            'end_date' => now()->endOfMonth()->toDateString(),
                        ],
                    ]);
                }
            }

            try {
                // فتح الكشف من صفحة العميل (بلا تواريخ) يعرض كل حركاته لا الشهر الحالي فقط
                $startDate = $request->has('start_date') && $request->start_date
                    ? Carbon::parse($request->start_date)
                    : ($clientId > 0 ? Carbon::create(2000, 1, 1) : now()->startOfMonth());
            } catch (\Throwable $e) {
                $startDate = now()->startOfMonth();
            }
            try {
                $endDate = $request->has('end_date') && $request->end_date
                    ? Carbon::parse($request->end_date)
                    : now()->endOfMonth();
            } catch (\Throwable $e) {
                $endDate = now()->endOfMonth();
            }

            $clients = $role === 'client' ? [] : Client::select('id', 'name', 'company', 'sort_order')->registryOrdered()->get();
            $data = null;

            if ($clientId > 0) {
                try {
                    $data = $this->reports()->getClientStatement($clientId, $startDate, $endDate);
                } catch (\Throwable $e) {
                    report($e);
                    // عميل غير موجود أو خطأ: نعرض الصفحة بدون بيانات
                }
            }

            return Inertia::render('Finance/Reports/ClientStatement', [
                'data' => $data,
                'clients' => $clients,
                'office_logo_url' => PdfExportHelper::publicLogoAssetUrl(),
                'filters' => [
                    'client_id' => $clientId ? (string) $clientId : '',
                    'start_date' => $startDate->toDateString(),
                    'end_date' => $endDate->toDateString(),
                ],
            ]);
        } catch (HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            $startDate = now()->startOfMonth();
            $endDate = now()->endOfMonth();
            $clients = Client::select('id', 'name', 'company', 'sort_order')->registryOrdered()->get();

            return Inertia::render('Finance/Reports/ClientStatement', [
                'data' => null,
                'clients' => $clients,
                'office_logo_url' => PdfExportHelper::publicLogoAssetUrl(),
                'filters' => [
                    'client_id' => (string) ($request->get('client_id', '')),
                    'start_date' => $startDate->toDateString(),
                    'end_date' => $endDate->toDateString(),
                ],
            ]);
        }
    }

    /**
     * Display accounts receivable aging report
     */
    public function accountsReceivable(Request $request): InertiaResponse
    {
        $date = $request->has('date') ? Carbon::parse($request->date) : now();

        $data = $this->reports()->getAccountsReceivableAging($date);

        return Inertia::render('Finance/Reports/AccountsReceivable', [
            'data' => $data,
            'filters' => ['date' => $date->toDateString()],
        ]);
    }

    /**
     * Display accounts payable aging report
     */
    public function accountsPayable(Request $request): InertiaResponse
    {
        $date = $request->has('date') ? Carbon::parse($request->date) : now();

        $data = $this->reports()->getAccountsPayableAging($date);

        return Inertia::render('Finance/Reports/AccountsPayable', [
            'data' => $data,
            'filters' => ['date' => $date->toDateString()],
        ]);
    }

    /**
     * Display expense report
     */
    public function expenseReport(Request $request): InertiaResponse
    {
        $period = null;
        $startDate = null;
        $endDate = null;

        try {
            if ($request->has('start_date') && $request->start_date && $request->has('end_date') && $request->end_date) {
                $startDate = Carbon::parse($request->start_date);
                $endDate = Carbon::parse($request->end_date);
            } elseif ($request->has('period_id') && $request->period_id) {
                $period = FiscalPeriod::find($request->period_id);
            } else {
                $period = FiscalPeriod::getCurrentPeriod();
                if (! $period) {
                    $startDate = Carbon::now()->startOfMonth();
                    $endDate = Carbon::now()->endOfMonth();
                }
            }

            $data = $this->reports()->getExpenseReport(
                $period,
                $startDate,
                $endDate,
                $request->get('project_id'),
                $request->get('department_id')
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Expense report failed', ['error' => $e->getMessage()]);
            $data = [
                'by_category' => [],
                'by_project' => [],
                'by_department' => [],
                'total_expenses' => 0,
                'total_count' => 0,
            ];
        }

        try {
            $periods = FiscalPeriod::getCachedList();
        } catch (\Throwable $e) {
            $periods = [];
        }
        try {
            $projects = \App\Models\Project::get(['id', 'name']);
        } catch (\Throwable $e) {
            $projects = collect([]);
        }
        try {
            $departments = \App\Models\Department::get(['id', 'name']);
        } catch (\Throwable $e) {
            $departments = collect([]);
        }

        return Inertia::render('Finance/Reports/ExpenseReport', [
            'data' => $data,
            'periods' => $periods,
            'projects' => $projects,
            'departments' => $departments,
            'filters' => [
                'period_id' => $period?->id ?? '',
                'start_date' => $startDate?->toDateString() ?? '',
                'end_date' => $endDate?->toDateString() ?? '',
                'project_id' => $request->get('project_id', ''),
                'department_id' => $request->get('department_id', ''),
            ],
        ]);
    }

    /**
     * Display project profitability report
     */
    public function projectProfitability(Request $request): InertiaResponse
    {
        $period = null;
        $startDate = null;
        $endDate = null;

        // Prioritize date range over period_id
        if ($request->has('start_date') && $request->start_date && $request->has('end_date') && $request->end_date) {
            $startDate = Carbon::parse($request->start_date);
            $endDate = Carbon::parse($request->end_date);
        } elseif ($request->has('period_id') && $request->period_id) {
            $period = FiscalPeriod::find($request->period_id);
        } else {
            // Default to current period or current month
            $period = FiscalPeriod::getCurrentPeriod();
            if (! $period) {
                $startDate = Carbon::now()->startOfMonth();
                $endDate = Carbon::now()->endOfMonth();
            }
        }

        $projectId = $request->filled('project_id') ? (int) $request->get('project_id') : null;

        try {
            $data = $this->reports()->getProjectProfitability($period, $startDate, $endDate, $projectId);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Project profitability report failed', ['error' => $e->getMessage()]);
            $data = [
                'start_date' => $startDate?->toDateString() ?? now()->startOfMonth()->toDateString(),
                'end_date' => $endDate?->toDateString() ?? now()->endOfMonth()->toDateString(),
                'projects' => [],
                'project_count' => 0,
                'total_client_invoiced' => 0,
                'total_tax_and_fees' => 0,
                'total_net_revenue' => 0,
                'total_expenses' => 0,
                'total_deductions' => 0,
                'total_revenue' => 0,
                'total_costs' => 0,
                'total_profit' => 0,
            ];
        }

        try {
            $periods = FiscalPeriod::getCachedList();
        } catch (\Throwable $e) {
            $periods = [];
        }

        try {
            $projects = \App\Models\Project::query()
                ->select('id', 'name', 'code')
                ->orderBy('name')
                ->get();
        } catch (\Throwable $e) {
            $projects = collect([]);
        }

        return Inertia::render('Finance/Reports/ProjectProfitability', [
            'data' => $data,
            'periods' => $periods,
            'projects' => $projects,
            'filters' => [
                'period_id' => $period?->id ?? '',
                'start_date' => $startDate?->toDateString() ?? ($data['start_date'] ?? ''),
                'end_date' => $endDate?->toDateString() ?? ($data['end_date'] ?? ''),
                'project_id' => $request->get('project_id', ''),
            ],
        ]);
    }

    /**
     * Display custom report
     */
    public function customReport(Request $request): InertiaResponse
    {
        $reportType = $request->get('report_type', 'income');
        $period = null;
        $startDate = null;
        $endDate = null;

        if ($request->has('period_id') && $request->period_id) {
            $period = FiscalPeriod::find($request->period_id);
        } elseif ($request->has('start_date') && $request->has('end_date') && $request->start_date && $request->end_date) {
            $startDate = Carbon::parse($request->start_date);
            $endDate = Carbon::parse($request->end_date);
        } else {
            // Default to current period or current month
            $period = FiscalPeriod::getCurrentPeriod();
            if (! $period) {
                $startDate = Carbon::now()->startOfMonth();
                $endDate = Carbon::now()->endOfMonth();
            }
        }

        $data = match ($reportType) {
            'trial_balance' => $this->reports()->getTrialBalance($period, $startDate, $endDate),
            'balance_sheet' => $this->reports()->getBalanceSheet($period, $endDate),
            'income' => $this->reports()->getIncomeStatement($period, $startDate, $endDate),
            'cash_flow' => $this->reports()->getCashFlow($period, $startDate, $endDate),
            'expenses' => $this->reports()->getExpenseReport($period, $startDate, $endDate),
            default => $this->reports()->getIncomeStatement($period, $startDate, $endDate),
        };

        $periods = FiscalPeriod::getCachedList();

        return Inertia::render('Finance/Reports/CustomReport', [
            'data' => $data,
            'report_type' => $reportType,
            'periods' => $periods,
            'filters' => [
                'report_type' => $reportType,
                'period_id' => $period?->id ?? '',
                'start_date' => $startDate?->toDateString() ?? '',
                'end_date' => $endDate?->toDateString() ?? '',
            ],
        ]);
    }

    /**
     * تصدير تقرير مالي (GET): إعادة توجيه سريعة + طابور بعد الرد.
     */
    public function export(Request $request, string $reportType)
    {
        $prep = $this->prepareFinanceExportJob($request, $reportType);

        if ($prep['error'] !== null) {
            if ($reportType === 'client-statement' && str_contains($prep['error'], 'العميل')) {
                abort(400, $prep['error']);
            }

            return redirect()->back()->with('error', $prep['error']);
        }

        if (($prep['params'] ?? null) !== null
            && app(FinanceReportFileGenerator::class)->wouldGenerateEmptyFile($prep['params'])) {
            return redirect()->back()->with('error', __('exports.finance_no_data'));
        }

        $this->dispatchFinanceExportJob($prep);

        $flash = 'تم بدء تصدير التقرير. ستصلك إشعار عند جاهزية الملف للتحميل.';

        if ($reportType === 'client-statement' && $prep['clientId'] > 0 && $prep['startDate'] && $prep['endDate']) {
            return redirect()->route('finance.reports.client-statement', [
                'client_id' => $prep['clientId'],
                'start_date' => $prep['startDate']->toDateString(),
                'end_date' => $prep['endDate']->toDateString(),
            ])->with('success', $flash);
        }

        return redirect()->back()->with('success', $flash);
    }

    /**
     * تحميل فوري لملف التقرير (PDF/XLSX) في نفس الطلب — بدون طابور/إشعار.
     * للتقارير الثقيلة يُفضّل الإبقاء على ‎export‎ أو ‎exportQueue‎.
     */
    public function exportDownload(Request $request, string $reportType): BinaryFileResponse|\Illuminate\Http\RedirectResponse
    {
        $prep = $this->prepareFinanceExportJob($request, $reportType);

        if ($prep['error'] !== null) {
            if ($reportType === 'client-statement' && str_contains($prep['error'], 'العميل')) {
                abort(400, $prep['error']);
            }

            return redirect()->back()->with('error', $prep['error']);
        }

        try {
            $result = app(FinanceReportFileGenerator::class)->generateFromParams($prep['params'] ?? []);
        } catch (FinanceReportEmptyExportException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Finance exportDownload failed', [
                'report' => $reportType,
                'error' => $e->getMessage(),
            ]);

            return redirect()->back()->with('error', 'تعذر إنشاء الملف. جرّب «تصدير في الخلفية» أو قلّل نطاق التاريخ.');
        }

        $path = $result['path'] ?? null;
        $requestedFilename = (string) ($result['filename'] ?? 'report.pdf');
        $extension = pathinfo($requestedFilename, PATHINFO_EXTENSION) ?: 'pdf';
        $baseName = pathinfo($requestedFilename, PATHINFO_FILENAME) ?: 'report';
        $filename = branding()->exportFilename($baseName, $extension);

        if (! $path || ! is_file($path)) {
            return redirect()->back()->with('error', 'لم يُنشَأ الملف.');
        }

        return response()->download($path, $filename)->deleteFileAfterSend(true);
    }

    /**
     * نفس منطق التصدير عبر POST + JSON: لا تنقل كامل للصفحة — ثم يعيد الواجهة تحميل Inertia لعرض flash.
     */
    public function exportQueue(Request $request, string $reportType): JsonResponse
    {
        $prep = $this->prepareFinanceExportJob($request, $reportType);

        if ($prep['error'] !== null) {
            $request->session()->flash('error', $prep['error']);
            $status = ($reportType === 'client-statement' && str_contains($prep['error'], 'العميل')) ? 400 : 422;

            return response()->json([
                'success' => false,
                'message' => $prep['error'],
            ], $status);
        }

        if (($prep['params'] ?? null) !== null
            && app(FinanceReportFileGenerator::class)->wouldGenerateEmptyFile($prep['params'])) {
            $msg = __('exports.finance_no_data');
            $request->session()->flash('error', $msg);

            return response()->json([
                'success' => false,
                'message' => $msg,
            ], 422);
        }

        $this->dispatchFinanceExportJob($prep);

        $flash = 'تم بدء تصدير التقرير. ستصلك إشعار عند جاهزية الملف للتحميل.';
        $request->session()->flash('success', $flash);

        return response()->json([
            'success' => true,
            'message' => $flash,
        ]);
    }

    /**
     * @return array{
     *     error: ?string,
     *     params: ?array<string, mixed>,
     *     reportTitle: ?string,
     *     clientId: int,
     *     startDate: ?Carbon,
     *     endDate: ?Carbon
     * }
     */
    private function prepareFinanceExportJob(Request $request, string $reportType): array
    {
        $period = null;
        $startDate = null;
        $endDate = null;
        $date = null;
        $clientId = 0;

        if ($request->has('start_date') && $request->has('end_date') && $request->start_date && $request->end_date) {
            $startDate = Carbon::parse($request->start_date);
            $endDate = Carbon::parse($request->end_date);
        } elseif ($request->has('period_id') && $request->period_id) {
            $period = FiscalPeriod::find($request->period_id);
        } else {
            $period = FiscalPeriod::getCurrentPeriod();
            if (! $period) {
                $startDate = Carbon::now()->startOfMonth();
                $endDate = Carbon::now()->endOfMonth();
            }
        }

        if ($request->has('date') && $request->date) {
            $date = Carbon::parse($request->date);
        }

        if ($reportType === 'client-statement') {
            $clientId = (int) $request->get('client_id', 0);
            if ($clientId <= 0) {
                return [
                    'error' => 'يجب تحديد العميل لاستخراج كشف الحساب.',
                    'params' => null,
                    'reportTitle' => null,
                    'clientId' => 0,
                    'startDate' => null,
                    'endDate' => null,
                ];
            }
            if (! $startDate || ! $endDate) {
                $startDate = $startDate ?? now()->startOfMonth();
                $endDate = $endDate ?? now()->endOfMonth();
            }
        }

        $accountId = (int) $request->get('account_id', 0);

        if ($reportType === 'general-ledger' && $accountId <= 0) {
            return [
                'error' => 'يجب اختيار حساباً لتصدير دفتر الأستاذ العام.',
                'params' => null,
                'reportTitle' => null,
                'clientId' => $clientId,
                'startDate' => $startDate,
                'endDate' => $endDate,
            ];
        }

        $reportTitles = [
            'trial-balance' => 'ميزان المراجعة',
            'general-ledger' => 'دفتر الأستاذ العام',
            'balance-sheet' => 'الميزانية العمومية',
            'income-statement' => 'قائمة الدخل',
            'cash-flow' => 'قائمة التدفقات النقدية',
            'client-statement' => 'كشف حساب العميل',
            'expense-report' => 'تقرير المصروفات',
            'project-profitability' => 'ربحية المشاريع',
            'accounts-receivable' => 'الذمم المدينة',
            'accounts-payable' => 'الذمم الدائنة',
        ];

        $reportTitle = $reportTitles[$reportType] ?? 'تقرير مالي';
        $format = $request->get('format') === 'xlsx' ? 'xlsx' : 'pdf';
        $branchId = $reportType === 'client-statement' ? null : FinanceBranch::current($request);
        $params = [
            'report_type' => $reportType,
            'format' => $format,
            'period_id' => $reportType === 'client-statement' ? null : $period?->id,
            'start_date' => $startDate?->format('Y-m-d'),
            'end_date' => $endDate?->format('Y-m-d'),
            'date' => $date?->format('Y-m-d'),
            'client_id' => $clientId,
            'account_id' => $accountId,
            'analysis_id' => (int) $request->get('analysis_id', 0) ?: null,
            'project_id' => $request->get('project_id'),
            'department_id' => $request->get('department_id'),
            'branch_id' => $branchId,
            'branch_name' => $branchId ? \App\Models\Branch::whereKey($branchId)->value('name') : null,
        ];

        return [
            'error' => null,
            'params' => $params,
            'reportTitle' => $reportTitle,
            'clientId' => $clientId,
            'startDate' => $startDate,
            'endDate' => $endDate,
        ];
    }

    /**
     * @param  array<string, mixed>  $prep
     */
    private function dispatchFinanceExportJob(array $prep): void
    {
        $pending = ExportReportJob::dispatchAfterResponse(
            'finance',
            $prep['params'],
            (int) auth()->id(),
            (string) $prep['reportTitle'],
        );

        if ($conn = ExportHeavyJobConnection::forDispatchAfterResponse()) {
            $pending->onConnection($conn);
        }
    }
}
