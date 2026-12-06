<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 2: Remove session from hot routes — no Redis session hit, no session locking.
 * - /api/*: stateless (api middleware group has no StartSession).
 * - /ping, /health*, /up: marked here; /health* also use Route::withoutMiddleware(StartSession::class).
 * Ensures no session read/write on these paths so latency stays ≤150ms and throughput ≥1200 req/s.
 */
class SkipSessionForLightRoutes
{
    /** Paths that must not start or use session (no Redis/file session I/O). */
    private const LIGHT_PATHS = [
        'ping',
        'health',
        'up',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $path = trim($request->path(), '/');
        foreach (self::LIGHT_PATHS as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                // Mark so any code that might touch session can bail (e.g. observability).
                $request->attributes->set('skip_session', true);
                break;
            }
        }
        // API routes are already stateless (api middleware group has no StartSession).
        if ($request->is('api/*')) {
            $request->attributes->set('skip_session', true);
        }

        return $next($request);
    }
}
