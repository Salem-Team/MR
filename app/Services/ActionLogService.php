<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * Production readiness: structured logging for user actions and security events.
 * Logs include: timestamp, user_id, action, module, status, ip_address.
 */
class ActionLogService
{
    public static function action(
        string $action,
        string $module,
        string $status = 'success',
        ?array $extra = null
    ): void {
        $payload = array_filter([
            'timestamp' => now()->toIso8601String(),
            'user_id' => auth()->id(),
            'action' => $action,
            'module' => $module,
            'status' => $status,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'url' => request()->fullUrl(),
            'method' => request()->method(),
        ]);
        if ($extra !== null) {
            $payload['extra'] = $extra;
        }
        Log::channel('action')->info('action', $payload);
    }

    public static function security(
        string $action,
        string $status = 'success',
        ?array $extra = null
    ): void {
        $payload = array_filter([
            'timestamp' => now()->toIso8601String(),
            'user_id' => auth()->id(),
            'action' => $action,
            'module' => 'security',
            'status' => $status,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'url' => request()->fullUrl(),
        ]);
        if ($extra !== null) {
            $payload['extra'] = $extra;
        }
        Log::channel('security')->info('security', $payload);
    }

    /**
     * Security channel log without current HTTP request (e.g. after-login queue job).
     */
    public static function securityFromContext(
        int $userId,
        string $action,
        string $status = 'success',
        ?array $extra = null,
        ?string $ip = null,
        ?string $userAgent = null,
    ): void {
        $payload = array_filter([
            'timestamp' => now()->toIso8601String(),
            'user_id' => $userId,
            'action' => $action,
            'module' => 'security',
            'status' => $status,
            'ip_address' => $ip,
            'user_agent' => $userAgent,
            'url' => null,
        ]);
        if ($extra !== null) {
            $payload['extra'] = $extra;
        }
        Log::channel('security')->info('security', $payload);
    }
}
