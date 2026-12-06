<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

/**
 * Health check endpoints for observability and load balancers.
 * GET /api/health — public JSON with DB/cache/redis/queue/disk probes (configurable).
 * GET /api/health/detailed|metrics|system-status|api-health — gated when API_SECURE_SENSITIVE_HEALTH=true.
 */
class HealthController extends Controller
{
    private const INDEX_CACHE_KEY = 'api:health:index:v3';

    public function index(): JsonResponse
    {
        if (app()->environment('production') && ! config('observability.health_index_extended', false)) {
            return $this->withPublicHealthIndexHeaders(response()->json([
                'status' => 'ok',
            ]));
        }

        if (config('performance.health_preload_response_enabled', false)
            && isset($GLOBALS['health_response']) && is_array($GLOBALS['health_response'])) {
            return $this->withPublicHealthIndexHeaders(response()->json($GLOBALS['health_response']));
        }

        if (! config('performance.health_public_index_deep', true)) {
            return $this->withPublicHealthIndexHeaders(response()->json([
                'status' => 'ok',
                'timestamp' => now()->toIso8601String(),
            ]));
        }

        $ttl = (int) config('performance.health_response_cache_ttl', 0);
        if ($ttl > 0) {
            $payload = Cache::remember(self::INDEX_CACHE_KEY, $ttl, fn () => $this->buildPublicIndexPayload());

            return $this->jsonHealthResponse($payload);
        }

        return $this->jsonHealthResponse($this->buildPublicIndexPayload());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function jsonHealthResponse(array $payload): JsonResponse
    {
        $http = $this->publicIndexHttpStatus($payload);

        return $this->withPublicHealthIndexHeaders(response()->json($payload, $http));
    }

    /**
     * Prevent shared caches from serving stale probe results (LB/CDN). Application-level
     * memoization via config performance.health_response_cache_ttl remains independent.
     */
    private function withPublicHealthIndexHeaders(JsonResponse $response): JsonResponse
    {
        return $response
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->header('Pragma', 'no-cache');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function publicIndexHttpStatus(array $payload): int
    {
        if (($payload['database'] ?? '') !== 'connected') {
            return 503;
        }
        if (($payload['disk'] ?? '') === 'critical') {
            return 503;
        }

        return 200;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPublicIndexPayload(): array
    {
        $t0 = microtime(true);

        $dbCheck = $this->checkDatabase();
        $cacheCheck = $this->checkCache();
        $redisCheck = $this->checkRedis();
        $queueCheck = $this->checkQueueBackend();
        $disk = $this->checkDiskHealth();

        $database = ($dbCheck['status'] ?? '') === 'ok' ? 'connected' : 'error';
        $cache = ($cacheCheck['status'] ?? '') === 'ok' ? 'connected' : 'error';
        $redis = match ($redisCheck['status'] ?? '') {
            'ok' => 'connected',
            'skipped' => 'not_used',
            default => 'error',
        };
        $queue = $queueCheck['label'] ?? 'unknown';
        $diskLevel = $disk['level'] ?? 'healthy';

        $latencyMs = round((microtime(true) - $t0) * 1000, 2);

        $degraded = $database !== 'connected'
            || $cache !== 'connected'
            || $redis === 'error'
            || ($queueCheck['ok'] ?? false) === false
            || $diskLevel === 'warning'
            || $diskLevel === 'critical';

        $status = 'ok';
        if ($database !== 'connected' || $diskLevel === 'critical') {
            $status = 'degraded';
        } elseif ($degraded) {
            $status = 'degraded';
        }

        $payload = [
            'status' => $status,
            'database' => $database,
            'redis' => $redis,
            'queue' => $queue,
            'disk' => $diskLevel,
            'uptime' => $this->readHostUptime(),
            'latency_ms' => $latencyMs,
            'timestamp' => now()->toIso8601String(),
            'cache' => $cache,
            'queue_driver' => $queueCheck['driver'] ?? config('queue.default'),
        ];

        if (config('observability.health_index_extended', false)) {
            $payload['metrics'] = $this->buildExtendedHealthMetrics();
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildExtendedHealthMetrics(): array
    {
        $m = [];
        try {
            if (config('queue.default') === 'redis' && app()->bound('redis')) {
                $connName = (string) config('queue.connections.redis.connection', 'default');
                $queue = (string) config('queue.connections.redis.queue', 'default');
                $m['queue_depth'] = (int) Redis::connection($connName)->llen('queues:'.$queue);
            }
        } catch (\Throwable) {
            $m['queue_depth'] = null;
        }

        try {
            if (app()->bound('redis')) {
                $cacheConn = (string) config('cache.stores.redis.connection', 'cache');
                $mem = Redis::connection($cacheConn)->info('memory');
                $m['redis_used_memory'] = $mem['used_memory'] ?? null;
                $m['redis_used_memory_human'] = $mem['used_memory_human'] ?? null;
            }
        } catch (\Throwable) {
            $m['redis_used_memory_human'] = null;
        }

        try {
            if (config('database.default') === 'mysql' || config('database.default') === 'mariadb') {
                $row = DB::selectOne('SHOW STATUS WHERE Variable_name = ?', ['Threads_connected']);
                $m['mysql_threads_connected'] = $row ? (int) ($row->Value ?? 0) : null;
            }
        } catch (\Throwable) {
            $m['mysql_threads_connected'] = null;
        }

        return $m;
    }

    public function detailed(): JsonResponse
    {
        $checks = [
            'database' => $this->checkDatabase(),
            'cache' => $this->checkCache(),
        ];
        $healthy = collect($checks)->every(fn ($c) => ($c['status'] ?? '') === 'ok');

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'timestamp' => now()->toIso8601String(),
            'checks' => $checks,
        ], $healthy ? 200 : 503);
    }

    public function metrics(): JsonResponse
    {
        $db = $this->checkDatabase();
        $cache = $this->checkCache();

        return response()->json([
            'timestamp' => now()->toIso8601String(),
            'memory_bytes' => memory_get_usage(true),
            'memory_peak_bytes' => memory_get_peak_usage(true),
            'database' => $db['status'] ?? 'unknown',
            'cache' => $cache['status'] ?? 'unknown',
        ]);
    }

    /**
     * Full system status: database, cache, auth config, queue, storage, redis, bootstrap cache.
     */
    public function systemStatus(): JsonResponse
    {
        $checks = [
            'database' => $this->checkDatabase(),
            'cache' => $this->checkCache(),
            'storage_writable' => $this->checkStorageWritable(),
            'bootstrap_cache_writable' => $this->checkBootstrapCacheWritable(),
            'redis' => $this->checkRedis(),
            'queue_connection' => ['status' => 'ok', 'driver' => config('queue.default')],
        ];
        $critical = ['database', 'cache', 'storage_writable', 'bootstrap_cache_writable'];
        $healthy = collect($critical)->every(fn ($k) => ($checks[$k]['status'] ?? '') === 'ok');

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'timestamp' => now()->toIso8601String(),
            'checks' => $checks,
        ], $healthy ? 200 : 503);
    }

    /**
     * API health: availability and basic connectivity.
     */
    public function apiHealth(): JsonResponse
    {
        $db = $this->checkDatabase();
        $cache = $this->checkCache();

        return response()->json([
            'status' => ($db['status'] ?? '') === 'ok' && ($cache['status'] ?? '') === 'ok' ? 'ok' : 'degraded',
            'timestamp' => now()->toIso8601String(),
            'database' => $db['status'] ?? 'unknown',
            'cache' => $cache['status'] ?? 'unknown',
        ]);
    }

    private function checkDatabase(): array
    {
        try {
            DB::connection()->getPdo();
            DB::connection()->getDatabaseName();

            return ['status' => 'ok'];
        } catch (\Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    private function checkCache(): array
    {
        try {
            $key = 'health_check_'.uniqid('', true);
            Cache::put($key, 1, 10);
            $ok = (int) Cache::get($key) === 1;
            Cache::forget($key);

            return ['status' => $ok ? 'ok' : 'error'];
        } catch (\Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    private function checkStorageWritable(): array
    {
        try {
            $path = storage_path('app');

            return ['status' => is_writable($path) ? 'ok' : 'error', 'path' => $path];
        } catch (\Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    private function checkBootstrapCacheWritable(): array
    {
        try {
            $path = base_path('bootstrap/cache');
            $writable = is_dir($path) && is_writable($path);

            return ['status' => $writable ? 'ok' : 'error', 'path' => $path];
        } catch (\Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    private function checkRedis(): array
    {
        $required = config('cache.default') === 'redis'
            || config('session.driver') === 'redis'
            || config('queue.default') === 'redis';

        try {
            if (! app()->bound('redis')) {
                return ['status' => 'skipped', 'message' => 'Redis not configured'];
            }
            $pong = Redis::connection()->ping();
            $ok = $pong === true || $pong === '+PONG' || $pong === 'PONG';
            if (! $ok && ! $required) {
                return ['status' => 'skipped', 'message' => 'Redis ping not required for current drivers'];
            }

            return ['status' => $ok ? 'ok' : 'error', 'message' => is_string($pong) ? $pong : null];
        } catch (\Throwable $e) {
            if (! $required) {
                return ['status' => 'skipped', 'message' => $e->getMessage()];
            }

            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Queue backend reachability (does not prove a worker process is running).
     *
     * @return array{label: string, ok: bool, driver: string}
     */
    private function checkQueueBackend(): array
    {
        $driver = (string) config('queue.default', 'sync');

        if ($driver === 'sync') {
            return ['label' => 'inline', 'ok' => true, 'driver' => $driver];
        }

        if ($driver === 'database') {
            try {
                if (! \Illuminate\Support\Facades\Schema::hasTable('jobs')) {
                    return ['label' => 'error', 'ok' => false, 'driver' => $driver];
                }
                DB::table('jobs')->limit(1)->count();

                return ['label' => 'connected', 'ok' => true, 'driver' => $driver];
            } catch (\Throwable $e) {
                return ['label' => 'error', 'ok' => false, 'driver' => $driver];
            }
        }

        if ($driver === 'redis') {
            try {
                $connName = (string) config('queue.connections.redis.connection', 'default');
                $queue = (string) config('queue.connections.redis.queue', 'default');
                Redis::connection($connName)->llen('queues:'.$queue);

                return ['label' => 'connected', 'ok' => true, 'driver' => $driver];
            } catch (\Throwable $e) {
                return ['label' => 'error', 'ok' => false, 'driver' => $driver];
            }
        }

        return ['label' => 'configured', 'ok' => true, 'driver' => $driver];
    }

    /**
     * @return array{level: string, free_percent: float|null}
     */
    private function checkDiskHealth(): array
    {
        try {
            $path = storage_path();
            $free = @disk_free_space($path);
            $total = @disk_total_space($path);
            if ($free === false || $total === false || $total <= 0) {
                return ['level' => 'healthy', 'free_percent' => null];
            }
            $pct = ($free / $total) * 100.0;
            $critical = (float) config('performance.health_disk_critical_free_percent', 5);
            $warn = (float) config('performance.health_disk_warn_free_percent', 10);
            if ($pct < $critical) {
                return ['level' => 'critical', 'free_percent' => round($pct, 2)];
            }
            if ($pct < $warn) {
                return ['level' => 'warning', 'free_percent' => round($pct, 2)];
            }

            return ['level' => 'healthy', 'free_percent' => round($pct, 2)];
        } catch (\Throwable $e) {
            return ['level' => 'healthy', 'free_percent' => null];
        }
    }

    private function readHostUptime(): string
    {
        if (PHP_OS_FAMILY === 'Linux' && is_readable('/proc/uptime')) {
            $raw = @file_get_contents('/proc/uptime');
            if ($raw !== false) {
                $sec = (float) explode(' ', trim($raw))[0];
                if ($sec > 0) {
                    return $this->formatDurationSeconds((int) $sec);
                }
            }
        }

        return 'unknown';
    }

    private function formatDurationSeconds(int $seconds): string
    {
        $d = intdiv($seconds, 86400);
        $h = intdiv($seconds % 86400, 3600);
        $m = intdiv($seconds % 3600, 60);
        if ($d > 0) {
            return sprintf('%dd %dh %dm', $d, $h, $m);
        }
        if ($h > 0) {
            return sprintf('%dh %dm', $h, $m);
        }

        return sprintf('%dm', max(1, $m));
    }
}
