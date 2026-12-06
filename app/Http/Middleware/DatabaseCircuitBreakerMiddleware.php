<?php

namespace App\Http\Middleware;

use App\Services\Resilience\DatabaseCircuitBreaker;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * If the database circuit breaker is open, return 503 immediately without attempting DB.
 * Prevents cascading failures and allows system to degrade gracefully.
 */
class DatabaseCircuitBreakerMiddleware
{
    public function __construct(
        protected DatabaseCircuitBreaker $circuitBreaker
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        // PHPUnit يستخدم sqlite في الذاكرة؛ ملف الـ circuit على القرص قد يبقى «مفتوحاً» بعد فشل سابق (مثلاً MySQL متوقف) فيُرجع 503 لكل المسارات.
        if (app()->environment('testing')) {
            return $next($request);
        }

        // التطوير المحلي: تعطيل فحص الـ circuit — يبقى الملف على القرص لكن لا نُعطل الصفحة (503) بعد إصلاح DB.
        // الإنتاج/الستيج: يبقى السلوك كما هو. لإعادة ضبط الملف: php artisan resilience:reset-circuit
        if (app()->environment('local')) {
            return $next($request);
        }

        // نفس الجهاز (loopback) بأي شكل: localhost، 127.0.0.1، ::1، [::1] — لا نُعطل الواجهة بـ 503 بسبب circuit.
        $h = strtolower(trim($request->getHost(), '[]'));
        if ($h === 'localhost' || $h === '127.0.0.1' || $h === '::1' || str_ends_with($h, '.localhost')) {
            return $next($request);
        }

        // Skip circuit check for health, ping, and static assets so probes and build files always work
        $path = $request->path();
        if (in_array($path, ['ping', 'up'], true)
            || str_starts_with($path, 'health')
            || str_starts_with($path, 'api/health')
            || str_starts_with($path, 'build/')
            || str_starts_with($path, 'storage/')
            || $path === 'favicon.ico') {
            return $next($request);
        }
        if (! $this->circuitBreaker->isOpen()) {
            return $next($request);
        }

        $wantsJson = $request->expectsJson() || str_starts_with($request->path(), 'api');
        if ($wantsJson) {
            return response()->json([
                'status' => 'down',
                'message' => 'Service temporarily unavailable. Database circuit is open.',
                'retry_after' => 30,
            ], 503)->header('Retry-After', '30');
        }

        $html = '<!DOCTYPE html><html dir="rtl" lang="ar"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            .'<title>خدمة غير متاحة مؤقتاً</title>'
            .'<style>body{font-family:system-ui,sans-serif;max-width:560px;margin:2rem auto;padding:1rem;}'
            .'h1{color:#b91c1c;} p{line-height:1.6;} a{color:#0B2A6F;}</style></head><body>'
            .'<h1>خدمة غير متاحة مؤقتاً</h1>'
            .'<p>يتم استعادة الاتصال بقاعدة البيانات. يرجى المحاولة بعد ثوانٍ.</p>'
            .'<p><a href="/">إعادة المحاولة</a></p></body></html>';

        return response($html, 503)->header('Content-Type', 'text/html; charset=utf-8')->header('Retry-After', '30');
    }
}
