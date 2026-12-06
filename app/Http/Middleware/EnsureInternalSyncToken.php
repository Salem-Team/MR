<?php

namespace App\Http\Middleware;

use App\Http\Responses\ApiResponse;
use App\Services\ObservabilityService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protects internal sync API: token + optional IP whitelist.
 * Use only on routes that must be called by your sync client (e.g. local dev machine).
 */
class EnsureInternalSyncToken
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('sync.enabled', false)) {
            ObservabilityService::recordSecuritySignal('sync_guard_rejected', ['code' => 'SYNC_DISABLED']);

            return ApiResponse::error('Sync API is disabled.', 403, 'SYNC_DISABLED');
        }

        $secret = (string) config('sync.secret');
        if ($secret === '') {
            ObservabilityService::recordSecuritySignal('sync_guard_rejected', ['code' => 'SYNC_MISCONFIGURED']);

            return ApiResponse::error('Sync secret not configured.', 503, 'SYNC_MISCONFIGURED');
        }

        $minLen = (int) config('sync.min_secret_length', 32);
        if (app()->environment('production') && strlen($secret) < $minLen) {
            ObservabilityService::recordSecuritySignal('sync_guard_rejected', ['code' => 'SYNC_SECRET_WEAK']);

            return ApiResponse::error(
                'Sync secret is too short for production. Set SYNC_SECRET to a long random value.',
                503,
                'SYNC_SECRET_WEAK'
            );
        }

        $token = $request->header('X-Internal-Sync-Token') ?? $request->input('_sync_token');
        if (! hash_equals($secret, (string) $token)) {
            ObservabilityService::recordSecuritySignal('sync_guard_rejected', ['code' => 'SYNC_UNAUTHORIZED']);

            return ApiResponse::error('Invalid or missing sync token.', 401, 'SYNC_UNAUTHORIZED');
        }

        $whitelist = config('sync.ip_whitelist', []);
        $requireIp = (bool) config('sync.require_ip_whitelist', false);
        if ($requireIp && ! is_array($whitelist)) {
            $whitelist = [];
        }
        if ($requireIp && $whitelist === []) {
            ObservabilityService::recordSecuritySignal('sync_guard_rejected', ['code' => 'SYNC_IP_REQUIRED']);

            return ApiResponse::error(
                'Sync IP whitelist is required but empty. Set SYNC_IP_WHITELIST or disable SYNC_REQUIRE_IP_WHITELIST in non-production.',
                403,
                'SYNC_IP_REQUIRED'
            );
        }
        if (! empty($whitelist)) {
            $ip = $request->ip();
            if (! in_array($ip, $whitelist, true)) {
                ObservabilityService::recordSecuritySignal('sync_guard_rejected', ['code' => 'SYNC_IP_FORBIDDEN']);

                return ApiResponse::error('IP not allowed for sync.', 403, 'SYNC_IP_FORBIDDEN');
            }
        }

        return $next($request);
    }
}
