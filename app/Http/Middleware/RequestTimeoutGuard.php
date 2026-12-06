<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ensures no request hangs indefinitely by setting a max execution time.
 * When limit is reached PHP throws fatal; exception handler returns 500.
 */
class RequestTimeoutGuard
{
    public function __construct(
        protected int $seconds = 60,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        // PHPUnit: لا تضبط set_time_limit هنا — يُعيد فرض 60s على كل طلب فيكسر المجموعة الكاملة و AllWebEndpoints.
        if (app()->runningUnitTests()) {
            return $next($request);
        }

        $limit = (int) config('resilience.request_timeout_seconds', $this->seconds);
        if ($limit > 0) {
            try {
                set_time_limit($limit);
            } catch (\Throwable $e) {
                // Ignore if disabled in PHP
            }
        }

        return $next($request);
    }
}
