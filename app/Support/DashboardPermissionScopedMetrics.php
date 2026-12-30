<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Batched aggregates on permission-scoped Eloquent builders (filters unchanged).
 */
final class DashboardPermissionScopedMetrics
{
    public static function sqlDateOfDatetimeColumn(string $column): string
    {
        return DB::getDriverName() === 'sqlite'
            ? "date({$column})"
            : "DATE({$column})";
    }

    /**
     * @return array{
     *   projectsStats: array,
     *   activeProjectsChange: float,
     *   completedFilesAtEnd: int,
     *   completedInPeriod: int,
     *   completedPrevPeriod: int
     * }
     */
    public static function projectAggregates(
        Builder $projectsQuery,
        Carbon $end,
        Carbon $compEnd,
        Carbon $start,
        Carbon $compStart,
        callable $calculatePoPChange
    ): array {
        $e = $end->copy();
        $ce = $compEnd->copy();
        $s = $start->copy();
        $cs = $compStart->copy();

        $row = (clone $projectsQuery)->selectRaw(
            'COUNT(CASE WHEN created_at <= ? THEN 1 END) as total_projects, '.
            "SUM(CASE WHEN created_at <= ? AND status = 'in_progress' THEN 1 ELSE 0 END) as active_projects, ".
            "SUM(CASE WHEN created_at <= ? AND status = 'completed' THEN 1 ELSE 0 END) as completed_projects, ".
            "SUM(CASE WHEN created_at <= ? AND status = 'on_hold' THEN 1 ELSE 0 END) as on_hold_projects, ".
            "SUM(CASE WHEN status = 'in_progress' AND created_at <= ? THEN 1 ELSE 0 END) as in_prog_at_end, ".
            "SUM(CASE WHEN status = 'in_progress' AND created_at <= ? THEN 1 ELSE 0 END) as in_prog_at_comp, ".
            "SUM(CASE WHEN status = 'completed' AND updated_at <= ? THEN 1 ELSE 0 END) as completed_files_at_end, ".
            'SUM(CASE WHEN status = ? AND updated_at >= ? AND updated_at <= ? THEN 1 ELSE 0 END) as completed_in_period, '.
            'SUM(CASE WHEN status = ? AND updated_at >= ? AND updated_at <= ? THEN 1 ELSE 0 END) as completed_prev_period',
            [
                $e, $e, $e, $e, $e, $ce, $e,
                'completed', $s, $e,
                'completed', $cs, $ce,
            ]
        )->first();

        $projectsStats = [
            'total_projects' => (int) ($row->total_projects ?? 0),
            'active_projects' => (int) ($row->active_projects ?? 0),
            'completed_projects' => (int) ($row->completed_projects ?? 0),
            'on_hold_projects' => (int) ($row->on_hold_projects ?? 0),
        ];

        $activeProjectsChange = $calculatePoPChange(
            (int) ($row->in_prog_at_end ?? 0),
            (int) ($row->in_prog_at_comp ?? 0)
        );

        return [
            'projectsStats' => $projectsStats,
            'activeProjectsChange' => $activeProjectsChange,
            'completedFilesAtEnd' => (int) ($row->completed_files_at_end ?? 0),
            'completedInPeriod' => (int) ($row->completed_in_period ?? 0),
            'completedPrevPeriod' => (int) ($row->completed_prev_period ?? 0),
        ];
    }

    /**
     * Period + PoP only (base project counts supplied by work read model).
     *
     * @return array{
     *   activeProjectsChange: float,
     *   completedFilesAtEnd: int,
     *   completedInPeriod: int,
     *   completedPrevPeriod: int
     * }
     */
    public static function projectPoPAndPeriodMetrics(
        Builder $projectsQuery,
        Carbon $end,
        Carbon $compEnd,
        Carbon $start,
        Carbon $compStart,
        callable $calculatePoPChange
    ): array {
        $e = $end->copy();
        $ce = $compEnd->copy();
        $s = $start->copy();
        $cs = $compStart->copy();

        $row = (clone $projectsQuery)->selectRaw(
            "SUM(CASE WHEN status = 'in_progress' AND created_at <= ? THEN 1 ELSE 0 END) as in_prog_at_end, ".
            "SUM(CASE WHEN status = 'in_progress' AND created_at <= ? THEN 1 ELSE 0 END) as in_prog_at_comp, ".
            "SUM(CASE WHEN status = 'completed' AND updated_at <= ? THEN 1 ELSE 0 END) as completed_files_at_end, ".
            'SUM(CASE WHEN status = ? AND updated_at >= ? AND updated_at <= ? THEN 1 ELSE 0 END) as completed_in_period, '.
            'SUM(CASE WHEN status = ? AND updated_at >= ? AND updated_at <= ? THEN 1 ELSE 0 END) as completed_prev_period',
            [$e, $ce, $e, 'completed', $s, $e, 'completed', $cs, $ce]
        )->first();

        return [
            'activeProjectsChange' => $calculatePoPChange(
                (int) ($row->in_prog_at_end ?? 0),
                (int) ($row->in_prog_at_comp ?? 0)
            ),
            'completedFilesAtEnd' => (int) ($row->completed_files_at_end ?? 0),
            'completedInPeriod' => (int) ($row->completed_in_period ?? 0),
            'completedPrevPeriod' => (int) ($row->completed_prev_period ?? 0),
        ];
    }

    /**
     * @return array{
     *   tasksStats: array,
     *   pendingTasksChange: float,
     *   completedTasksChange: float
     * }
     */
    public static function taskAggregates(
        Builder $tasksQuery,
        Carbon $end,
        Carbon $compEnd,
        callable $calculatePoPChange
    ): array {
        $e = $end->copy();
        $ce = $compEnd->copy();

        $row = (clone $tasksQuery)->selectRaw(
            'COUNT(*) as total_tasks, '.
            'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending_tasks, '.
            'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as in_progress_tasks, '.
            'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed_tasks, '.
            'SUM(CASE WHEN status = ? AND created_at <= ? THEN 1 ELSE 0 END) as todo_at_end, '.
            'SUM(CASE WHEN status = ? AND created_at <= ? THEN 1 ELSE 0 END) as todo_at_comp, '.
            'SUM(CASE WHEN status = ? AND updated_at <= ? THEN 1 ELSE 0 END) as completed_at_end, '.
            'SUM(CASE WHEN status = ? AND updated_at <= ? THEN 1 ELSE 0 END) as completed_at_comp',
            [
                'todo', 'in_progress', 'completed',
                'todo', $e,
                'todo', $ce,
                'completed', $e,
                'completed', $ce,
            ]
        )->first();

        $tasksStats = [
            'total_tasks' => (int) ($row->total_tasks ?? 0),
            'pending_tasks' => (int) ($row->pending_tasks ?? 0),
            'in_progress_tasks' => (int) ($row->in_progress_tasks ?? 0),
            'completed_tasks' => (int) ($row->completed_tasks ?? 0),
        ];

        return [
            'tasksStats' => $tasksStats,
            'pendingTasksChange' => $calculatePoPChange(
                (int) ($row->todo_at_end ?? 0),
                (int) ($row->todo_at_comp ?? 0)
            ),
            'completedTasksChange' => $calculatePoPChange(
                (int) ($row->completed_at_end ?? 0),
                (int) ($row->completed_at_comp ?? 0)
            ),
        ];
    }

    /**
     * PoP-only when base task counts come from work read model.
     *
     * @return array{pendingTasksChange: float, completedTasksChange: float}
     */
    public static function taskPoPMetrics(
        Builder $tasksQuery,
        Carbon $end,
        Carbon $compEnd,
        callable $calculatePoPChange
    ): array {
        $e = $end->copy();
        $ce = $compEnd->copy();

        $row = (clone $tasksQuery)->selectRaw(
            'SUM(CASE WHEN status = ? AND created_at <= ? THEN 1 ELSE 0 END) as todo_at_end, '.
            'SUM(CASE WHEN status = ? AND created_at <= ? THEN 1 ELSE 0 END) as todo_at_comp, '.
            'SUM(CASE WHEN status = ? AND updated_at <= ? THEN 1 ELSE 0 END) as completed_at_end, '.
            'SUM(CASE WHEN status = ? AND updated_at <= ? THEN 1 ELSE 0 END) as completed_at_comp',
            [
                'todo', $e,
                'todo', $ce,
                'completed', $e,
                'completed', $ce,
            ]
        )->first();

        return [
            'pendingTasksChange' => $calculatePoPChange(
                (int) ($row->todo_at_end ?? 0),
                (int) ($row->todo_at_comp ?? 0)
            ),
            'completedTasksChange' => $calculatePoPChange(
                (int) ($row->completed_at_end ?? 0),
                (int) ($row->completed_at_comp ?? 0)
            ),
        ];
    }

    /**
     * @return array{
     *   contractsStats: array,
     *   activeContractsChange: float,
     *   totalRevenue: float,
     *   totalRevenueChange: float
     * }
     */
    public static function contractAggregates(
        Builder $contractsQuery,
        Carbon $end,
        Carbon $compEnd,
        callable $calculatePoPChange
    ): array {
        $e = $end->copy();
        $ce = $compEnd->copy();

        $row = (clone $contractsQuery)->selectRaw(
            'COUNT(CASE WHEN created_at <= ? THEN 1 END) as total_contracts, '.
            "SUM(CASE WHEN created_at <= ? AND status = 'active' THEN 1 ELSE 0 END) as active_contracts, ".
            "SUM(CASE WHEN created_at <= ? AND status = 'expired' THEN 1 ELSE 0 END) as expired_contracts, ".
            "COALESCE(SUM(CASE WHEN created_at <= ? AND status = 'active' THEN value ELSE 0 END), 0) as revenue_row, ".
            "SUM(CASE WHEN status = 'active' AND created_at <= ? THEN 1 ELSE 0 END) as active_cnt_end, ".
            "SUM(CASE WHEN status = 'active' AND created_at <= ? THEN 1 ELSE 0 END) as active_cnt_comp, ".
            "COALESCE(SUM(CASE WHEN status = 'active' AND created_at <= ? THEN value ELSE 0 END), 0) as rev_end, ".
            "COALESCE(SUM(CASE WHEN status = 'active' AND created_at <= ? THEN value ELSE 0 END), 0) as rev_comp",
            [$e, $e, $e, $e, $e, $ce, $e, $ce]
        )->first();

        $contractsStats = [
            'total_contracts' => (int) ($row->total_contracts ?? 0),
            'active_contracts' => (int) ($row->active_contracts ?? 0),
            'expired_contracts' => (int) ($row->expired_contracts ?? 0),
            'total_revenue' => (float) ($row->revenue_row ?? 0),
        ];

        $activeContractsChange = $calculatePoPChange(
            (int) ($row->active_cnt_end ?? 0),
            (int) ($row->active_cnt_comp ?? 0)
        );

        $totalRevenue = (float) ($row->rev_end ?? 0);
        $prevRevenue = (float) ($row->rev_comp ?? 0);

        return [
            'contractsStats' => $contractsStats,
            'activeContractsChange' => $activeContractsChange,
            'totalRevenue' => $totalRevenue,
            'totalRevenueChange' => $calculatePoPChange($totalRevenue, $prevRevenue),
        ];
    }

    /**
     * Contract PoP + revenue windows only (counts from work read model).
     *
     * @return array{
     *   activeContractsChange: float,
     *   totalRevenue: float,
     *   totalRevenueChange: float
     * }
     */
    public static function contractPoPAndRevenueMetrics(
        Builder $contractsQuery,
        Carbon $end,
        Carbon $compEnd,
        callable $calculatePoPChange
    ): array {
        $e = $end->copy();
        $ce = $compEnd->copy();

        $row = (clone $contractsQuery)->selectRaw(
            "SUM(CASE WHEN status = 'active' AND created_at <= ? THEN 1 ELSE 0 END) as active_cnt_end, ".
            "SUM(CASE WHEN status = 'active' AND created_at <= ? THEN 1 ELSE 0 END) as active_cnt_comp, ".
            "COALESCE(SUM(CASE WHEN status = 'active' AND created_at <= ? THEN value ELSE 0 END), 0) as rev_end, ".
            "COALESCE(SUM(CASE WHEN status = 'active' AND created_at <= ? THEN value ELSE 0 END), 0) as rev_comp",
            [$e, $ce, $e, $ce]
        )->first();

        $totalRevenue = (float) ($row->rev_end ?? 0);
        $prevRevenue = (float) ($row->rev_comp ?? 0);

        return [
            'activeContractsChange' => $calculatePoPChange(
                (int) ($row->active_cnt_end ?? 0),
                (int) ($row->active_cnt_comp ?? 0)
            ),
            'totalRevenue' => $totalRevenue,
            'totalRevenueChange' => $calculatePoPChange($totalRevenue, $prevRevenue),
        ];
    }

    /**
     * @return array{totalOrders: int, ordersChange: float, totalSales: float, salesTrendChange: float}
     */
    public static function invoiceOrderSalesPack(
        Builder $invoiceScopeForEnd,
        Builder $invoiceScopeForComp,
        callable $calculatePoPChange
    ): array {
        $endRow = (clone $invoiceScopeForEnd)->selectRaw(
            'COUNT(*) as cnt, COALESCE(SUM(total * exchange_rate), 0) as sales_sum'
        )->first();
        $compRow = (clone $invoiceScopeForComp)->selectRaw(
            'COUNT(*) as cnt, COALESCE(SUM(total * exchange_rate), 0) as sales_sum'
        )->first();

        $totalOrders = (int) ($endRow->cnt ?? 0);
        $totalSales = (float) ($endRow->sales_sum ?? 0);

        return [
            'totalOrders' => $totalOrders,
            'ordersChange' => $calculatePoPChange($totalOrders, (int) ($compRow->cnt ?? 0)),
            'totalSales' => $totalSales,
            'salesTrendChange' => $calculatePoPChange($totalSales, (float) ($compRow->sales_sum ?? 0)),
        ];
    }

    /**
     * @return array{revenueGrowthValue: float, revenueGrowthChange: float}
     */
    public static function paymentRevenuePack(
        Builder $paymentScopeForEnd,
        Builder $paymentScopeForComp,
        callable $calculatePoPChange
    ): array {
        $curr = (float) (clone $paymentScopeForEnd)->sum(\Illuminate\Support\Facades\DB::raw('amount * exchange_rate'));
        $prev = (float) (clone $paymentScopeForComp)->sum(\Illuminate\Support\Facades\DB::raw('amount * exchange_rate'));

        return [
            'revenueGrowthValue' => $curr,
            'revenueGrowthChange' => $calculatePoPChange($curr, $prev),
        ];
    }

    /**
     * @return array<int, array{day: string, count: int}>
     */
    public static function weeklyCompletedTaskBuckets(Builder $tasksQuery, Carbon $anchorEnd, int $step, int $durationDays): array
    {
        $ranges = [];
        $globalMin = null;
        $globalMax = null;
        for ($i = 6; $i >= 0; $i--) {
            $endStep = (clone $anchorEnd)->subDays($i * $step);
            $startStep = (clone $endStep)->subDays($step - 1);
            $dayLabel = $durationDays > 30 ? $endStep->format('d M') : $endStep->translatedFormat('D');
            $s = $startStep->copy()->startOfDay();
            $e = $endStep->copy()->endOfDay();
            $ranges[] = ['start' => $s, 'end' => $e, 'label' => $dayLabel];
            if ($globalMin === null || $s->lt($globalMin)) {
                $globalMin = $s->copy();
            }
            if ($globalMax === null || $e->gt($globalMax)) {
                $globalMax = $e->copy();
            }
        }

        $dateExpr = self::sqlDateOfDatetimeColumn('updated_at');
        $rows = (clone $tasksQuery)
            ->where('status', 'completed')
            ->whereBetween('updated_at', [$globalMin, $globalMax])
            ->selectRaw("{$dateExpr} as d, COUNT(*) as c")
            ->groupBy(DB::raw($dateExpr))
            ->pluck('c', 'd');

        $byDay = [];
        foreach ($rows as $d => $c) {
            $key = is_string($d) ? substr($d, 0, 10) : Carbon::parse($d)->format('Y-m-d');
            $byDay[$key] = (int) $c;
        }

        $out = [];
        foreach ($ranges as $range) {
            $cnt = 0;
            $c = $range['start']->copy()->startOfDay();
            $last = $range['end']->copy()->startOfDay();
            while ($c->lte($last)) {
                $cnt += $byDay[$c->format('Y-m-d')] ?? 0;
                $c->addDay();
            }
            $out[] = ['day' => $range['label'], 'count' => $cnt];
        }

        return $out;
    }
}
