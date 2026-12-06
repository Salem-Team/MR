<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private DashboardService $dashboardService
    ) {}

    /**
     * Display the main CRM dashboard.
     * On any exception (e.g. DB malformed, missing table), return minimal safe data so the page loads instead of 500.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $home = $user->defaultHomePath();
        if ($home !== '/dashboard') {
            return redirect($home);
        }

        try {
            $data = $this->dashboardService->getDashboardData($request, $user);

            return Inertia::render('pages/dashboards/crm', $data);
        } catch (\Throwable $e) {
            Log::channel('single')->error('Dashboard data failed', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
                'exception' => get_class($e),
            ]);

            $data = $this->minimalDashboardData($user);

            return Inertia::render('pages/dashboards/crm', $data);
        }
    }

    /**
     * Lightweight JSON: cache version + per-user live overlay (attendance).
     * Preferred path: Reverb event {@see \App\Events\DashboardTenantStale}; this endpoint is called on push and on slow fallback.
     */
    public function updates(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        $payload = $this->dashboardService->getDashboardUpdatesPayload($user);

        return response()->json($payload, 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * Minimal data so dashboard page renders without 500 (e.g. when DB is unavailable or table missing).
     */
    private function minimalDashboardData($user): array
    {
        $roleLabel = match ($user->role ?? '') {
            'superadmin' => 'مدير عام',
            'admin' => 'مدير',
            'staff' => 'موظف',
            'employee' => 'موظف',
            'client' => 'عميل',
            'partner' => 'شريك',
            default => 'مستخدم',
        };

        $can = fn (string $perm) => rescue(fn () => $user->hasPermission($perm), false, false);

        return [
            'userRole' => $user->role,
            'roleLabel' => $roleLabel,
            'employeeStats' => null,
            'clientInvoicesCount' => null,
            'canViewClients' => $can('clients.view'),
            'canViewProjects' => $can('work.projects.view'),
            'canViewTasks' => $can('work.tasks.view'),
            'canViewContracts' => $can('work.contracts.view'),
            'canViewFinance' => $can('finance.invoices.view') || $can('finance.dashboard.view'),
            'clientsStats' => ['total_clients' => 0, 'active_clients' => 0, 'inactive_clients' => 0, 'prospect_clients' => 0],
            'projectsStats' => ['total_projects' => 0, 'active_projects' => 0, 'completed_projects' => 0, 'on_hold_projects' => 0],
            'tasksStats' => ['total_tasks' => 0, 'pending_tasks' => 0, 'in_progress_tasks' => 0, 'completed_tasks' => 0],
            'contractsStats' => ['total_contracts' => 0, 'active_contracts' => 0, 'expired_contracts' => 0, 'total_revenue' => 0],
            'clientsChange' => 0,
            'activeProjectsChange' => 0,
            'pendingTasksChange' => 0,
            'activeContractsChange' => 0,
            'totalRevenueChange' => 0,
            'completedTasksChange' => 0,
            'activeProjects' => [],
            'weeklyOrders' => array_fill(0, 7, ['day' => '', 'count' => 0]),
            'revenueGrowth' => array_fill(0, 7, 0.0),
            'recentTransactions' => [],
            'activityTimeline' => [],
            'totalRevenue' => 0,
            'revenueChange' => 0,
            'totalOrders' => 0,
            'ordersChange' => 0,
            'periodLabel' => 'آخر 30 يوم',
            'totalSales' => 0,
            'salesTrendChange' => 0,
            'salesTrend' => array_fill(0, 10, 0.0),
            'revenueGrowthValue' => 0,
            'revenueGrowthChange' => 0,
            'paymentsChartPeriodTotal' => 0,
            'weeklyTasksCompleted' => array_fill(0, 7, ['day' => '', 'count' => 0]),
            'weeklyTasksCompletedChange' => 0,
            'projectEarnings' => 0,
            'projectEarningsChange' => 0,
            'projectStatusData' => [],
            'canRecordAttendance' => false,
            'executiveKpis' => null,
            'attendanceToday' => null,
            'hasOpenSessionToday' => false,
            'todayWorkSeconds' => 0,
            'openSessionStart' => null,
            'canViewAttendanceSummary' => false,
            'todaySessions' => [],
            'attendanceSummaryToday' => null,
            'enabledModules' => [],
            'dashboardCacheVersion' => 0,
            'dashboardBroadcastTenantKey' => (string) ($user->tenant_id ?? 0),
        ];
    }
}
