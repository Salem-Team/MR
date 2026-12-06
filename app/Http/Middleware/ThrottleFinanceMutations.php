<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\ObservabilityService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stricter cap on finance state-changing web requests (POST/PUT/PATCH/DELETE) per user.
 * GET navigation stays under global {@see ThrottleWeb} only.
 */
class ThrottleFinanceMutations
{
    private const MUTATING = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->method(), self::MUTATING, true)) {
            return $next($request);
        }

        $actor = $request->user();
        if (! $actor instanceof User) {
            return $next($request);
        }

        if ($actor->isSuperAdmin()) {
            return $next($request);
        }

        $max = (int) config('performance.finance_mutation_limit_per_minute', 120);
        if ($max <= 0) {
            return $next($request);
        }

        $key = 'finance-mut:user:'.$actor->id;

        $response = RateLimiter::attempt($key, $max, fn () => $next($request), 60);
        if ($response !== false) {
            return $response;
        }

        $seconds = RateLimiter::availableIn($key);

        ObservabilityService::recordSecuritySignal('finance_mutation_throttled', [
            'user_id' => $actor->id,
            'retry_after' => $seconds,
        ]);

        if ($request->expectsJson() || $request->header('X-Inertia')) {
            return response()->json([
                'message' => 'تم تجاوز الحد المسموح لطلبات تعديل المالية. انتظر قليلاً ثم أعد المحاولة.',
            ], 429)->withHeaders([
                'Retry-After' => (string) $seconds,
            ]);
        }

        $html = '<!DOCTYPE html><html dir="rtl" lang="ar"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            .'<title>طلبات كثيرة</title>'
            .'<style>body{font-family:system-ui,sans-serif;max-width:560px;margin:2rem auto;padding:1rem;}'
            .'h1{color:#b45309;} a{color:#0B2A6F;}</style></head><body>'
            .'<h1>طلبات كثيرة</h1><p>تم تجاوز الحد المسموح لعمليات المالية. يرجى الانتظار '.$seconds.' ثانية ثم <a href="javascript:history.back()">العودة</a>.</p></body></html>';

        return response($html, 429)
            ->header('Retry-After', (string) $seconds)
            ->header('Content-Type', 'text/html; charset=utf-8');
    }
}
