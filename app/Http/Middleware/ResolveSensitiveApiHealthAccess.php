<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reads api_security.secure_sensitive_health at request time (route file config is loaded once).
 * When true: require Sanctum user + api.health.sensitive (Super Admin bypass).
 * When false: allow anonymous (legacy probes).
 */
class ResolveSensitiveApiHealthAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! (bool) config('api_security.secure_sensitive_health', true)) {
            return $next($request);
        }

        $user = $request->user('sanctum') ?? Auth::guard('sanctum')->user();
        if ($user === null) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($user->isSuperAdmin()) {
            return $next($request);
        }

        $perm = (string) config('api_security.sensitive_health_permission', 'api.health.sensitive');
        if ($perm === '' || ! $user->can($perm)) {
            return response()->json(['message' => 'عذراً، ليس لديك الصلاحية لهذا الإجراء.'], 403);
        }

        return $next($request);
    }
}
