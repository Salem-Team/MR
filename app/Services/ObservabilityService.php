<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ObservabilityErrorLog;
use App\Models\ObservabilitySystemAlert;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Central observability: metrics, error capture, and alert evaluation.
 */
class ObservabilityService
{
    public const CACHE_PREFIX = 'observability:';

    public const METRICS_TTL = 3600;

    public const SLIDING_WINDOW = 300;

    /** Single cache key for all request metrics to avoid "Too many open files" (one file instead of hundreds). */
    private const METRICS_CACHE_KEY = 'observability:metrics_snapshot';

    private const MAX_BUCKETS = 60;

    public static function recordRequestMetrics(string $route, string $method, float $durationMs, int $statusCode): void
    {
        if (! config('observability.enabled', true)) {
            return;
        }
        try {
            $bucket = now()->format('Y-m-d-H-i');
            $routeKey = $route.':'.$method;
            $payload = Cache::get(self::METRICS_CACHE_KEY, ['buckets' => []]);
            $buckets = $payload['buckets'] ?? [];
            if (! isset($buckets[$bucket][$routeKey])) {
                $buckets[$bucket][$routeKey] = ['count' => 0, 'total_ms' => 0, 'max_ms' => 0];
            }
            $buckets[$bucket][$routeKey]['count']++;
            $buckets[$bucket][$routeKey]['total_ms'] += $durationMs;
            $buckets[$bucket][$routeKey]['max_ms'] = max($buckets[$bucket][$routeKey]['max_ms'], $durationMs);
            if (count($buckets) > self::MAX_BUCKETS) {
                ksort($buckets);
                $buckets = array_slice($buckets, -self::MAX_BUCKETS, null, true);
            }
            $payload['buckets'] = $buckets;
            Cache::put(self::METRICS_CACHE_KEY, $payload, self::METRICS_TTL);
        } catch (\Throwable $e) {
            if (str_contains($e->getMessage(), 'Too many open files') || str_contains($e->getMessage(), 'Failed to open stream')) {
                return;
            }
            Log::channel('single')->warning('ObservabilityService::recordRequestMetrics failed', ['exception' => $e->getMessage()]);
        }

        $slowThreshold = (int) config('observability.slow_request_threshold_ms', 2000);
        if ($slowThreshold > 0 && $durationMs >= $slowThreshold) {
            Log::channel('single')->warning('Slow request', [
                'route' => $route,
                'method' => $method,
                'duration_ms' => round($durationMs, 2),
                'status' => $statusCode,
            ]);
            self::evaluateAlert('slow_request', 'warning', 'طلب بطيء', "الرابط: {$route} — الوقت: ".round($durationMs).' ms');
        }

        // Critical latency alert — separate higher threshold from the warning above.
        $criticalLatencyMs = (int) config('observability.alert_latency_ms', 5000);
        if ($criticalLatencyMs > 0 && $durationMs >= $criticalLatencyMs) {
            self::evaluateAlert(
                'critical_latency',
                'critical',
                'تأخر حرج في الطلب',
                "الرابط: {$route} [{$method}] — الوقت: ".round($durationMs).' ms',
                ['route' => $route, 'method' => $method, 'duration_ms' => round($durationMs, 2), 'status' => $statusCode]
            );
        }
    }

    public static function recordError(
        string $errorType,
        string $message,
        string $severity = 'error',
        ?string $stackTrace = null,
        ?array $requestData = null
    ): ?ObservabilityErrorLog {
        if (! \Illuminate\Support\Facades\Schema::hasTable('observability_error_logs')) {
            return null;
        }
        try {
            $log = ObservabilityErrorLog::create([
                'error_type' => $errorType,
                'severity' => $severity,
                'message' => strlen($message) > 65535 ? substr($message, 0, 65532).'...' : $message,
                'stack_trace' => $stackTrace ? (strlen($stackTrace) > 65535 ? substr($stackTrace, 0, 65532).'...' : $stackTrace) : null,
                'user_id' => auth()->id(),
                'route' => request()->path(),
                'method' => request()->method(),
                'request_data' => $requestData ?? self::sanitizeRequestData(request()->all()),
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
            self::incrementErrorRate();

            return $log;
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, 'Too many open files') || str_contains($msg, 'Failed to open stream')) {
                return null;
            }
            Log::channel('single')->error('Failed to record observability error', ['exception' => $msg]);

            return null;
        }
    }

    public static function evaluateAlert(string $type, string $severity, string $title, ?string $message = null, array $context = []): void
    {
        if (! config('observability.enabled', true) || ! config('observability.alerts_enabled', true)) {
            return;
        }
        if (! \Illuminate\Support\Facades\Schema::hasTable('observability_system_alerts')) {
            return;
        }
        try {
            ObservabilitySystemAlert::create([
                'type' => $type,
                'severity' => $severity,
                'title' => $title,
                'message' => $message,
                'context' => $context,
            ]);

            self::dispatchExternalNotifications($severity, $title, $message);

            if ($severity === 'critical' && config('observability.alert_email_enabled', false)) {
                $email = config('observability.alert_email');
                if ($email && class_exists(\Illuminate\Support\Facades\Mail::class)) {
                    try {
                        \Illuminate\Support\Facades\Mail::raw(
                            "تنبيه حرج من مراقبة النظام:\n\nالعنوان: {$title}\nالرسالة: ".($message ?? '')."\nالوقت: ".now()->toIso8601String(),
                            fn ($m) => $m->to($email)->subject('['.branding()->displayName().'] تنبيه حرج: '.$title)
                        );
                    } catch (\Throwable $e) {
                        Log::channel('single')->warning('Failed to send observability alert email', ['exception' => $e->getMessage()]);
                    }
                }
            }
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, 'Too many open files') || str_contains($msg, 'Failed to open stream')) {
                return;
            }
            Log::channel('single')->error('Failed to create system alert', ['exception' => $msg]);
        }
    }

    /**
     * Telegram + optional channels. Never throws.
     */
    private static function dispatchExternalNotifications(string $severity, string $title, ?string $message): void
    {
        if (! config('observability.alert_telegram_enabled', false)) {
            return;
        }
        $token = (string) config('observability.telegram_bot_token', '');
        $chatId = (string) config('observability.telegram_chat_id', '');
        if ($token === '' || $chatId === '') {
            return;
        }
        if (! in_array($severity, ['warning', 'critical'], true)) {
            return;
        }
        $text = '<b>['.e($severity).']</b> '.e($title);
        if ($message !== null && $message !== '') {
            $text .= "\n".e(\Str::limit($message, 3500));
        }
        $text .= "\n<i>".e(now()->toIso8601String()).'</i>';
        try {
            Http::timeout(8)->asForm()->post(
                "https://api.telegram.org/bot{$token}/sendMessage",
                [
                    'chat_id' => $chatId,
                    'text' => $text,
                    'parse_mode' => 'HTML',
                    'disable_web_page_preview' => '1',
                ]
            )->throw();
        } catch (\Throwable $e) {
            Log::channel('single')->warning('Telegram observability alert failed', ['exception' => $e->getMessage()]);
        }
    }

    public static function getRecentMetrics(): array
    {
        try {
            $payload = Cache::get(self::METRICS_CACHE_KEY, ['buckets' => []]);
            $buckets = $payload['buckets'] ?? [];
            $cutoff = now()->subMinutes(5);
            $requests = [];

            foreach ($buckets as $bucketKey => $routes) {
                $ts = self::parseMinuteBucket($bucketKey);
                if (! $ts || $ts->lessThan($cutoff)) {
                    continue;
                }
                if (! is_array($routes)) {
                    continue;
                }
                foreach ($routes as $routeKey => $stats) {
                    if (! is_array($stats)) {
                        continue;
                    }
                    if (! isset($requests[$routeKey])) {
                        $requests[$routeKey] = ['count' => 0, 'total_ms' => 0.0, 'max_ms' => 0.0];
                    }
                    $requests[$routeKey]['count'] += (int) ($stats['count'] ?? 0);
                    $requests[$routeKey]['total_ms'] += (float) ($stats['total_ms'] ?? 0);
                    $requests[$routeKey]['max_ms'] = max($requests[$routeKey]['max_ms'], (float) ($stats['max_ms'] ?? 0));
                }
            }

            foreach ($requests as &$r) {
                $r['avg_ms'] = $r['count'] > 0 ? round($r['total_ms'] / $r['count'], 1) : 0.0;
                $r['max_ms'] = round($r['max_ms'], 1);
                unset($r['total_ms']);
            }
            unset($r);

            uasort($requests, fn ($a, $b) => $b['count'] <=> $a['count']);

            return [
                'requests' => $requests,
                'memory' => memory_get_usage(true),
                'memory_peak' => memory_get_peak_usage(true),
                'window_minutes' => 5,
            ];
        } catch (\Throwable $e) {
            return ['requests' => [], 'memory' => memory_get_usage(true), 'memory_peak' => memory_get_peak_usage(true), 'window_minutes' => 5];
        }
    }

    public static function getDashboardData(): array
    {
        $empty = [
            'unresolved_errors_count' => 0,
            'unacknowledged_alerts_count' => 0,
            'recent_errors' => [],
            'recent_alerts' => [],
            'recent_activity' => [],
            'request_metrics' => self::getRecentMetrics(),
        ];

        if (! \Illuminate\Support\Facades\Schema::hasTable('observability_error_logs') || ! \Illuminate\Support\Facades\Schema::hasTable('observability_system_alerts')) {
            $empty['recent_activity'] = self::getRecentActivityFallback();

            return $empty;
        }

        $errorCount = ObservabilityErrorLog::where('resolved', false)->where('created_at', '>=', now()->subDays(7))->count();
        $alertCount = ObservabilitySystemAlert::where('acknowledged', false)->count();
        // «أحدث الأخطاء» = القابلة للتصرف فقط؛ المحلولة تبقى في صفحة السجل الكامل (فلتر resolved)
        $recentErrors = ObservabilityErrorLog::with('user:id,name,email')
            ->where('resolved', false)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get()
            ->map(fn ($e) => [
                'id' => $e->id,
                'error_type' => $e->error_type,
                'severity' => $e->severity,
                'message' => \Str::limit($e->message, 120),
                'route' => $e->route,
                'user_id' => $e->user_id,
                'user_name' => $e->user?->name,
                'created_at' => $e->created_at->toIso8601String(),
            ]);
        $recentAlerts = ObservabilitySystemAlert::where('acknowledged', false)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'type' => $a->type,
                'severity' => $a->severity,
                'title' => $a->title,
                'message' => $a->message,
                'created_at' => $a->created_at->toIso8601String(),
            ]);
        $recentActivity = [];
        if (class_exists(AuditLog::class)) {
            $recentActivity = AuditLog::with('user:id,name,email')
                ->orderByDesc('created_at')
                ->limit(10)
                ->get()
                ->map(fn ($a) => [
                    'id' => $a->id,
                    'action' => $a->action,
                    'model_type' => $a->model_type,
                    'description' => $a->description,
                    // العلاقة أولاً (اسم محدث)، ثم لقطة الاسم وقت الحدث (للحسابات المحذوفة)
                    'user_name' => $a->user?->name ?? $a->user_name,
                    'created_at' => $a->created_at->toIso8601String(),
                ])
                ->all();
        }

        return [
            'unresolved_errors_count' => $errorCount,
            'unacknowledged_alerts_count' => $alertCount,
            'recent_errors' => $recentErrors,
            'recent_alerts' => $recentAlerts,
            'recent_activity' => $recentActivity,
            'request_metrics' => self::getRecentMetrics(),
        ];
    }

    private static function getRecentActivityFallback(): array
    {
        if (! class_exists(AuditLog::class) || ! \Illuminate\Support\Facades\Schema::hasTable('audit_logs')) {
            return [];
        }

        return AuditLog::with('user:id,name,email')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'action' => $a->action,
                'model_type' => $a->model_type,
                'description' => $a->description,
                'user_name' => $a->user?->name ?? $a->user_name,
                'created_at' => $a->created_at->toIso8601String(),
            ])
            ->all();
    }

    private static function sanitizeRequestData(array $data): array
    {
        $hidden = ['password', 'password_confirmation', 'token', 'api_token', '_token'];
        foreach ($hidden as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = '***';
            }
        }

        return array_slice($data, 0, 50);
    }

    private const ERROR_COUNTS_CACHE_KEY = 'observability:error_counts';

    private static function incrementErrorRate(): void
    {
        try {
            $bucket = now()->format('Y-m-d-H-i');
            $data = Cache::get(self::ERROR_COUNTS_CACHE_KEY, ['buckets' => []]);
            $buckets = $data['buckets'] ?? [];
            $buckets[$bucket] = ($buckets[$bucket] ?? 0) + 1;
            if (count($buckets) > self::MAX_BUCKETS) {
                ksort($buckets);
                $buckets = array_slice($buckets, -self::MAX_BUCKETS, null, true);
            }
            Cache::put(self::ERROR_COUNTS_CACHE_KEY, ['buckets' => $buckets], 3600);

            // Auto-alert when per-minute error count crosses the configured threshold.
            $rateThreshold = (int) config('observability.alert_error_rate_per_minute', 10);
            if ($rateThreshold > 0) {
                $currentCount = (int) ($buckets[$bucket] ?? 0);
                // Fire at the threshold and at every subsequent multiple to avoid duplicate spam.
                if ($currentCount >= $rateThreshold && ($currentCount % $rateThreshold) === 0) {
                    self::evaluateAlert(
                        'high_error_rate',
                        'warning',
                        'معدل أخطاء مرتفع',
                        "عدد الأخطاء في الدقيقة الحالية: {$currentCount} (الحد: {$rateThreshold})",
                        ['bucket' => $bucket, 'count' => $currentCount, 'threshold' => $rateThreshold]
                    );
                }
            }
        } catch (\Throwable $e) {
            if (str_contains($e->getMessage(), 'Too many open files') || str_contains($e->getMessage(), 'Failed to open stream')) {
                return;
            }
        }
    }

    /**
     * Sum observability error counts for minute buckets within the last N minutes (rule-based self-healing).
     */
    public static function sumErrorsInLastMinutes(int $minutes): int
    {
        if ($minutes < 1) {
            return 0;
        }
        try {
            $data = Cache::get(self::ERROR_COUNTS_CACHE_KEY, ['buckets' => []]);
            $buckets = $data['buckets'] ?? [];
            $cutoff = now()->subMinutes($minutes);
            $sum = 0;
            foreach ($buckets as $bucketKey => $count) {
                $ts = self::parseMinuteBucket($bucketKey);
                if ($ts && $ts->greaterThanOrEqualTo($cutoff)) {
                    $sum += (int) $count;
                }
            }

            return $sum;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Count requests (sample weight) where max latency in a route bucket exceeds threshold in the window.
     */
    public static function countSlowRequestsInLastMinutes(int $minutes, float $thresholdMs): int
    {
        if ($minutes < 1 || $thresholdMs <= 0) {
            return 0;
        }
        try {
            $payload = Cache::get(self::METRICS_CACHE_KEY, ['buckets' => []]);
            $buckets = $payload['buckets'] ?? [];
            $cutoff = now()->subMinutes($minutes);
            $slow = 0;
            foreach ($buckets as $bucketKey => $routes) {
                $ts = self::parseMinuteBucket($bucketKey);
                if (! $ts || $ts->lessThan($cutoff)) {
                    continue;
                }
                if (! is_array($routes)) {
                    continue;
                }
                foreach ($routes as $stats) {
                    if (! is_array($stats)) {
                        continue;
                    }
                    $maxMs = (float) ($stats['max_ms'] ?? 0);
                    if ($maxMs >= $thresholdMs) {
                        $slow += (int) ($stats['count'] ?? 0);
                    }
                }
            }

            return $slow;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private static function parseMinuteBucket(string $bucketKey): ?Carbon
    {
        try {
            return Carbon::createFromFormat('Y-m-d-H-i', $bucketKey);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** @var string Aggregated security-related signals (throttles, sync guard) per minute-bucket. */
    private const SECURITY_SIGNALS_CACHE_KEY = 'observability:security_signals';

    /**
     * Structured security log + optional per-minute counter (for dashboards / future alerting).
     * Does not log secrets; keep $context to codes and ids only.
     */
    public static function recordSecuritySignal(string $signal, array $context = []): void
    {
        if (config('observability.enabled', true)) {
            try {
                $bucket = now()->format('Y-m-d-H-i');
                $data = Cache::get(self::SECURITY_SIGNALS_CACHE_KEY, ['buckets' => []]);
                $buckets = $data['buckets'] ?? [];
                if (! isset($buckets[$bucket][$signal])) {
                    $buckets[$bucket][$signal] = 0;
                }
                $buckets[$bucket][$signal]++;
                if (count($buckets) > self::MAX_BUCKETS) {
                    ksort($buckets);
                    $buckets = array_slice($buckets, -self::MAX_BUCKETS, null, true);
                }
                $data['buckets'] = $buckets;
                Cache::put(self::SECURITY_SIGNALS_CACHE_KEY, $data, 3600);
            } catch (\Throwable $e) {
                if (! str_contains($e->getMessage(), 'Too many open files') && ! str_contains($e->getMessage(), 'Failed to open stream')) {
                    Log::channel('single')->warning('ObservabilityService::recordSecuritySignal counter failed', ['exception' => $e->getMessage()]);
                }
            }
        }

        try {
            Log::channel('security')->info($signal, array_merge([
                'timestamp' => now()->toIso8601String(),
                'ip' => request()->ip(),
                'path' => request()->path(),
                'method' => request()->method(),
                'user_id' => auth()->id(),
            ], $context));
        } catch (\Throwable) {
        }
    }
}
