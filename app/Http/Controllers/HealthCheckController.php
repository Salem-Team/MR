<?php

namespace App\Http\Controllers;

use App\Services\Resilience\DatabaseCircuitBreaker;
use App\Services\Resilience\RetryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Lightweight health endpoints for load balancers and monitoring.
 * GET /health, /health/db, /health/cache — return JSON { "status": "ok" | "degraded" | "down" }.
 * Safe: no auth; minimal dependencies; circuit breaker and retry used where appropriate.
 */
class HealthCheckController extends Controller
{
    public function __construct(
        protected DatabaseCircuitBreaker $dbCircuit,
        protected RetryService $retry
    ) {}

    /**
     * GET /health — overall status (no DB/cache probe).
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * GET /health/db — database status. Uses circuit breaker; if open returns "down" without probing.
     */
    public function db(): JsonResponse
    {
        if ($this->dbCircuit->isOpen()) {
            return response()->json([
                'status' => 'down',
                'timestamp' => now()->toIso8601String(),
                'message' => 'Database circuit breaker is open',
            ], 503);
        }

        try {
            $this->retry->attempt(function () {
                DB::connection()->getPdo();
                DB::connection()->getDatabaseName();

                return true;
            });
            $this->dbCircuit->recordSuccess();

            return response()->json([
                'status' => 'ok',
                'timestamp' => now()->toIso8601String(),
            ]);
        } catch (\Throwable $e) {
            $this->dbCircuit->recordFailure();

            return response()->json([
                'status' => 'down',
                'timestamp' => now()->toIso8601String(),
                'message' => config('app.debug') ? $e->getMessage() : 'Database unavailable',
            ], 503);
        }
    }

    /**
     * GET /health/cache — cache status. On failure returns "degraded" or "down".
     */
    public function cache(): JsonResponse
    {
        try {
            $key = 'health_cache_'.uniqid('', true);
            Cache::put($key, 1, 10);
            $ok = Cache::get($key) === 1;
            Cache::forget($key);

            return response()->json([
                'status' => $ok ? 'ok' : 'degraded',
                'timestamp' => now()->toIso8601String(),
            ], $ok ? 200 : 503);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'down',
                'timestamp' => now()->toIso8601String(),
                'message' => config('app.debug') ? $e->getMessage() : 'Cache unavailable',
            ], 503);
        }
    }
}
