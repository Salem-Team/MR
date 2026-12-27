<?php

namespace App\Services;

use App\Jobs\RefreshDashboardLivePayloadJob;
use App\Jobs\RevalidateDashboardSnapshotJob;
use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\Client;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\Task;
use App\Models\User;
use App\Services\Dashboard\DashboardDailyMetricsService;
use App\Services\Dashboard\DashboardEventFeedService;
use App\Services\Dashboard\DashboardFinancialRollupService;
use App\Services\Dashboard\DashboardFullSnapshotTieredCache;
use App\Services\Dashboard\DashboardHotUsersTracker;
use App\Services\Dashboard\DashboardSnapshotService;
use App\Services\Dashboard\DashboardSummaryCacheService;
use App\Services\Dashboard\DashboardWorkReadModel;
use App\Support\CacheKeyRegistry;
use App\Support\DashboardPermissionScopedMetrics;
use App\Support\DashboardWorkScopeQueries;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class DashboardService
{
    public function __construct(
        private readonly DashboardFinancialRollupService $financialRollupService,
        private readonly DashboardDailyMetricsService $dailyMetricsService,
        private readonly DashboardEventFeedService $eventFeedService,
        private readonly DashboardSummaryCacheService $summaryCacheService,
        private readonly DashboardSnapshotService $snapshotService,
        private readonly DashboardHotUsersTracker $hotUsersTracker,
        private readonly DashboardFullSnapshotTieredCache $fullSnapshotTieredCache,
    ) {}

    /**
     * Live-only block for background refresh jobs (attendance, sessions).
     *
     * @return array<string, mixed>
     */
    public function buildLiveDashboardBlock(User $user): array
    {
        return $this->getDashboardDataLive($user);
    }

    /**
     * Recompute full dashboard payload and persist to dashboard_snapshots (+ optional app cache). Used by warm jobs.
     */
    public function computeAndStoreDashboardSnapshot(Request $request, User $user): void
    {
        $ctx = $this->dashboardRequestContext($request, $user);
        $full = $this->buildFullDashboardPayloadWithContext($request, $user, $ctx);

        $this->snapshotService->store($ctx['tenantId'], $ctx['cacheKey'], $full);

        $this->fullSnapshotTieredCache->put($request, $ctx['cacheKey'], $full, now()->getTimestamp());

        $cacheTtl = (int) config('performance.dashboard_cache_ttl', config('cache.ttl.dashboard', CacheKeyRegistry::TTL_DASHBOARD));
        if ($cacheTtl > 0) {
            try {
                Cache::put($ctx['cacheKey'], $full, $cacheTtl);
            } catch (\Throwable) {
                // ignore
            }
        }
    }

    /**
     * Stats + enabledModules + live + version metadata (schema v2 snapshot row).
     *
     * @return array<string, mixed>
     */
    private function buildFullDashboardPayloadWithContext(Request $request, User $user, array $ctx): array
    {
        $calculatePoPChange = fn ($curr, $prev) => $this->calculatePoPChange($curr, $prev);
        $stats = $this->computeDashboardStats(
            $request,
            $user,
            $ctx['start'],
            $ctx['end'],
            $ctx['compStart'],
            $ctx['compEnd'],
            $ctx['durationDays'],
            $ctx['periodLabel'],
            $ctx['clientId'],
            $ctx['canViewClients'],
            $ctx['canViewProjects'],
            $ctx['canViewTasks'],
            $ctx['canViewContracts'],
            $ctx['canViewFinance'],
            $calculatePoPChange
        );

        $stats['enabledModules'] = $this->getEnabledModulesWithStats($user, $stats);
        $merged = array_merge($stats, $this->getDashboardDataLive($user));
        $merged['dashboardCacheVersion'] = (int) Cache::get(CacheKeyRegistry::dashboardVersion(), 0);
        $merged['dashboardBroadcastTenantKey'] = (string) ($user->tenant_id ?? 0);
        $merged['dashboardSnapshotSchemaVersion'] = 2;

        return $merged;
    }

    public function getDashboardData(Request $request, User $user): array
    {
        $ctx = $this->dashboardRequestContext($request, $user);

        $cacheKey = $ctx['cacheKey'];
        $cacheTtl = (int) config('performance.dashboard_cache_ttl', config('cache.ttl.dashboard', CacheKeyRegistry::TTL_DASHBOARD));

        $this->hotUsersTracker->record($user);

        if ($cacheTtl <= 0) {
            return $this->buildFullDashboardPayloadWithContext($request, $user, $ctx);
        }

        $computeFull = function () use ($request, $user, $ctx) {
            return $this->buildFullDashboardPayloadWithContext($request, $user, $ctx);
        };

        /** 1) Same-request memo + Redis tier (full v2 only) — fastest path. */
        $tier = $this->fullSnapshotTieredCache->get($request, $cacheKey);
        if ($tier !== null && DashboardSnapshotService::isFullDashboardPayload($tier['payload'])) {
            $this->maybeDispatchSoftRevalidate($user, $ctx, null, $tier);
            $this->maybeDispatchAsyncLive($user);

            // الحضور/الجلسات «حية» — لا تُقدَّم أبداً من snapshot مجمّد وإلا توقّف عداد وقت العمل بعد تشيك إن.
            return $this->overlayFreshLiveBlock($tier['payload'], $user);
        }

        /** 2) DB snapshot row (materialized truth). */
        $row = $this->snapshotService->findSnapshotRow($ctx['tenantId'], $cacheKey, false);
        if ($row !== null && DashboardSnapshotService::isFullDashboardPayload($row->payload ?? [])) {
            $snap = $row->payload;
            try {
                Cache::put($cacheKey, $snap, $cacheTtl);
            } catch (\Throwable) {
                // ignore
            }
            $this->fullSnapshotTieredCache->put($request, $cacheKey, $snap, $row->computed_at?->getTimestamp());
            $this->maybeDispatchSoftRevalidate($user, $ctx, $row, null);
            $this->maybeDispatchAsyncLive($user);

            return $this->overlayFreshLiveBlock($snap, $user);
        }

        /** 3) Legacy snapshot (stats only): merge modules + live on the request path. */
        if ($row !== null) {
            $snap = $row->payload;
            if (! is_array($snap)) {
                $snap = [];
            }
            try {
                Cache::put($cacheKey, $snap, $cacheTtl);
            } catch (\Throwable) {
                // ignore
            }
            $snap['enabledModules'] = $this->getEnabledModulesWithStats($user, $snap);
            $merged = array_merge($snap, $this->getDashboardDataLive($user));
            $merged['dashboardCacheVersion'] = (int) Cache::get(CacheKeyRegistry::dashboardVersion(), 0);
            $merged['dashboardBroadcastTenantKey'] = (string) ($user->tenant_id ?? 0);

            return $merged;
        }

        /** 4) Application cache (may be Redis/file). */
        $toCache = null;
        try {
            $cached = Cache::get($cacheKey);
            if ($cached !== null && is_array($cached) && DashboardSnapshotService::isFullDashboardPayload($cached)) {
                $toCache = $cached;
                $this->fullSnapshotTieredCache->put($request, $cacheKey, $cached, time());
            } elseif ($cached !== null && is_array($cached)) {
                $toCache = $cached;
            } else {
                $gateKey = 'dashboard:singleflight:'.md5($cacheKey);
                $toCache = Cache::lock($gateKey, 45)->block(20, function () use ($request, $cacheKey, $cacheTtl, $computeFull, $ctx) {
                    $inner = Cache::get($cacheKey);
                    if ($inner !== null) {
                        return $inner;
                    }
                    $data = $computeFull();
                    try {
                        Cache::put($cacheKey, $data, $cacheTtl);
                    } catch (\Throwable $e) {
                        Log::channel('single')->warning('Dashboard cache put failed; response still computed', [
                            'message' => $e->getMessage(),
                        ]);
                    }
                    $this->snapshotService->store($ctx['tenantId'], $cacheKey, $data);
                    $this->fullSnapshotTieredCache->put($request, $cacheKey, $data, time());

                    return $data;
                });
            }
        } catch (LockTimeoutException $e) {
            Log::channel('single')->warning('Dashboard stats lock wait exceeded; computing outside lock', [
                'user_id' => $user->id,
            ]);
            $toCache = $computeFull();
            $this->snapshotService->store($ctx['tenantId'], $cacheKey, $toCache);
            $this->fullSnapshotTieredCache->put($request, $cacheKey, $toCache, time());
        } catch (\Throwable $e) {
            Log::channel('single')->warning('Dashboard cached stats path failed; computing live', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);
            $toCache = $computeFull();
            $this->snapshotService->store($ctx['tenantId'], $cacheKey, $toCache);
            $this->fullSnapshotTieredCache->put($request, $cacheKey, $toCache, time());
        }

        if ($toCache === null) {
            $toCache = $computeFull();
            $this->snapshotService->store($ctx['tenantId'], $cacheKey, $toCache);
            $this->fullSnapshotTieredCache->put($request, $cacheKey, $toCache, time());
        }

        if (is_array($toCache) && DashboardSnapshotService::isFullDashboardPayload($toCache)) {
            $this->maybeDispatchAsyncLive($user);

            return $this->overlayFreshLiveBlock($toCache, $user);
        }

        $toCache['enabledModules'] = $this->getEnabledModulesWithStats($user, $toCache);
        $merged = array_merge($toCache, $this->getDashboardDataLive($user));
        $merged['dashboardCacheVersion'] = (int) Cache::get(CacheKeyRegistry::dashboardVersion(), 0);
        $merged['dashboardBroadcastTenantKey'] = (string) ($user->tenant_id ?? 0);

        return $merged;
    }

    /**
     * @param  array{payload: array<string, mixed>, stored_at: int}|null  $tier
     */
    private function maybeDispatchSoftRevalidate(User $user, array $ctx, ?\App\Models\DashboardSnapshot $row, ?array $tier): void
    {
        $after = (int) config('dashboard.snapshot_soft_revalidate_after_seconds', 0);
        if ($after <= 0) {
            return;
        }

        $ageSec = null;
        if ($row !== null && $row->computed_at !== null) {
            $ageSec = now()->diffInSeconds($row->computed_at);
        } elseif ($tier !== null) {
            $ts = (int) ($tier['stored_at'] ?? 0);
            if ($ts > 0) {
                $ageSec = time() - $ts;
            }
        }

        if ($ageSec === null || $ageSec < $after) {
            return;
        }

        RevalidateDashboardSnapshotJob::dispatch(
            $user->id,
            $ctx['start']->format('Y-m-d'),
            $ctx['end']->format('Y-m-d')
        )->afterResponse();
    }

    private function maybeDispatchAsyncLive(User $user): void
    {
        if (! (bool) config('dashboard.snapshot_async_live_after_response', true)) {
            return;
        }

        RefreshDashboardLivePayloadJob::dispatch($user->id)->afterResponse();
    }

    /**
     * بيانات الحضور الحية (جلسة مفتوحة، ثواني العمل، الجلسات) يجب أن تُحسب طازجة في كل طلب —
     * الـ snapshot يجمّدها وقت حسابه فيتوقف عداد وقت العمل بعد تشيك إن/تشيك أوت.
     * الاستعلامات خفيفة (صفوف المستخدم لليوم فقط) ولا تمس الإحصائيات الثقيلة المخزّنة.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function overlayFreshLiveBlock(array $payload, User $user): array
    {
        try {
            return array_merge($payload, $this->getDashboardDataLive($user));
        } catch (\Throwable $e) {
            Log::channel('single')->warning('Dashboard live overlay failed; serving snapshot live block', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);

            return $payload;
        }
    }

    /**
     * @return array{
     *     start: \Carbon\Carbon,
     *     end: \Carbon\Carbon,
     *     compStart: \Carbon\Carbon,
     *     compEnd: \Carbon\Carbon,
     *     durationDays: int,
     *     periodLabel: string,
     *     clientId: int|null,
     *     canViewClients: bool,
     *     canViewProjects: bool,
     *     canViewTasks: bool,
     *     canViewContracts: bool,
     *     canViewFinance: bool,
     *     cacheKey: string,
     *     suffix: string,
     *     tenantId: int
     * }
     */
    private function dashboardRequestContext(Request $request, User $user): array
    {
        $startDate = $request->input('start', now()->subDays(29)->format('Y-m-d'));
        $endDate = $request->input('end', now()->format('Y-m-d'));
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->endOfDay();
        $durationDays = (int) round($start->diffInDays($end) + 1);
        $compEnd = (clone $start)->subSecond();
        $compStart = (clone $start)->subDays($durationDays);
        $periodLabel = $this->periodLabel($durationDays);
        $clientId = $user->resolveLinkedClientId();

        $canViewClients = $user->hasPermission('clients.view');
        $canViewProjects = $user->hasPermission('work.projects.view');
        $canViewTasks = $user->hasPermission('work.tasks.view');
        $canViewContracts = $user->hasPermission('work.contracts.view');
        $canViewFinance = $user->hasPermission('finance.invoices.view') || $user->hasPermission('finance.dashboard.view');

        $suffix = sprintf(
            '%s_%s_%s_%d%d%d%d%d',
            $user->id,
            $start->format('Y-m-d'),
            $end->format('Y-m-d'),
            $canViewClients ? 1 : 0,
            $canViewProjects ? 1 : 0,
            $canViewTasks ? 1 : 0,
            $canViewContracts ? 1 : 0,
            $canViewFinance ? 1 : 0
        );

        return [
            'start' => $start,
            'end' => $end,
            'compStart' => $compStart,
            'compEnd' => $compEnd,
            'durationDays' => $durationDays,
            'periodLabel' => $periodLabel,
            'clientId' => $clientId,
            'canViewClients' => $canViewClients,
            'canViewProjects' => $canViewProjects,
            'canViewTasks' => $canViewTasks,
            'canViewContracts' => $canViewContracts,
            'canViewFinance' => $canViewFinance,
            'cacheKey' => CacheKeyRegistry::dashboard($suffix),
            'suffix' => $suffix,
            'tenantId' => (int) ($user->tenant_id ?? 0),
        ];
    }

    /**
     * Compute all dashboard stats (heavy queries). Called once per cache miss behind a single-flight lock.
     */
    private function computeDashboardStats(Request $request, User $user, Carbon $start, Carbon $end, Carbon $compStart, Carbon $compEnd, int $durationDays, string $periodLabel, ?int $clientId, bool $canViewClients, bool $canViewProjects, bool $canViewTasks, bool $canViewContracts, bool $canViewFinance, \Closure $calculatePoPChange): array
    {
        $clientsStats = $this->clientsStats($user, $end, $compEnd, $calculatePoPChange, $canViewClients);
        $projectsQuery = DashboardWorkScopeQueries::projectsQuery($user, $clientId, $canViewProjects);
        $tasksQuery = DashboardWorkScopeQueries::tasksQuery($user, $clientId, $canViewTasks);
        $contractsQuery = DashboardWorkScopeQueries::contractsQuery($user, $clientId, $canViewContracts);

        $workReadModel = app(DashboardWorkReadModel::class)->resolve(
            $user,
            $clientId,
            $canViewProjects,
            $canViewTasks,
            $canViewContracts,
            $end
        );

        if ($workReadModel !== null) {
            $projectPack = DashboardPermissionScopedMetrics::projectPoPAndPeriodMetrics(
                $projectsQuery,
                $end,
                $compEnd,
                $start,
                $compStart,
                $calculatePoPChange
            );
            $projectsStats = $workReadModel['projectsStats'];
            $activeProjectsChange = $projectPack['activeProjectsChange'];

            $taskPack = DashboardPermissionScopedMetrics::taskPoPMetrics($tasksQuery, $end, $compEnd, $calculatePoPChange);
            $tasksStats = $workReadModel['tasksStats'];
            $pendingTasksChange = $taskPack['pendingTasksChange'];
            $completedTasksChange = $taskPack['completedTasksChange'];

            $contractPoP = DashboardPermissionScopedMetrics::contractPoPAndRevenueMetrics(
                $contractsQuery,
                $end,
                $compEnd,
                $calculatePoPChange
            );
            $contractsStats = $workReadModel['contractsStats'];
            $activeContractsChange = $contractPoP['activeContractsChange'];
            $totalRevenue = $contractPoP['totalRevenue'];
            $totalRevenueChange = $contractPoP['totalRevenueChange'];
        } else {
            $projectPack = DashboardPermissionScopedMetrics::projectAggregates(
                $projectsQuery,
                $end,
                $compEnd,
                $start,
                $compStart,
                $calculatePoPChange
            );
            $projectsStats = $projectPack['projectsStats'];
            $activeProjectsChange = $projectPack['activeProjectsChange'];

            $taskPack = DashboardPermissionScopedMetrics::taskAggregates($tasksQuery, $end, $compEnd, $calculatePoPChange);
            $tasksStats = $taskPack['tasksStats'];
            $pendingTasksChange = $taskPack['pendingTasksChange'];
            $completedTasksChange = $taskPack['completedTasksChange'];

            $contractPack = DashboardPermissionScopedMetrics::contractAggregates($contractsQuery, $end, $compEnd, $calculatePoPChange);
            $contractsStats = $contractPack['contractsStats'];
            $activeContractsChange = $contractPack['activeContractsChange'];
            $totalRevenue = $contractPack['totalRevenue'];
            $totalRevenueChange = $contractPack['totalRevenueChange'];
        }

        $step = max(1, (int) floor($durationDays / 7));
        $weeklyOrders = $canViewFinance ? $this->weeklyOrders($end, $step, $durationDays, $clientId, $user) : array_fill(0, 7, ['day' => '', 'count' => 0]);
        $revenueGrowth = $canViewFinance ? $this->revenueGrowthChart($end, $step, $clientId, $user) : array_fill(0, 7, 0.0);
        $paymentsChartPeriodTotal = $canViewFinance ? (float) array_sum($revenueGrowth) : 0.0;
        $weeklyTasksCompleted = $canViewTasks
            ? $this->weeklyCompletedTaskBuckets($user, $clientId, $tasksQuery, $end, $step, $durationDays)
            : array_fill(0, 7, ['day' => '', 'count' => 0]);
        $weeklyTasksCompletedSum = $canViewTasks ? (int) array_sum(array_column($weeklyTasksCompleted, 'count')) : 0;
        $weeklyTasksCompletedPrev = $canViewTasks
            ? $this->weeklyCompletedTaskBuckets($user, $clientId, $tasksQuery, $compEnd, $step, $durationDays)
            : array_fill(0, 7, ['day' => '', 'count' => 0]);
        $weeklyTasksCompletedChange = $canViewTasks ? $calculatePoPChange($weeklyTasksCompletedSum, (int) array_sum(array_column($weeklyTasksCompletedPrev, 'count'))) : 0.0;
        $activeProjectsList = $this->activeProjectsList($projectsQuery, $end);
        $recentTransactions = $canViewFinance ? $this->resolveRecentTransactions($user, $start, $end, $clientId) : [];
        $activityTimeline = $canViewFinance ? $this->resolveActivityTimeline($user, $start, $end, $canViewProjects, $canViewContracts) : [];

        $invoiceUntilEnd = $canViewFinance ? \App\Models\Finance\Invoice::query()->where('created_at', '<=', $end) : \App\Models\Finance\Invoice::query()->whereRaw('1 = 0');
        $invoiceUntilCompEnd = $canViewFinance ? \App\Models\Finance\Invoice::query()->where('created_at', '<=', $compEnd) : \App\Models\Finance\Invoice::query()->whereRaw('1 = 0');
        if ($clientId && $canViewFinance) {
            $invoiceUntilEnd->where('client_id', $clientId);
            $invoiceUntilCompEnd->where('client_id', $clientId);
        }
        $tid = (int) ($user->tenant_id ?? 0);
        $summaryTtl = (int) config('dashboard.summary_cache_ttl', 60);
        $endYmd = $end->format('Y-m-d');
        $compEndYmd = $compEnd->format('Y-m-d');

        $invoiceSales = $canViewFinance
            ? $this->summaryCacheService->remember(
                DashboardSummaryCacheService::cacheKeyForFinancePack('invoice', $tid, $clientId, $endYmd, $compEndYmd),
                $tid,
                fn () => DashboardPermissionScopedMetrics::invoiceOrderSalesPack($invoiceUntilEnd, $invoiceUntilCompEnd, $calculatePoPChange),
                $summaryTtl
            )
            : ['totalOrders' => 0, 'ordersChange' => 0.0, 'totalSales' => 0.0, 'salesTrendChange' => 0.0];
        $totalOrders = $invoiceSales['totalOrders'];
        $ordersChange = $invoiceSales['ordersChange'];
        $totalSales = $invoiceSales['totalSales'];
        $salesTrendChange = $invoiceSales['salesTrendChange'];
        $salesTrend = $canViewFinance ? $this->salesTrendPoints($end, $durationDays, $user, $clientId) : array_fill(0, 10, 0.0);

        $paymentUntilEnd = $canViewFinance ? \App\Models\Finance\Payment::query()->where('payment_date', '<=', $end)->where('status', 'completed') : \App\Models\Finance\Payment::query()->whereRaw('1 = 0');
        $paymentUntilCompEnd = $canViewFinance ? \App\Models\Finance\Payment::query()->where('payment_date', '<=', $compEnd)->where('status', 'completed') : \App\Models\Finance\Payment::query()->whereRaw('1 = 0');
        $paymentPack = $canViewFinance
            ? $this->summaryCacheService->remember(
                DashboardSummaryCacheService::cacheKeyForFinancePack('payment', $tid, $clientId, $endYmd, $compEndYmd),
                $tid,
                fn () => DashboardPermissionScopedMetrics::paymentRevenuePack($paymentUntilEnd, $paymentUntilCompEnd, $calculatePoPChange),
                $summaryTtl
            )
            : ['revenueGrowthValue' => 0.0, 'revenueGrowthChange' => 0.0];
        $revenueGrowthValue = $paymentPack['revenueGrowthValue'];
        $revenueGrowthChange = $paymentPack['revenueGrowthChange'];

        $projectEarnings = $totalRevenue;
        $projectStatusData = [
            ['title' => 'العقود النشطة', 'amount' => $projectEarnings, 'lossProfit' => $activeContractsChange],
            [
                'title' => 'المشاريع المكتملة',
                'amount' => (float) $projectPack['completedFilesAtEnd'],
                'lossProfit' => $calculatePoPChange($projectPack['completedInPeriod'], $projectPack['completedPrevPeriod']),
            ],
        ];

        $roleLabel = $this->roleLabel($user->role);
        $employeeStats = $this->employeeStatsForDashboard($user);
        $clientInvoicesCount = $clientId && $canViewFinance
            ? (int) \App\Models\Finance\Invoice::where('client_id', $clientId)->count()
            : null;

        return [
            'userRole' => $user->role,
            'roleLabel' => $roleLabel,
            'employeeStats' => $employeeStats,
            'clientInvoicesCount' => $clientInvoicesCount,
            'canViewClients' => $canViewClients,
            'canViewProjects' => $canViewProjects,
            'canViewTasks' => $canViewTasks,
            'canViewContracts' => $canViewContracts,
            'canViewFinance' => $canViewFinance,
            'clientsStats' => $clientsStats['stats'],
            'projectsStats' => $projectsStats,
            'tasksStats' => $tasksStats,
            'contractsStats' => $contractsStats,
            'clientsChange' => $clientsStats['change'],
            'activeProjectsChange' => $activeProjectsChange,
            'pendingTasksChange' => $pendingTasksChange,
            'activeContractsChange' => $activeContractsChange,
            'totalRevenueChange' => $totalRevenueChange,
            'completedTasksChange' => $completedTasksChange,
            'activeProjects' => $activeProjectsList,
            'weeklyOrders' => $weeklyOrders,
            'revenueGrowth' => $revenueGrowth,
            'paymentsChartPeriodTotal' => $paymentsChartPeriodTotal,
            'weeklyTasksCompleted' => $weeklyTasksCompleted,
            'weeklyTasksCompletedChange' => $weeklyTasksCompletedChange,
            'recentTransactions' => $recentTransactions,
            'activityTimeline' => $activityTimeline,
            'totalRevenue' => $totalRevenue,
            'revenueChange' => $totalRevenueChange,
            'totalOrders' => $totalOrders,
            'ordersChange' => $ordersChange,
            'periodLabel' => $periodLabel,
            'totalSales' => $totalSales,
            'salesTrendChange' => $salesTrendChange,
            'salesTrend' => $salesTrend,
            'revenueGrowthValue' => $revenueGrowthValue,
            'revenueGrowthChange' => $revenueGrowthChange,
            'projectEarnings' => $projectEarnings,
            'projectEarningsChange' => $totalRevenueChange,
            'projectStatusData' => $projectStatusData,
            'executiveKpis' => $this->computeExecutiveKpis($user, $clientId, $canViewClients, $canViewProjects, $canViewTasks, $canViewFinance),
        ];
    }

    /**
     * مؤشرات تنفيذية عالية القيمة (متأخرات، استحقاقات قريبة، معدلات إنجاز وتحصيل، نمو العملاء).
     * كل مجموعة permission-scoped وتُحسب باستعلام تجميعي واحد خفيف؛ أي فشل جزئي لا يُسقط اللوحة.
     *
     * @return array{tasks: ?array<string, mixed>, projects: ?array<string, mixed>, finance: ?array<string, mixed>, clients: ?array<string, mixed>}
     */
    private function computeExecutiveKpis(
        User $user,
        ?int $clientId,
        bool $canViewClients,
        bool $canViewProjects,
        bool $canViewTasks,
        bool $canViewFinance
    ): array {
        $kpis = ['tasks' => null, 'projects' => null, 'finance' => null, 'clients' => null];
        $today = Carbon::today();
        $weekAhead = $today->copy()->addDays(7);

        if ($canViewTasks) {
            try {
                $row = DashboardWorkScopeQueries::tasksQuery($user, $clientId, true)->selectRaw(
                    "COUNT(*) as total,
                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                    SUM(CASE WHEN status <> 'completed' AND due_date IS NOT NULL AND due_date < ? THEN 1 ELSE 0 END) as overdue,
                    SUM(CASE WHEN status <> 'completed' AND due_date IS NOT NULL AND due_date >= ? AND due_date <= ? THEN 1 ELSE 0 END) as due_week",
                    [$today->toDateString(), $today->toDateString(), $weekAhead->toDateString()]
                )->first();

                $total = (int) ($row->total ?? 0);
                $kpis['tasks'] = [
                    'overdue' => (int) ($row->overdue ?? 0),
                    'due_this_week' => (int) ($row->due_week ?? 0),
                    'completion_rate' => $total > 0 ? (int) round(((int) ($row->completed ?? 0)) / $total * 100) : null,
                ];
            } catch (\Throwable $e) {
                Log::channel('single')->warning('Executive KPIs (tasks) failed', ['message' => $e->getMessage()]);
            }
        }

        if ($canViewProjects) {
            try {
                $row = DashboardWorkScopeQueries::projectsQuery($user, $clientId, true)->selectRaw(
                    "SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count,
                    AVG(CASE WHEN status = 'active' THEN progress END) as avg_progress,
                    SUM(CASE WHEN status = 'active' AND end_date IS NOT NULL AND end_date >= ? AND end_date <= ? THEN 1 ELSE 0 END) as nearing_deadline,
                    SUM(CASE WHEN status = 'active' AND end_date IS NOT NULL AND end_date < ? THEN 1 ELSE 0 END) as past_deadline",
                    [$today->toDateString(), $weekAhead->toDateString(), $today->toDateString()]
                )->first();

                $kpis['projects'] = [
                    'nearing_deadline' => (int) ($row->nearing_deadline ?? 0),
                    'past_deadline' => (int) ($row->past_deadline ?? 0),
                    'avg_progress' => $row->avg_progress !== null ? (int) round((float) $row->avg_progress) : null,
                ];
            } catch (\Throwable $e) {
                Log::channel('single')->warning('Executive KPIs (projects) failed', ['message' => $e->getMessage()]);
            }
        }

        if ($canViewFinance) {
            try {
                $inv = \App\Models\Finance\Invoice::query()
                    ->when($clientId, fn ($q) => $q->where('client_id', $clientId));
                $row = $inv->selectRaw(
                    "SUM(CASE WHEN status IN ('sent', 'overdue') THEN 1 ELSE 0 END) as unpaid_count,
                    SUM(CASE WHEN status IN ('sent', 'overdue') THEN total ELSE 0 END) as unpaid_amount,
                    SUM(CASE WHEN status IN ('sent', 'overdue', 'paid') THEN total ELSE 0 END) as billed_total,
                    SUM(CASE WHEN status = 'paid' THEN total ELSE 0 END) as paid_total"
                )->first();

                $creditedUnpaid = (float) \App\Models\Finance\CreditNote::query()->where('status', 'applied')
                    ->whereIn('invoice_id', \App\Models\Finance\Invoice::query()->whereIn('status', ['sent', 'overdue'])
                        ->when($clientId, fn ($q) => $q->where('client_id', $clientId))->select('id'))
                    ->sum('amount');

                $billed = (float) ($row->billed_total ?? 0);

                $monthStart = $today->copy()->startOfMonth();
                $prevMonthStart = $monthStart->copy()->subMonth();
                $paymentsBase = \App\Models\Finance\Payment::query()
                    ->where('status', 'completed')
                    ->when($clientId, fn ($q) => $q->where('client_id', $clientId));
                $revenueThisMonth = (float) (clone $paymentsBase)->whereBetween('payment_date', [$monthStart, $today->copy()->endOfDay()])->sum('amount');
                $revenuePrevMonth = (float) (clone $paymentsBase)->whereBetween('payment_date', [$prevMonthStart, $monthStart->copy()->subSecond()])->sum('amount');

                $kpis['finance'] = [
                    'unpaid_count' => (int) ($row->unpaid_count ?? 0),
                    'unpaid_amount' => max(0, round((float) ($row->unpaid_amount ?? 0) - $creditedUnpaid, 2)),
                    'collection_rate' => $billed > 0 ? (int) round(min(100, ((float) ($row->paid_total ?? 0)) / $billed * 100)) : null,
                    'revenue_this_month' => $revenueThisMonth,
                    'revenue_prev_month' => $revenuePrevMonth,
                ];
            } catch (\Throwable $e) {
                Log::channel('single')->warning('Executive KPIs (finance) failed', ['message' => $e->getMessage()]);
            }
        }

        if ($canViewClients) {
            try {
                $monthStart = $today->copy()->startOfMonth();
                $prevMonthStart = $monthStart->copy()->subMonth();
                $kpis['clients'] = [
                    'new_this_month' => (int) $this->visibleClients($user)->where('created_at', '>=', $monthStart)->count(),
                    'new_prev_month' => (int) $this->visibleClients($user)->whereBetween('created_at', [$prevMonthStart, $monthStart->copy()->subSecond()])->count(),
                ];
            } catch (\Throwable $e) {
                Log::channel('single')->warning('Executive KPIs (clients) failed', ['message' => $e->getMessage()]);
            }
        }

        return $kpis;
    }

    /**
     * Live data that must not be cached (attendance today, open session, work duration).
     * Includes today's sessions (from AttendanceLog) and optional company-wide attendance summary.
     */
    private function getDashboardDataLive(User $user): array
    {
        $canRecordAttendance = $user->hasPermission('hr.attendance.create') || $user->hasPermission('hr.attendance.checkin');
        $canViewAttendance = $user->hasPermission('hr.attendance.view') || $canRecordAttendance;
        $attendanceToday = null;
        $hasOpenSessionToday = false;
        $todayWorkSeconds = 0;
        $openSessionStart = null;
        $todaySessions = [];
        $attendanceSummaryToday = null;
        $today = Carbon::today();

        $record = Attendance::where('user_id', $user->id)->whereDate('date', $today)->first();

        $openLog = null;
        if ($canViewAttendance && Schema::hasTable('attendance_logs')) {
            // Reuse today's rows if HandleInertiaRequests already loaded them for the navbar snapshot (same request).
            $attrKey = CacheKeyRegistry::requestScopedAttendanceLogsTodayAttribute();
            $preloaded = request()->attributes->get($attrKey);
            if ($preloaded instanceof \Illuminate\Support\Collection && $preloaded->isNotEmpty()) {
                $logs = $preloaded;
            } else {
                // Single query: session list + derive open session (avoids duplicate attendance_logs round-trips under load).
                $logs = AttendanceLog::where('user_id', $user->id)
                    ->whereDate('date', $today)
                    ->orderBy('check_in_at')
                    ->get();
            }
            $openLog = $logs
                ->filter(static fn ($l) => $l->check_out_at === null)
                ->sortByDesc(static fn ($l) => $l->check_in_at?->getTimestamp() ?? 0)
                ->first();
            $todaySessions = $logs->map(function ($log) {
                return [
                    // ISO8601 للواجهة (حساب الفرق بالثواني) — لا تستخدم H:i فقط؛ new Date("16:34") غير موثوق في المتصفح
                    'check_in_at' => $log->check_in_at?->toIso8601String(),
                    'check_out_at' => $log->check_out_at?->toIso8601String(),
                    'duration_minutes' => $log->duration_minutes ?? 0,
                    'is_open' => $log->check_out_at === null,
                ];
            })->values()->all();
        } else {
            $openLog = AttendanceLog::where('user_id', $user->id)
                ->whereDate('date', $today)
                ->whereNull('check_out_at')
                ->orderByDesc('check_in_at')
                ->first();
        }

        $hasOpenSessionToday = $openLog !== null;
        if ($openLog) {
            $openSessionStart = $openLog->check_in_at->toIso8601String();
        }
        // todayWorkSeconds = closed sessions only (total_hours stores minutes from completed logs).
        // Open-session elapsed is applied on the client from openSessionStart so the ticker does not double-count.
        if ($record) {
            $todayWorkSeconds = (int) (($record->total_hours ?? 0) * 60);
            if ($canRecordAttendance) {
                $attendanceToday = [
                    'check_in' => $record->check_in ? $record->check_in->toIso8601String() : null,
                    'check_out' => $record->check_out ? $record->check_out->toIso8601String() : null,
                    'status' => $record->status,
                ];
            }
        }

        // ملخص الحضور على مستوى الشركة — لمن يعرض سجلات الجميع فقط (لا يُعرض للموظف العادي).
        if (($user->hasPermission('hr.attendance.view_all') || $user->isSuperAdmin()) && Schema::hasTable('attendances')) {
            $cacheKey = CacheKeyRegistry::dashboard('attendance_summary_'.$today->format('Y-m-d'));
            $ttl = (int) config('dashboard.attendance_summary_cache_ttl', 120);
            $attendanceSummaryToday = Cache::remember($cacheKey, $ttl, function () use ($today) {
                $row = Attendance::query()
                    ->whereDate('date', $today)
                    ->selectRaw(
                        'COUNT(CASE WHEN check_in IS NOT NULL THEN 1 END) as present_count, '.
                        'COUNT(CASE WHEN status = ? THEN 1 END) as incomplete_count, '.
                        'COALESCE(SUM(CASE WHEN check_in IS NOT NULL THEN total_hours ELSE 0 END), 0) as total_worked_minutes',
                        ['incomplete']
                    )
                    ->first();

                return [
                    'date' => $today->toDateString(),
                    'present_count' => (int) ($row->present_count ?? 0),
                    'incomplete_count' => (int) ($row->incomplete_count ?? 0),
                    'total_worked_minutes' => (int) ($row->total_worked_minutes ?? 0),
                ];
            });
        }

        return [
            'canRecordAttendance' => $canRecordAttendance,
            'canViewAttendanceSummary' => $user->hasPermission('hr.attendance.view_all') || $user->isSuperAdmin(),
            'attendanceToday' => $attendanceToday,
            'hasOpenSessionToday' => $hasOpenSessionToday,
            'todayWorkSeconds' => $todayWorkSeconds,
            'openSessionStart' => $openSessionStart,
            'todaySessions' => $todaySessions,
            'attendanceSummaryToday' => $attendanceSummaryToday,
        ];
    }

    /**
     * Lightweight payload for real-time polling. Returns cache version and live data only.
     * Frontend polls this every 30–60s; if version changed, refetch full dashboard.
     */
    public function getDashboardUpdatesPayload(User $user): array
    {
        $version = (int) Cache::get(CacheKeyRegistry::dashboardVersion(), 0);
        $async = Cache::get(CacheKeyRegistry::dashboardAsyncLive((int) $user->id));
        if (is_array($async) && $async !== []) {
            return [
                'version' => $version,
                'live' => $async,
            ];
        }

        $ttl = (int) config('performance.dashboard_updates_cache_ttl', 0);
        if ($ttl <= 0) {
            return [
                'version' => $version,
                'live' => $this->getDashboardDataLive($user),
            ];
        }

        $key = CacheKeyRegistry::dashboardUpdatesPayload((int) $user->id);
        $live = Cache::remember($key, max(1, $ttl), fn () => $this->getDashboardDataLive($user));

        return [
            'version' => $version,
            'live' => $live,
        ];
    }

    /**
     * Build enabled dashboard modules with stats for the user (permission-based).
     * New modules added in config/dashboard.php are picked up automatically.
     */
    public function getEnabledModulesWithStats(User $user, array $computedResult): array
    {
        $modules = config('dashboard.modules', []);
        $enabled = [];

        foreach ($modules as $key => $config) {
            $permissions = $config['permissions'] ?? [];
            $can = false;
            foreach ($permissions as $perm) {
                if ($user->hasPermission($perm)) {
                    $can = true;
                    break;
                }
            }
            if (! $can) {
                continue;
            }

            $stats = $this->getModuleStats($key, $user, $computedResult);
            $enabled[] = [
                'key' => $key,
                'label_ar' => $config['label_ar'] ?? $key,
                'route' => $config['route'] ?? null,
                'icon' => $config['icon'] ?? 'tabler-box',
                'color' => $config['color'] ?? 'primary',
                'stats' => $stats,
            ];
        }

        return $enabled;
    }

    /**
     * Get stats for a dashboard module (real data only, no static values).
     */
    private function getModuleStats(string $moduleKey, User $user, array $computedResult): array
    {
        switch ($moduleKey) {
            case 'clients':
                $s = $computedResult['clientsStats'] ?? [];

                return [
                    ['label' => 'إجمالي العملاء', 'value' => $s['total_clients'] ?? 0, 'change' => $computedResult['clientsChange'] ?? 0],
                    ['label' => 'نشط', 'value' => $s['active_clients'] ?? 0],
                ];
            case 'work_projects':
                $s = $computedResult['projectsStats'] ?? [];

                return [
                    ['label' => 'المشاريع النشطة', 'value' => $s['active_projects'] ?? 0, 'change' => $computedResult['activeProjectsChange'] ?? 0],
                    ['label' => 'إجمالي', 'value' => $s['total_projects'] ?? 0],
                ];
            case 'work_tasks':
                $s = $computedResult['tasksStats'] ?? [];

                return [
                    ['label' => 'المهام المعلقة', 'value' => $s['pending_tasks'] ?? 0, 'change' => $computedResult['pendingTasksChange'] ?? 0],
                    ['label' => 'مكتملة', 'value' => $s['completed_tasks'] ?? 0, 'change' => $computedResult['completedTasksChange'] ?? 0],
                ];
            case 'work_contracts':
                $s = $computedResult['contractsStats'] ?? [];

                return [
                    ['label' => 'عقود نشطة', 'value' => $s['active_contracts'] ?? 0, 'change' => $computedResult['activeContractsChange'] ?? 0],
                    ['label' => 'إجمالي الإيرادات', 'value' => $s['total_revenue'] ?? 0, 'change' => $computedResult['totalRevenueChange'] ?? 0],
                ];
            case 'finance':
                return [
                    ['label' => 'الفواتير', 'value' => $computedResult['totalOrders'] ?? 0, 'change' => $computedResult['ordersChange'] ?? 0],
                    ['label' => 'مجموع الفواتير', 'value' => $computedResult['totalSales'] ?? 0, 'change' => $computedResult['salesTrendChange'] ?? 0],
                    ['label' => 'المدفوعات', 'value' => $computedResult['revenueGrowthValue'] ?? 0, 'change' => $computedResult['revenueGrowthChange'] ?? 0],
                ];
            case 'hr':
                return $this->getModuleStatsHr($user);
            case 'hr_attendance':
                return $this->getModuleStatsHrAttendance($user);
            case 'warehouses':
                return $this->getModuleStatsWarehouses();
            case 'assets':
                return $this->getModuleStatsAssets();
            case 'tickets':
                return $this->getModuleStatsTickets($user);
            case 'calendar':
                return $this->getModuleStatsCalendar($user);
            case 'custodies':
                return $this->getModuleStatsCustodies();
            case 'branches':
                return $this->getModuleStatsBranches();
            case 'reports':
                return [['label' => 'التقارير', 'value' => '-', 'change' => null]];
            default:
                return [];
        }
    }

    private function getModuleStatsHr(User $user): array
    {
        if (! Schema::hasTable('users')) {
            return [];
        }
        $total = User::where('status', 'active')->count();
        $today = Carbon::today();
        $present = 0;
        if (Schema::hasTable('attendances')) {
            $present = Attendance::whereDate('date', $today)->whereNotNull('check_in')->count();
        }

        return [
            ['label' => 'موظفون نشطون', 'value' => $total],
            ['label' => 'حضور اليوم', 'value' => $present],
        ];
    }

    private function getModuleStatsHrAttendance(User $user): array
    {
        if (! Schema::hasTable('attendances')) {
            return [];
        }
        $today = Carbon::today();
        $canViewAll = $user->hasPermission('hr.attendance.view_all') || $user->isSuperAdmin();

        if ($canViewAll) {
            $present = Attendance::whereDate('date', $today)->where('status', 'present')->count();
            $incomplete = Attendance::whereDate('date', $today)->where('status', 'incomplete')->count();

            return [
                ['label' => 'حاضرون اليوم', 'value' => $present],
                ['label' => 'جلسة مفتوحة', 'value' => $incomplete],
            ];
        }

        $mine = Attendance::where('user_id', $user->id)->whereDate('date', $today)->first();
        $hasOpenSession = false;
        if (Schema::hasTable('attendance_logs')) {
            $hasOpenSession = AttendanceLog::where('user_id', $user->id)
                ->whereDate('date', $today)
                ->whereNull('check_out_at')
                ->exists();
        }
        $checkedIn = $mine && $mine->check_in !== null;

        return [
            ['label' => 'تسجيل حضورك اليوم', 'value' => $checkedIn ? 'نعم' : 'لا'],
            ['label' => 'جلسة حضور نشطة', 'value' => $hasOpenSession ? 'نعم' : 'لا'],
        ];
    }

    private function getModuleStatsWarehouses(): array
    {
        if (! Schema::hasTable('warehouses')) {
            return [];
        }
        $count = \App\Models\Warehouse::count();
        $items = 0;
        if (Schema::hasTable('inventory_items')) {
            $items = \App\Models\InventoryItem::count();
        }

        return [
            ['label' => 'المخازن', 'value' => $count],
            ['label' => 'أصناف', 'value' => $items],
        ];
    }

    private function getModuleStatsAssets(): array
    {
        if (! Schema::hasTable('assets')) {
            return [];
        }
        $total = \App\Models\Asset::count();

        return [['label' => 'إجمالي الأصول', 'value' => $total]];
    }

    private function getModuleStatsTickets(User $user): array
    {
        if (! Schema::hasTable('tickets')) {
            return [];
        }

        $query = $this->ticketDashboardQueryForUser($user);
        $open = (clone $query)->whereIn('status', ['open', 'pending'])->count();
        $total = (clone $query)->count();

        return [
            ['label' => 'مفتوحة', 'value' => $open],
            ['label' => 'إجمالي', 'value' => $total],
        ];
    }

    private function getModuleStatsCalendar(User $user): array
    {
        if (! Schema::hasTable('calendar_events')) {
            return [];
        }

        $query = \App\Models\CalendarEvent::query();
        if (! $user->isSuperAdminOrAdmin()) {
            $query->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhere('is_public', true)
                    ->orWhereJsonContains('attendees', $user->id);
            });
        }

        $today = Carbon::today();
        $upcoming = (clone $query)->where('start_date', '>=', $today)->count();

        return [['label' => 'فعاليات قادمة', 'value' => $upcoming]];
    }

    private function ticketDashboardQueryForUser(?User $user)
    {
        $query = \App\Models\Ticket::query();
        if (! $user instanceof User) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->role === 'client') {
            $clientId = $user->resolveLinkedClientId();
            if ($clientId) {
                return $query->where('client_id', $clientId);
            }

            return $query->where('requester_id', $user->id);
        }

        if ($user->isSuperAdmin() || $user->hasPermission('tickets.view_all')) {
            return $query;
        }

        return $query->where(function ($q) use ($user) {
            $q->where('requester_id', $user->id)
                ->orWhere('assigned_to', $user->id);
        });
    }

    private function getModuleStatsCustodies(): array
    {
        if (! Schema::hasTable('custodies')) {
            return [];
        }
        $row = \App\Models\Custody::selectRaw(
            'COUNT(*) as total, '.
            'SUM(CASE WHEN status IN (?, ?, ?) THEN 1 ELSE 0 END) as open',
            [
                \App\Models\Custody::STATUS_PENDING_ACCOUNTANT_APPROVAL,
                \App\Models\Custody::STATUS_PENDING_ADMIN_APPROVAL,
                \App\Models\Custody::STATUS_APPROVED,
            ]
        )->first();

        return [
            ['label' => 'مفتوحة', 'value' => (int) ($row->open ?? 0)],
            ['label' => 'إجمالي', 'value' => (int) ($row->total ?? 0)],
        ];
    }

    private function getModuleStatsBranches(): array
    {
        if (! Schema::hasTable('branches')) {
            return [];
        }
        $count = \App\Models\Branch::count();

        return [['label' => 'الفروع', 'value' => $count]];
    }

    /** نفس نطاق قائمة العملاء حتى لا تعرض المؤشرات أرقاماً لا يراها المستخدم */
    private function visibleClients(User $user): \Illuminate\Database\Eloquent\Builder
    {
        $query = \App\Models\Client::query();

        return match (true) {
            $user->shouldLimitClientsToWorkAssignments() => $query->whereAccessibleToEmployeeViaProjects($user),
            $user->shouldScopeQueriesToBranch() => $query->where('branch_id', $user->branch_id),
            default => $query,
        };
    }

    private function roleLabel(string $role): string
    {
        return match ($role) {
            'superadmin' => 'مدير عام',
            'admin' => 'مدير النظام',
            'staff' => 'موظف إداري',
            'employee' => 'موظف',
            'client' => 'عميل',
            'partner' => 'شريك',
            'sales' => 'مبيعات',
            'moderator' => 'مشرف تسويق',
            'technical_office' => 'مكتب فني',
            'site_engineer' => 'مهندس موقع',
            'owner_secretary' => 'سكرتيرة المالك',
            'designer_2d' => 'مصمم 2D',
            'designer_3d' => 'مصمم 3D',
            'accountant' => 'محاسب',
            default => 'مستخدم',
        };
    }

    private function employeeStatsForDashboard(User $user): ?array
    {
        if ($user->isSuperAdminOrAdmin()) {
            return null;
        }
        if (! in_array($user->role, ['employee', 'staff'], true)) {
            return null;
        }
        $tasksQuery = Task::query()
            ->where(function ($q) use ($user) {
                $q->where('assigned_to', $user->id)
                    ->orWhereHas('project', function ($q2) use ($user) {
                        $q2->where(function ($q3) use ($user) {
                            $q3->whereHas('teamMembers', fn ($q4) => $q4->where('users.id', $user->id))
                                ->orWhere('project_manager_id', $user->id)
                                ->orWhere('created_by', $user->id);
                        });
                    });
            });
        $year = now()->year;
        $leavesBalance = (int) LeaveBalance::where('user_id', $user->id)->forYear($year)->sum('remaining');
        $leavesPending = (int) Leave::where('user_id', $user->id)->whereIn('status', ['pending', 'under_review'])->count();
        $today = Carbon::today();
        $attendanceRecord = Attendance::where('user_id', $user->id)->whereDate('date', $today)->first();
        $attendanceTodayLabel = null;
        if ($attendanceRecord) {
            $parts = [];
            if ($attendanceRecord->check_in) {
                $parts[] = 'حضور: '.system_time_12($attendanceRecord->check_in);
            }
            if ($attendanceRecord->check_out) {
                $parts[] = 'انصراف: '.system_time_12($attendanceRecord->check_out);
            }
            $attendanceTodayLabel = implode(' — ', $parts) ?: $attendanceRecord->status;
        }

        return [
            'my_tasks_count' => $tasksQuery->count(),
            'my_tasks_completed' => (clone $tasksQuery)->where('status', 'completed')->count(),
            'my_tasks_pending' => (clone $tasksQuery)->whereIn('status', ['todo', 'in_progress'])->count(),
            'attendance_today' => $attendanceTodayLabel,
            'leaves_balance' => $leavesBalance,
            'leaves_pending' => $leavesPending,
        ];
    }

    private function periodLabel(int $durationDays): string
    {
        if ($durationDays === 1) {
            return 'اليوم';
        }
        if ($durationDays === 2) {
            return 'آخر يومين';
        }
        if ($durationDays >= 3 && $durationDays <= 10) {
            return "آخر $durationDays أيام";
        }
        if ($durationDays === 7) {
            return 'آخر أسبوع';
        }
        if ($durationDays === 30) {
            return 'آخر ٣٠ يومًا';
        }

        return "آخر $durationDays يوم";
    }

    private function calculatePoPChange($currTotal, $prevTotal): float
    {
        if ($prevTotal <= 0) {
            return $currTotal > 0 ? 100.0 : 0.0;
        }

        return round((($currTotal - $prevTotal) / abs($prevTotal)) * 100, 1);
    }

    private function clientsStats(User $user, Carbon $end, Carbon $compEnd, callable $calculatePoPChange, bool $canViewClients = true): array
    {
        $stats = ['total_clients' => 0, 'active_clients' => 0, 'inactive_clients' => 0, 'prospect_clients' => 0];
        $change = 0;
        if (! $canViewClients || ! $user->hasPermission('clients.view')) {
            return ['stats' => $stats, 'change' => $change];
        }

        $scoped = function (\Illuminate\Database\Eloquent\Builder $q) use ($user) {
            if ($user->isSuperAdminOrAdmin()) {
                return;
            }
            if ($user->shouldLimitClientsToWorkAssignments()) {
                $q->whereAccessibleToEmployeeViaProjects($user);
            } elseif ($user->shouldScopeQueriesToBranch()) {
                $q->where('branch_id', $user->branch_id);
            }
        };

        $base = Client::query()->where('created_at', '<=', $end);
        $scoped($base);
        $row = $base->selectRaw(
            'COUNT(*) as total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as active, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as inactive, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as prospect',
            ['active', 'inactive', 'prospect']
        )->first();
        $stats = [
            'total_clients' => (int) ($row->total ?? 0),
            'active_clients' => (int) ($row->active ?? 0),
            'inactive_clients' => (int) ($row->inactive ?? 0),
            'prospect_clients' => (int) ($row->prospect ?? 0),
        ];

        $prevQ = Client::query()->where('created_at', '<=', $compEnd);
        $scoped($prevQ);
        $prevTotal = (int) $prevQ->count();
        $change = $calculatePoPChange($stats['total_clients'], $prevTotal);

        return ['stats' => $stats, 'change' => $change];
    }

    private function canReadTenantDailyMetrics(?int $clientId, User $user): bool
    {
        if ($clientId !== null) {
            return false;
        }
        if (! config('dashboard.use_daily_metrics', true)) {
            return false;
        }
        if (! Schema::hasTable('dashboard_daily_metrics')) {
            return false;
        }
        $tid = (int) ($user->tenant_id ?? 0);

        return $tid > 0 && $this->dailyMetricsService->hasTenantData($tid);
    }

    private function canReadTenantDailyTaskCharts(?int $clientId, User $user): bool
    {
        return $this->canReadTenantDailyMetrics($clientId, $user) && $user->isSuperAdminOrAdmin();
    }

    /**
     * @return array<int, array{day: string, count: int}>
     */
    private function weeklyCompletedTaskBuckets(User $user, ?int $clientId, $tasksQuery, Carbon $anchorEnd, int $step, int $durationDays): array
    {
        $tid = (int) ($user->tenant_id ?? 0);
        if ($this->canReadTenantDailyTaskCharts($clientId, $user)) {
            return $this->dailyMetricsService->weeklyCompletedTaskBuckets($tid, $anchorEnd, $step, $durationDays);
        }

        return DashboardPermissionScopedMetrics::weeklyCompletedTaskBuckets($tasksQuery, $anchorEnd, $step, $durationDays);
    }

    private function weeklyOrders(Carbon $end, int $step, int $durationDays, ?int $clientId, User $user): array
    {
        $tid = (int) ($user->tenant_id ?? 0);
        if ($this->canReadTenantDailyMetrics($clientId, $user)) {
            return $this->dailyMetricsService->weeklyInvoiceOrderBuckets($tid, $end, $step, $durationDays);
        }
        if ($clientId === null && config('dashboard.use_financial_rollups', true) && Schema::hasTable('dashboard_daily_rollups')
            && $this->financialRollupService->hasTenantRollupData($tid)) {
            return $this->financialRollupService->weeklyInvoiceOrderBuckets($tid, $end, $step, $durationDays);
        }

        $result = [];
        for ($i = 6; $i >= 0; $i--) {
            $endStep = (clone $end)->subDays($i * $step);
            $startStep = (clone $endStep)->subDays($step - 1);
            $dayLabel = $durationDays > 30 ? $endStep->format('d M') : $endStep->translatedFormat('D');
            $query = \App\Models\Finance\Invoice::whereBetween('created_at', [$startStep->copy()->startOfDay(), $endStep->copy()->endOfDay()]);
            if ($clientId) {
                $query->where('client_id', $clientId);
            }
            $result[] = ['day' => $dayLabel, 'count' => $query->count()];
        }

        return $result;
    }

    private function revenueGrowthChart(Carbon $end, int $step, ?int $clientId, User $user): array
    {
        $tid = (int) ($user->tenant_id ?? 0);
        if ($this->canReadTenantDailyMetrics($clientId, $user)) {
            return $this->dailyMetricsService->revenueGrowthSeries($tid, $end, $step);
        }
        if ($clientId === null && config('dashboard.use_financial_rollups', true) && Schema::hasTable('dashboard_daily_rollups')
            && $this->financialRollupService->hasTenantRollupData($tid)) {
            return $this->financialRollupService->revenueGrowthSeries($tid, $end, $step);
        }

        $result = [];
        for ($i = 6; $i >= 0; $i--) {
            $endStep = (clone $end)->subDays($i * $step);
            $startStep = (clone $endStep)->subDays($step - 1);
            $query = \App\Models\Finance\Payment::whereBetween('payment_date', [$startStep->copy()->startOfDay(), $endStep->copy()->endOfDay()])->where('status', 'completed');
            if ($clientId) {
                $query->whereHas('invoice', fn ($q) => $q->where('client_id', $clientId));
            }
            $result[] = (float) $query->sum('amount');
        }

        return $result;
    }

    private function activeProjectsList($projectsQuery, Carbon $end): array
    {
        return (clone $projectsQuery)
            ->where('status', 'in_progress')
            ->with('client')
            ->where('created_at', '<=', $end)
            ->latest()
            ->limit(6)
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'client_name' => $p->client?->name ?? 'غير محدد',
                'progress' => $p->progress ?? 0,
                'status' => $p->status,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function resolveRecentTransactions(User $user, Carbon $start, Carbon $end, ?int $clientId): array
    {
        $tid = (int) ($user->tenant_id ?? 0);
        if (
            config('dashboard.use_event_feed', true)
            && Schema::hasTable('dashboard_event_feed')
            && $this->eventFeedService->hasAnyForTenant($tid)
        ) {
            $feed = $this->eventFeedService->recentPayments($user, $start, $end, 5);
            if (count($feed) > 0) {
                return $feed;
            }
        }

        return $this->recentTransactionsLegacy($start, $end, $clientId);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function resolveActivityTimeline(User $user, Carbon $start, Carbon $end, bool $canViewProjects, bool $canViewContracts): array
    {
        $tid = (int) ($user->tenant_id ?? 0);
        if (
            config('dashboard.use_event_feed', true)
            && Schema::hasTable('dashboard_event_feed')
            && $this->eventFeedService->hasAnyForTenant($tid)
        ) {
            $feed = $this->eventFeedService->activityTimeline($user, $start, $end, $canViewProjects, $canViewContracts, 8);
            if (count($feed) > 0) {
                return $feed;
            }
        }

        return $this->activityTimelineLegacy($start, $end, $canViewProjects, $canViewContracts);
    }

    private function recentTransactionsLegacy(Carbon $start, Carbon $end, ?int $clientId): array
    {
        $query = \App\Models\Finance\Payment::with(['client', 'invoice']);
        if ($clientId) {
            $query->whereHas('invoice', fn ($q) => $q->where('client_id', $clientId));
        }
        $payments = (clone $query)->whereBetween('payment_date', [$start, $end])->latest('payment_date')->limit(5)->get();
        if ($payments->isEmpty()) {
            $payments = (clone $query)->latest('payment_date')->limit(5)->get();
        }

        return $payments->map(fn ($payment) => [
            'id' => $payment->id,
            'amount' => (float) $payment->amount,
            'client_name' => $payment->client?->name ?? 'غير محدد',
            'invoice_number' => $payment->invoice?->invoice_number ?? 'N/A',
            'payment_date' => $payment->payment_date?->format('d M Y') ?? now()->format('d M Y'),
            'status' => $payment->status,
            'payment_method' => $payment->payment_method,
        ])->values()->all();
    }

    private function activityTimelineLegacy(Carbon $start, Carbon $end, bool $canViewProjects = true, bool $canViewContracts = true): array
    {
        $items = collect();

        $invoices = \App\Models\Finance\Invoice::with('client')
            ->whereBetween('created_at', [$start, $end])
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn ($inv) => [
                'type' => 'invoice',
                'title' => 'فاتورة جديدة: '.($inv->invoice_number ?? 'N/A'),
                'description' => 'فاتورة للعميل: '.($inv->client?->name ?? 'غير محدد'),
                'amount' => (float) $inv->total,
                'date' => $inv->created_at,
                'status' => $inv->status ?? null,
            ]);
        $items = $items->merge($invoices);

        $payments = \App\Models\Finance\Payment::with(['client', 'invoice'])
            ->whereBetween('payment_date', [$start, $end])
            ->where('status', 'completed')
            ->latest('payment_date')
            ->limit(5)
            ->get()
            ->map(fn ($p) => [
                'type' => 'payment',
                'title' => 'دفعة: '.($p->invoice?->invoice_number ?? 'N/A'),
                'description' => 'دفعة من العميل: '.($p->client?->name ?? 'غير محدد'),
                'amount' => (float) $p->amount,
                'date' => $p->payment_date ?? $p->created_at,
                'status' => $p->status ?? null,
            ]);
        $items = $items->merge($payments);

        if ($canViewProjects) {
            $projects = \App\Models\Project::with('client')
                ->whereBetween('created_at', [$start, $end])
                ->latest()
                ->limit(3)
                ->get()
                ->map(fn ($p) => [
                    'type' => 'project',
                    'title' => 'مشروع جديد: '.($p->name ?? 'بدون اسم'),
                    'description' => 'العميل: '.($p->client?->name ?? 'غير محدد'),
                    'amount' => null,
                    'date' => $p->created_at,
                    'status' => $p->status ?? null,
                ]);
        } else {
            $projects = collect();
        }
        $items = $items->merge($projects);

        return $items
            ->sortByDesc(fn ($act) => $act['date']?->getTimestamp() ?? 0)
            ->take(8)
            ->values()
            ->map(fn ($act) => [
                'type' => $act['type'],
                'title' => $act['title'],
                'description' => $act['description'],
                'date' => $act['date'] ? $act['date']->diffForHumans() : '',
                'date_raw' => $act['date'] ? $act['date']->format('Y-m-d H:i') : null,
                'status' => $act['status'] ?? null,
                'amount' => $act['amount'] ?? null,
            ])
            ->values()
            ->all();
    }

    private function salesTrendPoints(Carbon $end, int $durationDays, User $user, ?int $clientId): array
    {
        $tid = (int) ($user->tenant_id ?? 0);
        if ($this->canReadTenantDailyMetrics($clientId, $user)) {
            return $this->dailyMetricsService->salesTrendSeries($tid, $end, $durationDays);
        }
        if ($clientId === null && config('dashboard.use_financial_rollups', true) && Schema::hasTable('dashboard_daily_rollups')
            && $this->financialRollupService->hasTenantRollupData($tid)) {
            return $this->financialRollupService->salesTrendSeries($tid, $end, $durationDays);
        }

        $step = max(1, (int) floor($durationDays / 10));
        $points = [];
        for ($i = 9; $i >= 0; $i--) {
            $d = (clone $end)->subDays($i * $step);
            $q = \App\Models\Finance\Invoice::whereDate('created_at', $d->format('Y-m-d'));
            if ($clientId) {
                $q->where('client_id', $clientId);
            }
            $points[] = (float) $q->sum('total');
        }

        return $points;
    }
}
