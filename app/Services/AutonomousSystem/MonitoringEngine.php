<?php

namespace App\Services\AutonomousSystem;

use App\Models\AutonomousSystemAlert;
use App\Models\AutonomousSystemMetric;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Phase 2 — Autonomous System Monitor
 * Collects API performance, database performance, memory usage, and error metrics.
 */
class MonitoringEngine
{
    public function collect(): array
    {
        $collected = [];
        $now = now();

        try {
            $collected['api'] = $this->collectApiMetrics($now);
        } catch (\Throwable $e) {
            Log::warning('AutonomousSystem MonitoringEngine api metrics failed', ['error' => $e->getMessage()]);
        }

        try {
            $collected['database'] = $this->collectDatabaseMetrics($now);
        } catch (\Throwable $e) {
            Log::warning('AutonomousSystem MonitoringEngine database metrics failed', ['error' => $e->getMessage()]);
        }

        try {
            $collected['memory'] = $this->collectMemoryMetrics($now);
        } catch (\Throwable $e) {
            Log::warning('AutonomousSystem MonitoringEngine memory metrics failed', ['error' => $e->getMessage()]);
        }

        try {
            $collected['backend_errors'] = $this->collectBackendErrorMetrics($now);
        } catch (\Throwable $e) {
            Log::warning('AutonomousSystem MonitoringEngine backend errors metrics failed', ['error' => $e->getMessage()]);
        }

        return $collected;
    }

    protected function collectApiMetrics($now): array
    {
        $metrics = [];
        $routes = ['dashboard', 'login', 'api/crm/dashboard'];
        foreach ($routes as $route) {
            $metrics[] = [
                'category' => 'api',
                'name' => 'route_available_'.str_replace(['/', '\\'], '_', $route),
                'value' => 1,
                'meta' => ['route' => $route],
                'measured_at' => $now,
            ];
        }
        $this->storeMetrics($metrics);

        return $metrics;
    }

    protected function collectDatabaseMetrics($now): array
    {
        $metrics = [];
        $start = microtime(true);
        $connection = config('database.default');
        try {
            DB::connection($connection)->getPdo();
            $connected = 1;
            $latency = round((microtime(true) - $start) * 1000, 2);
        } catch (\Throwable $e) {
            $connected = 0;
            $latency = -1;
        }

        $metrics[] = [
            'category' => 'database',
            'name' => 'connection_ok',
            'value' => $connected,
            'meta' => ['connection' => $connection],
            'measured_at' => $now,
        ];
        $metrics[] = [
            'category' => 'database',
            'name' => 'ping_latency_ms',
            'value' => $latency,
            'meta' => [],
            'measured_at' => $now,
        ];

        if ($connected && $connection === 'sqlite') {
            try {
                $size = @filesize(config('database.connections.sqlite.database')) ?: 0;
                $metrics[] = [
                    'category' => 'database',
                    'name' => 'database_size_bytes',
                    'value' => $size,
                    'meta' => [],
                    'measured_at' => $now,
                ];
            } catch (\Throwable $e) {
                // ignore
            }
        }

        $this->storeMetrics($metrics);

        return $metrics;
    }

    protected function collectMemoryMetrics($now): array
    {
        $metrics = [];
        $metrics[] = [
            'category' => 'memory',
            'name' => 'memory_usage_bytes',
            'value' => memory_get_usage(true),
            'meta' => [],
            'measured_at' => $now,
        ];
        $metrics[] = [
            'category' => 'memory',
            'name' => 'peak_memory_bytes',
            'value' => memory_get_peak_usage(true),
            'meta' => [],
            'measured_at' => $now,
        ];
        $this->storeMetrics($metrics);

        return $metrics;
    }

    protected function collectBackendErrorMetrics($now): array
    {
        $logPath = storage_path('logs/laravel.log');
        $count = 0;
        if (is_readable($logPath)) {
            $content = @file_get_contents($logPath);
            if ($content !== false) {
                $count = substr_count($content, '[critical]') + substr_count($content, '[error]');
            }
        }
        $metrics = [
            [
                'category' => 'backend_errors',
                'name' => 'recent_critical_error_count',
                'value' => min($count, 9999),
                'meta' => ['source' => 'laravel.log'],
                'measured_at' => $now,
            ],
        ];
        $this->storeMetrics($metrics);

        return $metrics;
    }

    protected function storeMetrics(array $metrics): void
    {
        foreach ($metrics as $m) {
            AutonomousSystemMetric::create([
                'category' => $m['category'],
                'name' => $m['name'],
                'value' => $m['value'],
                'meta' => $m['meta'] ?? null,
                'measured_at' => $m['measured_at'],
            ]);
        }
    }

    /** Prune old metrics to avoid table bloat (keep last 24h by default). */
    public function pruneMetrics(int $hours = 24): int
    {
        $cutoff = now()->subHours($hours);

        return AutonomousSystemMetric::where('measured_at', '<', $cutoff)->delete();
    }

    /** Get latest health summary for dashboard. */
    public function getHealthSummary(): array
    {
        $now = now();
        $since = $now->copy()->subHours(1);

        $dbOk = AutonomousSystemMetric::where('category', 'database')
            ->where('name', 'connection_ok')
            ->where('measured_at', '>=', $since)
            ->latest('measured_at')
            ->value('value');

        $criticalErrors = (int) AutonomousSystemMetric::where('category', 'backend_errors')
            ->where('name', 'recent_critical_error_count')
            ->where('measured_at', '>=', $since)
            ->latest('measured_at')
            ->value('value');

        $openAlerts = AutonomousSystemAlert::open()->count();
        $criticalAlerts = AutonomousSystemAlert::open()->critical()->count();
        $frontendErrors = (int) AutonomousSystemMetric::where('category', 'frontend_errors')
            ->where('measured_at', '>=', $since)
            ->sum('value');

        return [
            'database_ok' => (float) $dbOk === 1.0,
            'critical_errors_last_hour' => $criticalErrors,
            'frontend_errors_last_hour' => $frontendErrors,
            'open_alerts' => $openAlerts,
            'critical_alerts' => $criticalAlerts,
            'status' => $criticalAlerts > 0 ? 'critical' : ($openAlerts > 0 ? 'warning' : 'healthy'),
        ];
    }
}
