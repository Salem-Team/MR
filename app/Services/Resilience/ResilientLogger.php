<?php

namespace App\Services\Resilience;

use Illuminate\Support\Facades\Log;

/**
 * Safe structured (JSON-friendly) logging for observability.
 * Logging must never break the response; all writes wrapped in try/catch.
 * Includes timestamp, route, error type for production-grade observability.
 */
final class ResilientLogger
{
    public function error(string $message, array $context = []): void
    {
        $this->log('error', $message, $context);
    }

    public function warning(string $message, array $context = []): void
    {
        $this->log('warning', $message, $context);
    }

    public function log(string $level, string $message, array $context = []): void
    {
        try {
            $payload = array_merge([
                'timestamp' => now()->toIso8601String(),
                'level' => $level,
                'message' => $message,
                'route' => request()->path() ?? null,
                'method' => request()->getMethod() ?? null,
            ], $context);
            if (isset($context['exception']) && $context['exception'] instanceof \Throwable) {
                $e = $context['exception'];
                $payload['error_type'] = get_class($e);
                $payload['error_message'] = $e->getMessage();
            }
            Log::channel('single')->log($level, $message, $payload);
        } catch (\Throwable $e) {
            // Never break response; ignore logging failure
        }
    }
}
