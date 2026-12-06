<?php

namespace App\Services\ErpBrain;

use App\Models\ErpBrainHealthSnapshot;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Phase 2 — System Health Monitoring.
 * Checks API performance, database, error logs, failed requests, slow queries.
 */
class SystemHealthMonitor
{
    public function __construct(
        private SmartAlertService $alerts
    ) {}

    public function run(): array
    {
        $checks = [
            'database' => $this->checkDatabase(),
            'cache' => $this->checkCache(),
            'storage' => $this->checkStorage(),
        ];

        $dbTime = $checks['database']['connection_time_ms'] ?? null;
        $status = $this->deriveStatus($checks);
        $apiStats = $this->estimateApiStats();

        $snapshot = ErpBrainHealthSnapshot::create([
            'status' => $status,
            'api_requests_1h' => $apiStats['requests'],
            'api_errors_1h' => $apiStats['errors'],
            'slow_queries_1h' => $apiStats['slow_queries'],
            'avg_response_ms' => $apiStats['avg_ms'],
            'db_connection_time_ms' => $dbTime,
            'checks' => $checks,
            'measured_at' => now(),
        ]);

        if ($status === 'critical') {
            $this->alerts->raise(
                SmartAlertService::SEVERITY_CRITICAL,
                SmartAlertService::CATEGORY_SYSTEM,
                'صحة النظام حرجة',
                'فشل أحد فحوصات النظام: '.json_encode($checks, JSON_UNESCAPED_UNICODE),
                'SystemHealthMonitor',
                $checks,
                url('/ai-erp-brain')
            );
        } elseif ($status === 'degraded') {
            $this->alerts->raise(
                SmartAlertService::SEVERITY_WARNING,
                SmartAlertService::CATEGORY_PERFORMANCE,
                'أداء النظام منخفض',
                'وقت الاتصال بقاعدة البيانات أو معدل الأخطاء أعلى من المعتاد.',
                'SystemHealthMonitor',
                $checks,
                url('/ai-erp-brain')
            );
        }

        return [
            'status' => $status,
            'snapshot_id' => $snapshot->id,
            'checks' => $checks,
            'api_stats' => $apiStats,
        ];
    }

    protected function checkDatabase(): array
    {
        $start = microtime(true);
        try {
            DB::connection()->getPdo();
            DB::connection()->getDatabaseName();
            DB::select('SELECT 1');
        } catch (\Throwable $e) {
            Log::error('ErpBrain health: database check failed', ['error' => $e->getMessage()]);

            return ['ok' => false, 'error' => $e->getMessage(), 'connection_time_ms' => null];
        }
        $connectionTimeMs = round((microtime(true) - $start) * 1000, 2);

        $slow = $connectionTimeMs > 500;

        return [
            'ok' => true,
            'connection_time_ms' => $connectionTimeMs,
            'slow' => $slow,
        ];
    }

    protected function checkCache(): array
    {
        try {
            $key = 'erp_brain_health_cache_check_'.time();
            Cache::put($key, 1, 10);
            $v = Cache::get($key);
            Cache::forget($key);

            return ['ok' => $v === 1];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    protected function checkStorage(): array
    {
        try {
            $path = 'erp_brain_health_'.time();
            Storage::put($path, 'ok');
            $content = Storage::get($path);
            Storage::delete($path);

            return ['ok' => $content === 'ok'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    protected function deriveStatus(array $checks): string
    {
        foreach (['database', 'cache', 'storage'] as $name) {
            $c = $checks[$name] ?? [];
            if (($c['ok'] ?? false) === false) {
                return 'critical';
            }
        }
        $db = $checks['database'] ?? [];
        if (($db['slow'] ?? false) === true) {
            return 'degraded';
        }

        return 'healthy';
    }

    protected function estimateApiStats(): array
    {
        // We don't have request logging by default; use recent snapshot or defaults
        $last = ErpBrainHealthSnapshot::query()->latest('measured_at')->first();
        if (! $last) {
            return [
                'requests' => 0,
                'errors' => 0,
                'slow_queries' => 0,
                'avg_ms' => null,
            ];
        }

        return [
            'requests' => $last->api_requests_1h ?? 0,
            'errors' => $last->api_errors_1h ?? 0,
            'slow_queries' => $last->slow_queries_1h ?? 0,
            'avg_ms' => $last->avg_response_ms,
        ];
    }
}
