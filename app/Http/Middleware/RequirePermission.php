<?php

namespace App\Http\Middleware;

use App\Support\Platform\Tenancy;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Require a single permission (Gate) for the request.
 * Use in routes: ->middleware('permission:finance.invoices.create')
 * Alias: 'permission' => RequirePermission::class (with parameter permission slug)
 */
class RequirePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        if (! $request->user()) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }
            if ($request->header('X-Inertia')) {
                throw new AuthenticationException('Unauthenticated.');
            }

            return redirect()->guest(route('login'));
        }

        // Align with User::hasPermission / Gate::before (defense in depth for route middleware)
        if ($request->user()->isSuperAdmin() && ! Tenancy::deniesPermission($permission)) {
            return $next($request);
        }

        if (! $request->user()->can($permission)) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => 'عذراً، ليس لديك الصلاحية لهذا الإجراء.'], 403);
            }
            if ($request->header('X-Inertia')) {
                throw new AuthorizationException('عذراً، ليس لديك الصلاحية لهذا الإجراء.');
            }
            abort(403, 'Unauthorized.');
        }

        return $next($request);
    }
}
