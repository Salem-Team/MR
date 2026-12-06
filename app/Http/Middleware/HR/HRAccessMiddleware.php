<?php

namespace App\Http\Middleware\HR;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class HRAccessMiddleware
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['error' => 'Authentication required'], 401);
        }

        // If no specific roles are required, just check if user is authenticated
        if (empty($roles)) {
            return $next($request);
        }

        // Laravel passes middleware params as one string e.g. "admin,hr_manager,employee,staff"
        if (count($roles) === 1 && str_contains($roles[0], ',')) {
            $roles = array_map('trim', explode(',', $roles[0]));
        }

        // Superadmin has access to everything - ALWAYS ALLOW
        if ($user->isSuperAdmin()) {
            return $next($request);
        }

        // For other users, check if they have the required roles
        $hasRequiredRole = false;
        foreach ($roles as $role) {
            // Check both the simple role field and the hasRole method for compatibility
            if ($user->role === $role) {
                $hasRequiredRole = true;
                break;
            }

            // Also check if user has the role through the roles relationship
            if (method_exists($user, 'hasRole') && $user->hasRole($role)) {
                $hasRequiredRole = true;
                break;
            }
        }

        if (! $hasRequiredRole) {
            return response()->json([
                'error' => 'Insufficient permissions for HR operations',
                'required_roles' => $roles,
                'user_role' => $user->role,
                'user_id' => $user->id,
            ], 403);
        }

        return $next($request);
    }
}
