<?php

namespace App\Services\Kpi;

use App\Models\KPI;
use App\Models\KPIMeasurement;
use Illuminate\Support\Facades\Cache;

/**
 * Invalidates cached aggregates for the KPI index (stats + measurement activity).
 */
class KpiDashboardCacheService
{
    public static function forgetForTenant(?int $tenantId): void
    {
        if ($tenantId === null || $tenantId <= 0) {
            return;
        }

        Cache::forget("kpi:index:stats:{$tenantId}");
        Cache::forget("kpi:index:meas_by_day:{$tenantId}");
    }

    public static function forgetFromKpi(?KPI $kpi): void
    {
        self::forgetForTenant($kpi?->tenant_id !== null ? (int) $kpi->tenant_id : null);
    }

    public static function forgetFromMeasurement(KPIMeasurement $measurement): void
    {
        $tid = $measurement->tenant_id;
        if ($tid === null && $measurement->kpi_id) {
            $tid = KPI::query()->whereKey($measurement->kpi_id)->value('tenant_id');
        }
        self::forgetForTenant($tid !== null ? (int) $tid : null);
    }
}
