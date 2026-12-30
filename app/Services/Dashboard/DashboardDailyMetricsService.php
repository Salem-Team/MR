<?php

namespace App\Services\Dashboard;

use App\Models\DashboardDailyMetric;
use App\Models\Finance\Invoice;
use App\Models\Finance\Payment;
use App\Models\Task;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Unified per-day time series for dashboard charts (tasks + invoice/payment aggregates).
 * Tenant-wide rows only — same RBAC gate as financial rollups (no client portal).
 */
class DashboardDailyMetricsService
{
    public function hasTenantData(int $tenantId): bool
    {
        if (! Schema::hasTable('dashboard_daily_metrics')) {
            return false;
        }

        return DashboardDailyMetric::query()->where('tenant_id', $tenantId)->exists();
    }

    /**
     * Full rebuild for one or all tenants (GROUP BY day — no per-row loops).
     */
    public function rebuild(?int $historyDays = null, ?int $onlyTenantId = null): void
    {
        if (! Schema::hasTable('dashboard_daily_metrics')) {
            return;
        }

        $days = max(30, (int) ($historyDays ?? config('dashboard.daily_metrics_history_days', 120)));
        $cutoff = now()->subDays($days)->startOfDay();

        $tenantExprInv = Schema::hasColumn('invoices', 'tenant_id')
            ? 'COALESCE(tenant_id, 0)'
            : '0';
        $tenantExprPay = Schema::hasColumn('payments', 'tenant_id')
            ? 'COALESCE(tenant_id, 0)'
            : '0';
        $tenantExprTask = Schema::hasColumn('tasks', 'tenant_id')
            ? 'COALESCE(tenant_id, 0)'
            : '0';

        $dateColInv = $this->dateSqlColumn('created_at');
        $dateColPay = Schema::hasColumn('payments', 'payment_date')
            ? $this->dateSqlColumn('payment_date')
            : $this->dateSqlColumn('created_at');
        $dateColTask = $this->dateSqlColumn('updated_at');

        $invoiceAgg = DB::table('invoices')
            ->whereNull('deleted_at')
            ->where('created_at', '>=', $cutoff)
            ->when($onlyTenantId !== null, fn ($q) => $q->where('tenant_id', $onlyTenantId))
            ->selectRaw("{$tenantExprInv} as tenant_id")
            ->selectRaw("{$dateColInv} as stat_date")
            ->selectRaw('COUNT(*) as invoices_created_count')
            ->selectRaw('COALESCE(SUM(total * exchange_rate), 0) as invoices_total')
            ->groupBy(DB::raw($tenantExprInv), DB::raw($dateColInv));

        $paymentQ = DB::table('payments')
            ->whereNull('deleted_at')
            ->where('status', 'completed');

        if (Schema::hasColumn('payments', 'payment_date')) {
            $paymentQ->whereNotNull('payment_date')
                ->where('payment_date', '>=', $cutoff->toDateString());
        } else {
            $paymentQ->where('created_at', '>=', $cutoff);
        }

        $paymentAgg = $paymentQ
            ->when($onlyTenantId !== null, fn ($q) => $q->where('tenant_id', $onlyTenantId))
            ->selectRaw("{$tenantExprPay} as tenant_id")
            ->selectRaw("{$dateColPay} as stat_date")
            ->selectRaw('COALESCE(SUM(amount * exchange_rate), 0) as payments_total')
            ->groupBy(DB::raw($tenantExprPay), DB::raw($dateColPay));

        $taskAgg = DB::table('tasks')
            ->whereNull('deleted_at')
            ->where('status', 'completed')
            ->where('updated_at', '>=', $cutoff)
            ->when($onlyTenantId !== null, fn ($q) => $q->where('tenant_id', $onlyTenantId))
            ->selectRaw("{$tenantExprTask} as tenant_id")
            ->selectRaw("{$dateColTask} as stat_date")
            ->selectRaw('COUNT(*) as tasks_completed_count')
            ->groupBy(DB::raw($tenantExprTask), DB::raw($dateColTask));

        $merged = [];

        foreach ($invoiceAgg->get() as $row) {
            $key = $this->mergeKey($row->tenant_id, $row->stat_date);
            $merged[$key] = $this->emptyRow((int) $row->tenant_id, $this->normalizeStatDate($row->stat_date));
            $merged[$key]['invoices_created_count'] = (int) $row->invoices_created_count;
            $merged[$key]['invoices_total'] = (float) $row->invoices_total;
        }

        foreach ($paymentAgg->get() as $row) {
            $key = $this->mergeKey($row->tenant_id, $row->stat_date);
            if (! isset($merged[$key])) {
                $merged[$key] = $this->emptyRow((int) $row->tenant_id, $this->normalizeStatDate($row->stat_date));
            }
            $pt = (float) $row->payments_total;
            $merged[$key]['payments_total'] = $pt;
            $merged[$key]['revenue_sum'] = $pt;
        }

        foreach ($taskAgg->get() as $row) {
            $key = $this->mergeKey($row->tenant_id, $row->stat_date);
            if (! isset($merged[$key])) {
                $merged[$key] = $this->emptyRow((int) $row->tenant_id, $this->normalizeStatDate($row->stat_date));
            }
            $merged[$key]['tasks_completed_count'] = (int) $row->tasks_completed_count;
        }

        foreach (array_chunk(array_values($merged), 200) as $chunk) {
            DashboardDailyMetric::query()->upsert(
                $chunk,
                ['tenant_id', 'stat_date'],
                [
                    'tasks_completed_count',
                    'invoices_created_count',
                    'invoices_total',
                    'payments_total',
                    'revenue_sum',
                    'updated_at',
                ]
            );
        }
    }

    public function recordTaskStatusChange(Task $task, ?string $previousStatus): void
    {
        if (! Schema::hasTable('dashboard_daily_metrics') || ! config('dashboard.use_daily_metrics', true)) {
            return;
        }
        $tid = (int) ($task->tenant_id ?? 0);
        if ($tid <= 0) {
            return;
        }

        $new = $task->status;

        if ($task->wasRecentlyCreated) {
            if ($new === 'completed') {
                $day = $this->dayStringFromModelDate($task->updated_at);
                $this->bump($tid, $day, ['tasks_completed_count' => 1]);
            }

            return;
        }

        $prev = $previousStatus ?? $task->getOriginal('status');

        if ($prev === $new) {
            return;
        }

        if ($prev === 'completed' && $new !== 'completed') {
            $day = $this->dayStringFromModelDate($task->getOriginal('updated_at') ?? $task->updated_at);
            $this->bump($tid, $day, ['tasks_completed_count' => -1]);
        }

        if ($new === 'completed' && $prev !== 'completed') {
            $day = $this->dayStringFromModelDate($task->updated_at);
            $this->bump($tid, $day, ['tasks_completed_count' => 1]);
        }
    }

    public function recordCompletedTaskHidden(Task $task): void
    {
        if (! Schema::hasTable('dashboard_daily_metrics') || ! config('dashboard.use_daily_metrics', true)) {
            return;
        }
        if ($task->status !== 'completed') {
            return;
        }
        $tid = (int) ($task->tenant_id ?? 0);
        if ($tid <= 0) {
            return;
        }
        $day = $this->dayStringFromModelDate($task->updated_at);
        $this->bump($tid, $day, ['tasks_completed_count' => -1]);
    }

    public function recordCompletedTaskRestored(Task $task): void
    {
        if (! Schema::hasTable('dashboard_daily_metrics') || ! config('dashboard.use_daily_metrics', true)) {
            return;
        }
        if ($task->status !== 'completed') {
            return;
        }
        $tid = (int) ($task->tenant_id ?? 0);
        if ($tid <= 0) {
            return;
        }
        $day = $this->dayStringFromModelDate($task->updated_at);
        $this->bump($tid, $day, ['tasks_completed_count' => 1]);
    }

    public function recordInvoiceChange(?Invoice $before, Invoice $after): void
    {
        if (! Schema::hasTable('dashboard_daily_metrics') || ! config('dashboard.use_daily_metrics', true)) {
            return;
        }
        $tid = (int) ($after->tenant_id ?? 0);
        if ($tid <= 0) {
            return;
        }

        $visibleAfter = $after->deleted_at === null;
        $visibleBefore = $before === null ? false : $before->deleted_at === null;

        $amtAfter = (float) $after->toEgp($after->total);
        $amtBefore = (float) $before?->toEgp($before->total);
        $dayAfter = $this->dayStringFromModelDate($after->created_at);
        $dayBefore = $before ? $this->dayStringFromModelDate($before->created_at) : $dayAfter;

        if (! $visibleBefore && $visibleAfter) {
            $this->bump($tid, $dayAfter, [
                'invoices_created_count' => 1,
                'invoices_total' => $amtAfter,
            ]);

            return;
        }

        if ($visibleBefore && ! $visibleAfter) {
            $this->bump($tid, $dayBefore, [
                'invoices_created_count' => -1,
                'invoices_total' => -$amtBefore,
            ]);

            return;
        }

        if ($visibleBefore && $visibleAfter) {
            if ($dayBefore !== $dayAfter) {
                $this->bump($tid, $dayBefore, [
                    'invoices_created_count' => -1,
                    'invoices_total' => -$amtBefore,
                ]);
                $this->bump($tid, $dayAfter, [
                    'invoices_created_count' => 1,
                    'invoices_total' => $amtAfter,
                ]);
            } else {
                $delta = $amtAfter - $amtBefore;
                if (abs($delta) > 0.00001) {
                    $this->bump($tid, $dayAfter, ['invoices_total' => $delta]);
                }
            }
        }
    }

    public function recordPaymentChange(?Payment $before, Payment $after): void
    {
        if (! Schema::hasTable('dashboard_daily_metrics') || ! config('dashboard.use_daily_metrics', true)) {
            return;
        }
        $tid = (int) ($after->tenant_id ?? 0);
        if ($tid <= 0) {
            return;
        }

        $prevStatus = $before?->status;
        $newStatus = $after->status;
        $prevAmt = (float) $before?->toEgp($before->amount);
        $newAmt = (float) $after->toEgp($after->amount);

        $dayAfter = $this->paymentDay($after);
        $dayBefore = $before ? $this->paymentDay($before) : $dayAfter;

        $wasCompleted = $prevStatus === 'completed';
        $isCompleted = $newStatus === 'completed';

        $visibleAfter = $after->deleted_at === null;
        $visibleBefore = $before === null ? false : $before->deleted_at === null;

        if (! $visibleBefore && $visibleAfter && $isCompleted) {
            $this->bump($tid, $dayAfter, [
                'payments_total' => $newAmt,
                'revenue_sum' => $newAmt,
            ]);

            return;
        }

        if ($visibleBefore && ! $visibleAfter && $wasCompleted) {
            $this->bump($tid, $dayBefore, [
                'payments_total' => -$prevAmt,
                'revenue_sum' => -$prevAmt,
            ]);

            return;
        }

        if ($visibleBefore && $visibleAfter) {
            if ($wasCompleted && ! $isCompleted) {
                $this->bump($tid, $dayBefore, [
                    'payments_total' => -$prevAmt,
                    'revenue_sum' => -$prevAmt,
                ]);
            }
            if (! $wasCompleted && $isCompleted) {
                $this->bump($tid, $dayAfter, [
                    'payments_total' => $newAmt,
                    'revenue_sum' => $newAmt,
                ]);
            }
            if ($wasCompleted && $isCompleted) {
                if ($dayBefore !== $dayAfter) {
                    $this->bump($tid, $dayBefore, [
                        'payments_total' => -$prevAmt,
                        'revenue_sum' => -$prevAmt,
                    ]);
                    $this->bump($tid, $dayAfter, [
                        'payments_total' => $newAmt,
                        'revenue_sum' => $newAmt,
                    ]);
                } else {
                    $delta = $newAmt - $prevAmt;
                    if (abs($delta) > 0.00001) {
                        $this->bump($tid, $dayAfter, [
                            'payments_total' => $delta,
                            'revenue_sum' => $delta,
                        ]);
                    }
                }
            }
        }
    }

    /**
     * @return array<int, array{day: string, count: int}>
     */
    public function weeklyInvoiceOrderBuckets(int $tenantId, Carbon $end, int $step, int $durationDays): array
    {
        $maps = $this->cachedMaps($tenantId, $end, $step);

        return $this->buildWeeklyBuckets($end, $step, $durationDays, $maps['invoice_counts']);
    }

    /**
     * @return array<int, float>
     */
    public function revenueGrowthSeries(int $tenantId, Carbon $end, int $step): array
    {
        $maps = $this->cachedMaps($tenantId, $end, $step);

        return $this->buildWeeklyFloatBuckets($end, $step, $maps['payments']);
    }

    /**
     * @return array<int, float>
     */
    public function salesTrendSeries(int $tenantId, Carbon $end, int $durationDays): array
    {
        $step = max(1, (int) floor($durationDays / 10));
        $from = (clone $end)->subDays(9 * $step)->startOfDay();
        $maps = $this->loadMaps($tenantId, $from, $end);
        $points = [];
        for ($i = 9; $i >= 0; $i--) {
            $d = (clone $end)->subDays($i * $step)->format('Y-m-d');
            $points[] = (float) ($maps['invoice_totals'][$d] ?? 0.0);
        }

        return $points;
    }

    /**
     * @return array<int, array{day: string, count: int}>
     */
    public function weeklyCompletedTaskBuckets(int $tenantId, Carbon $anchorEnd, int $step, int $durationDays): array
    {
        $maps = $this->cachedMaps($tenantId, $anchorEnd, $step);

        return $this->buildWeeklyBuckets($anchorEnd, $step, $durationDays, $maps['tasks_completed']);
    }

    /**
     * @return array{invoice_counts: array<string, int>, payments: array<string, float>, invoice_totals: array<string, float>, tasks_completed: array<string, int>}
     */
    private function cachedMaps(int $tenantId, Carbon $end, int $step): array
    {
        $from = (clone $end)->subDays(6 * $step + $step)->startOfDay();
        $to = (clone $end)->endOfDay();
        $cacheTtl = (int) config('dashboard.daily_metrics_cache_ttl', 45);
        $key = sprintf('dashboard_daily_metrics:%d:%s:%s:%d', $tenantId, $from->toDateString(), $to->toDateString(), $step);

        if ($cacheTtl <= 0) {
            return $this->loadMaps($tenantId, $from, $end);
        }

        return Cache::remember($key, $cacheTtl, fn () => $this->loadMaps($tenantId, $from, $end));
    }

    /**
     * @return array{invoice_counts: array<string, int>, payments: array<string, float>, invoice_totals: array<string, float>, tasks_completed: array<string, int>}
     */
    private function loadMaps(int $tenantId, Carbon $from, Carbon $to): array
    {
        $rows = DashboardDailyMetric::query()
            ->where('tenant_id', $tenantId)
            ->whereBetween('stat_date', [$from->toDateString(), $to->toDateString()])
            ->get([
                'stat_date',
                'invoices_created_count',
                'invoices_total',
                'payments_total',
                'tasks_completed_count',
            ]);

        $invoiceCounts = [];
        $payments = [];
        $invoiceTotals = [];
        $tasksCompleted = [];

        foreach ($rows as $r) {
            $d = $r->stat_date instanceof \DateTimeInterface
                ? $r->stat_date->format('Y-m-d')
                : Carbon::parse($r->stat_date)->format('Y-m-d');
            $invoiceCounts[$d] = (int) $r->invoices_created_count;
            $payments[$d] = (float) $r->payments_total;
            $invoiceTotals[$d] = (float) $r->invoices_total;
            $tasksCompleted[$d] = (int) $r->tasks_completed_count;
        }

        return [
            'invoice_counts' => $invoiceCounts,
            'payments' => $payments,
            'invoice_totals' => $invoiceTotals,
            'tasks_completed' => $tasksCompleted,
        ];
    }

    /**
     * @param  array<string, int>  $dayMap
     * @return array<int, array{day: string, count: int}>
     */
    private function buildWeeklyBuckets(Carbon $end, int $step, int $durationDays, array $dayMap): array
    {
        $result = [];
        for ($i = 6; $i >= 0; $i--) {
            $endStep = (clone $end)->subDays($i * $step);
            $startStep = (clone $endStep)->subDays($step - 1);
            $dayLabel = $durationDays > 30 ? $endStep->format('d M') : $endStep->translatedFormat('D');
            $cnt = $this->sumIntForDateRange($dayMap, $startStep->copy()->startOfDay(), $endStep->copy()->endOfDay());
            $result[] = ['day' => $dayLabel, 'count' => $cnt];
        }

        return $result;
    }

    /**
     * @param  array<string, float>  $dayMap
     * @return array<int, float>
     */
    private function buildWeeklyFloatBuckets(Carbon $end, int $step, array $dayMap): array
    {
        $result = [];
        for ($i = 6; $i >= 0; $i--) {
            $endStep = (clone $end)->subDays($i * $step);
            $startStep = (clone $endStep)->subDays($step - 1);
            $sum = $this->sumFloatForDateRange($dayMap, $startStep->copy()->startOfDay(), $endStep->copy()->endOfDay());
            $result[] = $sum;
        }

        return $result;
    }

    /**
     * @param  array<string, int>  $map
     */
    private function sumIntForDateRange(array $map, Carbon $start, Carbon $end): int
    {
        $total = 0;
        $c = $start->copy()->startOfDay();
        $last = $end->copy()->startOfDay();
        while ($c->lte($last)) {
            $total += (int) ($map[$c->format('Y-m-d')] ?? 0);
            $c->addDay();
        }

        return $total;
    }

    /**
     * @param  array<string, float>  $map
     */
    private function sumFloatForDateRange(array $map, Carbon $start, Carbon $end): float
    {
        $total = 0.0;
        $c = $start->copy()->startOfDay();
        $last = $end->copy()->startOfDay();
        while ($c->lte($last)) {
            $total += (float) ($map[$c->format('Y-m-d')] ?? 0.0);
            $c->addDay();
        }

        return $total;
    }

    /**
     * @param  array<string, int|float>  $deltas  column => delta (applied via increment)
     */
    private function bump(int $tenantId, string $statDate, array $deltas): void
    {
        DB::transaction(function () use ($tenantId, $statDate, $deltas) {
            $row = DashboardDailyMetric::query()
                ->where('tenant_id', $tenantId)
                ->whereDate('stat_date', $statDate)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                DashboardDailyMetric::create([
                    'tenant_id' => $tenantId,
                    'stat_date' => $statDate,
                    'tasks_completed_count' => 0,
                    'invoices_created_count' => 0,
                    'invoices_total' => 0,
                    'payments_total' => 0,
                    'revenue_sum' => 0,
                ]);
                $row = DashboardDailyMetric::query()
                    ->where('tenant_id', $tenantId)
                    ->whereDate('stat_date', $statDate)
                    ->lockForUpdate()
                    ->first();
            }

            if ($row === null) {
                return;
            }

            foreach ($deltas as $column => $delta) {
                $d = is_int($delta) ? $delta : (float) $delta;
                if (abs($d) < 1e-12) {
                    continue;
                }
                $row->increment($column, $d);
            }
        });
    }

    private function emptyRow(int $tenantId, string $statDate): array
    {
        return [
            'tenant_id' => $tenantId,
            'stat_date' => $statDate,
            'tasks_completed_count' => 0,
            'invoices_created_count' => 0,
            'invoices_total' => 0.0,
            'payments_total' => 0.0,
            'revenue_sum' => 0.0,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private function mergeKey(mixed $tenantId, mixed $statDate): string
    {
        return ((int) $tenantId).'-'.$this->normalizeStatDate($statDate);
    }

    private function normalizeStatDate(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return Carbon::parse((string) $value)->format('Y-m-d');
    }

    private function dateSqlColumn(string $column): string
    {
        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
            return "date({$column})";
        }

        return "DATE({$column})";
    }

    private function dayStringFromModelDate(mixed $value): string
    {
        if ($value === null) {
            return now()->toDateString();
        }
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->format('Y-m-d');
        }

        return Carbon::parse((string) $value)->format('Y-m-d');
    }

    private function paymentDay(Payment $p): string
    {
        if ($p->payment_date !== null) {
            return $p->payment_date instanceof \DateTimeInterface
                ? $p->payment_date->format('Y-m-d')
                : Carbon::parse($p->payment_date)->format('Y-m-d');
        }

        return $this->dayStringFromModelDate($p->created_at);
    }
}
