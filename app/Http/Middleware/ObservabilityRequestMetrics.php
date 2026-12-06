<?php

namespace App\Http\Middleware;

use App\Services\ObservabilityService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ObservabilityRequestMetrics
{
    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->path();
        if (in_array($path, ['up', 'ping'], true) || str_starts_with($path, 'api/health')) {
            return $next($request);
        }
        $start = microtime(true);
        $response = $next($request);
        try {
            if (config('observability.enabled', true)) {
                $durationMs = (microtime(true) - $start) * 1000;
                ObservabilityService::recordRequestMetrics(
                    $request->path(),
                    $request->method(),
                    $durationMs,
                    $response->getStatusCode()
                );
            }
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, 'Too many open files') || str_contains($msg, 'Failed to open stream')) {
                return $response;
            }
            // DB/connection unavailable: log at debug to avoid log noise when DB is down
            $isConnectionError = str_contains($msg, 'connection') || str_contains($msg, 'refused')
                || str_contains($msg, 'SQLSTATE') || str_contains($msg, 'could not be made');
            $level = $isConnectionError ? 'debug' : 'warning';
            \Illuminate\Support\Facades\Log::channel('single')->log($level, 'ObservabilityRequestMetrics: skip on error', [
                'message' => $msg,
                'path' => $request->path(),
            ]);
        }

        return $response;
    }
}
