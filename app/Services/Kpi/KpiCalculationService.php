<?php

namespace App\Services\Kpi;

use App\Models\Attendance;
use App\Models\EmployeePerformance;
use App\Models\Finance\Expense;
use App\Models\Finance\Invoice;
use App\Models\KPI;
use App\Models\Project;
use App\Models\Task;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Central KPI calculation engine: task overlap windows, HR, finance, projects.
 * All queries rely on tenant global scopes where models use BelongsToTenant.
 */
class KpiCalculationService
{
    public function calculate(KPI $kpi, $startDate = null, $endDate = null): float
    {
        if ($kpi->calculation_type !== 'dynamic' || ! is_array($kpi->calculation_rule)) {
            return 0.0;
        }

        $rule = $kpi->calculation_rule;
        $type = $rule['type'] ?? null;

        return match ($type) {
            'task_completion_percentage' => $this->taskCompletionPercentage($kpi, $startDate, $endDate, $rule),
            'task_count' => $this->taskCount($kpi, $startDate, $endDate, $rule),
            'hr_attendance_rate' => $this->hrAttendanceRate($kpi, $startDate, $endDate, $rule),
            'hr_employee_performance_avg' => $this->hrEmployeePerformanceAvg($kpi, $startDate, $endDate, $rule),
            'finance_invoice_total' => $this->financeInvoiceTotal($kpi, $startDate, $endDate, $rule),
            'finance_expense_total' => $this->financeExpenseTotal($kpi, $startDate, $endDate, $rule),
            'finance_net_profit' => $this->financeNetProfit($kpi, $startDate, $endDate, $rule),
            'project_avg_progress' => $this->projectAvgProgress($kpi, $startDate, $endDate, $rule),
            'project_completion_rate' => $this->projectCompletionRate($kpi, $startDate, $endDate, $rule),
            'project_delayed_count' => $this->projectDelayedCount($kpi, $startDate, $endDate, $rule),
            default => 0.0,
        };
    }

    /**
     * Projects overlapping the optional period (non-cancelled), optionally scoped to one project id.
     */
    protected function baseProjectsQueryForPeriod($startDate, $endDate, array $rule): Builder
    {
        $periodStart = $startDate ? Carbon::parse($startDate)->toDateString() : null;
        $periodEnd = $endDate ? Carbon::parse($endDate)->toDateString() : null;

        $query = Project::query()->whereNotIn('status', ['cancelled']);

        if ($periodStart !== null && $periodEnd !== null) {
            $query->where(function ($q) use ($periodStart, $periodEnd) {
                $q->whereBetween('start_date', [$periodStart, $periodEnd])
                    ->orWhereBetween('end_date', [$periodStart, $periodEnd])
                    ->orWhere(function ($q2) use ($periodStart, $periodEnd) {
                        $q2->where('start_date', '<=', $periodStart)
                            ->where(function ($q3) use ($periodEnd) {
                                $q3->whereNull('end_date')
                                    ->orWhere('end_date', '>=', $periodEnd);
                            });
                    });
            });
        }

        if (! empty($rule['project_id'])) {
            $query->whereKey((int) $rule['project_id']);
        }

        return $query;
    }

    /**
     * Task overlaps [periodStart, periodEnd] when its effective window intersects the period.
     * Effective start: start_date ?? created_at; effective end: due_date ?? completed_at ?? period end.
     */
    protected function constrainTasksToPeriod(Builder $query, ?Carbon $periodStart, ?Carbon $periodEnd): Builder
    {
        if ($periodStart === null && $periodEnd === null) {
            return $query;
        }

        $endBound = $periodEnd?->toDateString();
        $startBound = $periodStart?->toDateString();

        if ($endBound === null && $startBound === null) {
            return $query;
        }

        if ($endBound === null) {
            $endBound = $startBound;
        }
        if ($startBound === null) {
            $startBound = $endBound;
        }

        return $query->whereRaw(
            'COALESCE(DATE(tasks.start_date), DATE(tasks.created_at)) <= ?',
            [$endBound]
        )->whereRaw(
            'COALESCE(DATE(tasks.due_date), DATE(tasks.completed_at), ?) >= ?',
            [$endBound, $startBound]
        );
    }

    protected function baseTaskQuery(KPI $kpi, $startDate, $endDate, array $rule): Builder
    {
        $query = Task::query();
        $periodStart = $startDate ? Carbon::parse($startDate)->startOfDay() : null;
        $periodEnd = $endDate ? Carbon::parse($endDate)->endOfDay() : null;

        $this->constrainTasksToPeriod($query, $periodStart, $periodEnd);

        if ($kpi->department_id) {
            $query->whereHas('assignedUser', function ($q) use ($kpi) {
                $q->where('department_id', $kpi->department_id);
            });
        }

        if (! empty($rule['project_id'])) {
            $query->where('project_id', (int) $rule['project_id']);
        }

        if (isset($rule['status_filter']) && is_array($rule['status_filter']) && $rule['status_filter'] !== []) {
            $query->whereIn('status', $rule['status_filter']);
        }

        return $query;
    }

    protected function taskCompletionPercentage(KPI $kpi, $startDate, $endDate, array $rule): float
    {
        $query = $this->baseTaskQuery($kpi, $startDate, $endDate, $rule);
        $total = (clone $query)->count();
        if ($total === 0) {
            return 0.0;
        }
        $completed = (clone $query)->where('status', 'completed')->count();

        return round(($completed / $total) * 100, 2);
    }

    protected function taskCount(KPI $kpi, $startDate, $endDate, array $rule): float
    {
        return (float) $this->baseTaskQuery($kpi, $startDate, $endDate, $rule)->count();
    }

    protected function hrAttendanceRate(KPI $kpi, $startDate, $endDate, array $rule): float
    {
        $periodStart = $startDate ? Carbon::parse($startDate)->toDateString() : null;
        $periodEnd = $endDate ? Carbon::parse($endDate)->toDateString() : null;

        if ($periodStart === null || $periodEnd === null) {
            return 0.0;
        }

        $query = Attendance::query()
            ->whereBetween('date', [$periodStart, $periodEnd]);

        if ($kpi->department_id) {
            $query->whereHas('user', function ($q) use ($kpi) {
                $q->where('department_id', $kpi->department_id);
            });
        }

        $includeIncomplete = (bool) ($rule['count_incomplete_as_present'] ?? true);
        $denominatorStatuses = $includeIncomplete
            ? ['present', 'absent', 'incomplete']
            : ['present', 'absent'];

        $query->whereIn('status', $denominatorStatuses);

        $total = (clone $query)->count();
        if ($total === 0) {
            return 0.0;
        }

        $presentQuery = Attendance::query()
            ->whereBetween('date', [$periodStart, $periodEnd])
            ->where(function ($q) use ($includeIncomplete) {
                $q->where('status', 'present');
                if ($includeIncomplete) {
                    $q->orWhere('status', 'incomplete');
                }
            });

        if ($kpi->department_id) {
            $presentQuery->whereHas('user', function ($q) use ($kpi) {
                $q->where('department_id', $kpi->department_id);
            });
        }

        $present = $presentQuery->count();

        return round(($present / $total) * 100, 2);
    }

    protected function hrEmployeePerformanceAvg(KPI $kpi, $startDate, $endDate, array $rule): float
    {
        $periodStart = $startDate ? Carbon::parse($startDate)->startOfMonth() : null;
        $periodEnd = $endDate ? Carbon::parse($endDate)->endOfMonth() : null;

        if ($periodStart === null || $periodEnd === null) {
            return 0.0;
        }

        $startYm = $periodStart->year * 100 + $periodStart->month;
        $endYm = $periodEnd->year * 100 + $periodEnd->month;

        $query = EmployeePerformance::query()
            ->whereRaw('(`year` * 100 + `month`) >= ?', [$startYm])
            ->whereRaw('(`year` * 100 + `month`) <= ?', [$endYm]);

        if ($kpi->department_id) {
            $query->whereHas('user', function ($q) use ($kpi) {
                $q->where('department_id', $kpi->department_id);
            });
        }

        $field = in_array($rule['metric'] ?? 'performance_score', ['performance_score', 'attendance_percentage'], true)
            ? $rule['metric']
            : 'performance_score';

        $avg = $query->avg($field);

        return round((float) ($avg ?? 0), 2);
    }

    protected function financeInvoiceTotal(KPI $kpi, $startDate, $endDate, array $rule): float
    {
        $periodStart = $startDate ? Carbon::parse($startDate)->toDateString() : null;
        $periodEnd = $endDate ? Carbon::parse($endDate)->toDateString() : null;

        if ($periodStart === null || $periodEnd === null) {
            return 0.0;
        }

        $query = Invoice::query()
            ->whereBetween('invoice_date', [$periodStart, $periodEnd])
            ->whereNotIn('status', ['draft', 'cancelled']);

        $statuses = $rule['invoice_statuses'] ?? null;
        if (is_array($statuses) && $statuses !== []) {
            $query->whereIn('status', $statuses);
        }

        if (! empty($rule['project_id'])) {
            $query->where('project_id', (int) $rule['project_id']);
        }

        return round((float) $query->sum(DB::raw('total * exchange_rate')), 2);
    }

    protected function financeExpenseTotal(KPI $kpi, $startDate, $endDate, array $rule): float
    {
        $periodStart = $startDate ? Carbon::parse($startDate)->toDateString() : null;
        $periodEnd = $endDate ? Carbon::parse($endDate)->toDateString() : null;

        if ($periodStart === null || $periodEnd === null) {
            return 0.0;
        }

        $query = Expense::query()
            ->whereBetween('expense_date', [$periodStart, $periodEnd])
            ->whereIn('status', $rule['expense_statuses'] ?? ['approved', 'paid']);

        if ($kpi->department_id) {
            $query->where('department_id', $kpi->department_id);
        }

        if (! empty($rule['project_id'])) {
            $query->where('project_id', (int) $rule['project_id']);
        }

        return round((float) $query->sum(DB::raw('amount * exchange_rate')), 2);
    }

    /**
     * Revenue (invoiced) minus expenses over the same window and filters — real P&L proxy, not accounting net income.
     */
    protected function financeNetProfit(KPI $kpi, $startDate, $endDate, array $rule): float
    {
        $revenue = $this->financeInvoiceTotal($kpi, $startDate, $endDate, $rule);
        $expenses = $this->financeExpenseTotal($kpi, $startDate, $endDate, $rule);

        return round($revenue - $expenses, 2);
    }

    protected function projectAvgProgress(KPI $kpi, $startDate, $endDate, array $rule): float
    {
        $query = $this->baseProjectsQueryForPeriod($startDate, $endDate, $rule);
        $avg = $query->avg('progress');

        return round((float) ($avg ?? 0), 2);
    }

    /**
     * Share of non-cancelled projects in scope whose status is completed (0–100).
     */
    protected function projectCompletionRate(KPI $kpi, $startDate, $endDate, array $rule): float
    {
        $query = $this->baseProjectsQueryForPeriod($startDate, $endDate, $rule);
        $total = (clone $query)->count();
        if ($total === 0) {
            return 0.0;
        }
        $completed = (clone $query)->where('status', 'completed')->count();

        return round(($completed / $total) * 100, 2);
    }

    protected function projectDelayedCount(KPI $kpi, $startDate, $endDate, array $rule): float
    {
        $asOf = $endDate ? Carbon::parse($endDate)->toDateString() : Carbon::today()->toDateString();

        $query = Project::query()
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->whereNotNull('end_date')
            ->whereDate('end_date', '<', $asOf);

        if ($startDate) {
            $query->whereDate('end_date', '>=', Carbon::parse($startDate)->toDateString());
        }

        if (! empty($rule['project_id'])) {
            $query->whereKey((int) $rule['project_id']);
        }

        return (float) $query->count();
    }

    public function performanceRatio(float $currentValue, float $targetValue, KPI $kpi): float
    {
        if ($targetValue <= 0) {
            return 0.0;
        }

        $rule = is_array($kpi->calculation_rule) ? $kpi->calculation_rule : [];
        $direction = $rule['performance_direction'] ?? 'higher_is_better';

        if ($direction === 'lower_is_better') {
            $safeCurrent = max($currentValue, 0.0001);

            return min(300.0, ($targetValue / $safeCurrent) * 100);
        }

        return ($currentValue / $targetValue) * 100;
    }

    public function performanceStatusFromRatio(float $ratioPercent): string
    {
        if ($ratioPercent >= 100) {
            return 'on_track';
        }
        if ($ratioPercent >= 80) {
            return 'at_risk';
        }

        return 'off_track';
    }
}
