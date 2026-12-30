<?php

namespace App\Services\Dashboard;

use App\Models\DashboardDailyRollup;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Materialized per-day invoice/payment stats for dashboard charts.
 * Replaces N× per-bucket queries with bounded reads + one warm-up rebuild.
 */
class DashboardFinancialRollupService
{
    public function hasTenantRollupData(int $tenantId): bool
    {
        if (! Schema::hasTable('dashboard_daily_rollups')) {
            return false;
        }

        return DashboardDailyRollup::query()
            ->where('tenant_id', $tenantId)
            ->where('client_id', 0)
            ->exists();
    }

    /**
     * Rebuild tenant-wide rows (client_id = 0) from invoices + payments.
     */
    public function rebuild(?int $historyDays = null): void
    {
        if (! Schema::hasTable('dashboard_daily_rollups')) {
            return;
        }

        $days = max(30, (int) ($historyDays ?? config('dashboard.rollup_history_days', 120)));
        $cutoff = now()->subDays($days)->startOfDay();

        $tenantExprInv = Schema::hasColumn('invoices', 'tenant_id')
            ? 'COALESCE(tenant_id, 0)'
            : '0';
        $tenantExprPay = Schema::hasColumn('payments', 'tenant_id')
            ? 'COALESCE(tenant_id, 0)'
            : '0';

        $dateColInv = $this->dateSqlColumn('created_at');
        $dateColPay = Schema::hasColumn('payments', 'payment_date')
            ? $this->dateSqlColumn('payment_date')
            : 'DATE(created_at)';

        $invoiceAgg = DB::table('invoices')
            ->whereNull('deleted_at')
            ->where('created_at', '>=', $cutoff)
            ->selectRaw("{$tenantExprInv} as tenant_id")
            ->selectRaw("{$dateColInv} as stat_date")
            ->selectRaw('COUNT(*) as invoices_created_count')
            ->selectRaw('COALESCE(SUM(total * exchange_rate), 0) as invoices_created_total')
            ->groupBy(DB::raw($tenantExprInv), DB::raw($dateColInv));

        $invoiceRows = $invoiceAgg->get();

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
            ->selectRaw("{$tenantExprPay} as tenant_id")
            ->selectRaw("{$dateColPay} as stat_date")
            ->selectRaw('COALESCE(SUM(amount * exchange_rate), 0) as payments_completed_sum')
            ->groupBy(DB::raw($tenantExprPay), DB::raw($dateColPay));

        $paymentRows = $paymentAgg->get();

        $merged = [];
        foreach ($invoiceRows as $row) {
            $statDate = $this->normalizeStatDate($row->stat_date);
            $key = ((int) $row->tenant_id).'-'.$statDate;
            $merged[$key] = [
                'tenant_id' => (int) $row->tenant_id,
                'client_id' => 0,
                'stat_date' => $statDate,
                'invoices_created_count' => (int) $row->invoices_created_count,
                'invoices_created_total' => (float) $row->invoices_created_total,
                'payments_completed_sum' => 0.0,
                'computed_at' => now(),
            ];
        }
        foreach ($paymentRows as $row) {
            $statDate = $this->normalizeStatDate($row->stat_date);
            $key = ((int) $row->tenant_id).'-'.$statDate;
            if (! isset($merged[$key])) {
                $merged[$key] = [
                    'tenant_id' => (int) $row->tenant_id,
                    'client_id' => 0,
                    'stat_date' => $statDate,
                    'invoices_created_count' => 0,
                    'invoices_created_total' => 0.0,
                    'payments_completed_sum' => 0.0,
                    'computed_at' => now(),
                ];
            }
            $merged[$key]['payments_completed_sum'] = (float) $row->payments_completed_sum;
        }

        foreach (array_chunk(array_values($merged), 200) as $chunk) {
            DashboardDailyRollup::query()->upsert(
                $chunk,
                ['tenant_id', 'client_id', 'stat_date'],
                ['invoices_created_count', 'invoices_created_total', 'payments_completed_sum', 'computed_at']
            );
        }
    }

    /**
     * @return array<int, array{day: string, count: int}>
     */
    public function weeklyInvoiceOrderBuckets(int $tenantId, Carbon $end, int $step, int $durationDays): array
    {
        $maps = $this->loadMapsForRange($tenantId, $end, $step);
        $countMap = $maps['counts'];
        $result = [];
        for ($i = 6; $i >= 0; $i--) {
            $endStep = (clone $end)->subDays($i * $step);
            $startStep = (clone $endStep)->subDays($step - 1);
            $dayLabel = $durationDays > 30 ? $endStep->format('d M') : $endStep->translatedFormat('D');
            $cnt = $this->sumIntForDateRange($countMap, $startStep->startOfDay(), $endStep->endOfDay());
            $result[] = ['day' => $dayLabel, 'count' => $cnt];
        }

        return $result;
    }

    /**
     * @return array<int, float>
     */
    public function revenueGrowthSeries(int $tenantId, Carbon $end, int $step): array
    {
        $maps = $this->loadMapsForRange($tenantId, $end, $step);
        $payMap = $maps['payments'];
        $result = [];
        for ($i = 6; $i >= 0; $i--) {
            $endStep = (clone $end)->subDays($i * $step);
            $startStep = (clone $endStep)->subDays($step - 1);
            $sum = $this->sumFloatForDateRange($payMap, $startStep->startOfDay(), $endStep->endOfDay());
            $result[] = $sum;
        }

        return $result;
    }

    /**
     * @return array<int, float>
     */
    public function salesTrendSeries(int $tenantId, Carbon $end, int $durationDays): array
    {
        $step = max(1, (int) floor($durationDays / 10));
        $from = (clone $end)->subDays(9 * $step)->startOfDay();
        $maps = $this->loadInvoiceTotalMap($tenantId, $from, $end);
        $points = [];
        for ($i = 9; $i >= 0; $i--) {
            $d = (clone $end)->subDays($i * $step)->format('Y-m-d');
            $points[] = (float) ($maps[$d] ?? 0.0);
        }

        return $points;
    }

    /**
     * @return array{counts: array<string, int>, payments: array<string, float>, invoiceTotals: array<string, float>}
     */
    private function loadMapsForRange(int $tenantId, Carbon $end, int $step): array
    {
        $from = (clone $end)->subDays(6 * $step + $step)->startOfDay();

        return [
            'counts' => $this->loadCountMap($tenantId, $from, $end),
            'payments' => $this->loadPaymentMap($tenantId, $from, $end),
            'invoiceTotals' => $this->loadInvoiceTotalMap($tenantId, $from, $end),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function loadCountMap(int $tenantId, Carbon $from, Carbon $to): array
    {
        $rows = DashboardDailyRollup::query()
            ->where('tenant_id', $tenantId)
            ->where('client_id', 0)
            ->whereBetween('stat_date', [$from->toDateString(), $to->toDateString()])
            ->get(['stat_date', 'invoices_created_count']);

        $out = [];
        foreach ($rows as $r) {
            $out[$r->stat_date->format('Y-m-d')] = (int) $r->invoices_created_count;
        }

        return $out;
    }

    /**
     * @return array<string, float>
     */
    private function loadPaymentMap(int $tenantId, Carbon $from, Carbon $to): array
    {
        $rows = DashboardDailyRollup::query()
            ->where('tenant_id', $tenantId)
            ->where('client_id', 0)
            ->whereBetween('stat_date', [$from->toDateString(), $to->toDateString()])
            ->get(['stat_date', 'payments_completed_sum']);

        $out = [];
        foreach ($rows as $r) {
            $out[$r->stat_date->format('Y-m-d')] = (float) $r->payments_completed_sum;
        }

        return $out;
    }

    /**
     * @return array<string, float>
     */
    private function loadInvoiceTotalMap(int $tenantId, Carbon $from, Carbon $to): array
    {
        $rows = DashboardDailyRollup::query()
            ->where('tenant_id', $tenantId)
            ->where('client_id', 0)
            ->whereBetween('stat_date', [$from->toDateString(), $to->toDateString()])
            ->get(['stat_date', 'invoices_created_total']);

        $out = [];
        foreach ($rows as $r) {
            $out[$r->stat_date->format('Y-m-d')] = (float) $r->invoices_created_total;
        }

        return $out;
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
            $k = $c->format('Y-m-d');
            $total += (int) ($map[$k] ?? 0);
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
            $k = $c->format('Y-m-d');
            $total += (float) ($map[$k] ?? 0.0);
            $c->addDay();
        }

        return $total;
    }

    private function dateSqlColumn(string $column): string
    {
        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
            return "date({$column})";
        }

        return "DATE({$column})";
    }

    private function normalizeStatDate(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return Carbon::parse((string) $value)->format('Y-m-d');
    }
}
