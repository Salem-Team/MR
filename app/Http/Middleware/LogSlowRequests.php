<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Log requests that exceed the configured threshold (for optimization loop).
 * Enable via PERFORMANCE_LOG_SLOW_REQUESTS=true and set threshold in seconds.
 */
class LogSlowRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->path();
        if (in_array($path, ['up', 'ping'], true) || str_starts_with($path, 'api/health')) {
            return $next($request);
        }
        $start = microtime(true);
        $response = $next($request);
        $duration = microtime(true) - $start;
        $threshold = (float) config('performance.slow_request_threshold_seconds', 2.0);

        if (config('performance.log_slow_requests', false) && $threshold > 0 && $duration >= $threshold) {
            Log::channel('single')->warning('Slow request', [
                'method' => $request->method(),
                'uri' => $request->path(),
                'duration_seconds' => round($duration, 3),
                'threshold' => $threshold,
            ]);
        }

        return $response;
    }
}
