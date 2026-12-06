<?php

namespace App\Http\Middleware\HR;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EmployeeDataAccessMiddleware
{
    /**
     * Handle an incoming request for employee data access.
     *
     * This middleware ensures that:
     * - Admins and HR managers can access any employee data
     * - Regular employees can only access their own data
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['error' => 'Authentication required'], 401);
        }

        // Admins and HR managers have full access
        // Check role directly first for better performance, then use hasRole method
        if ($user->isSuperAdminOrAdmin() ||
            (method_exists($user, 'isAdmin') && $user->isAdmin() && ! $user->isBranchManager()) ||
            $user->hasRole('hr_manager')) {
            return $next($request);
        }

        // مدير فرع: نفس فرع الموظف المستهدف فقط
        if ($user->isBranchManager() && $user->branch_id) {
            $requestedUserId = $this->extractUserIdFromRequest($request);
            if ($requestedUserId && (int) $requestedUserId !== (int) $user->id) {
                $target = User::query()->whereKey($requestedUserId)->first(['id', 'branch_id']);
                if ($target && (int) ($target->branch_id ?? 0) === (int) $user->branch_id) {
                    return $next($request);
                }
            }
            if (! $requestedUserId || (int) $requestedUserId === (int) $user->id) {
                return $next($request);
            }

            return response()->json([
                'error' => 'Access denied. Branch managers can only access employees in their branch.',
            ], 403);
        }

        // For regular employees, check if they're accessing their own data
        $requestedUserId = $this->extractUserIdFromRequest($request);

        if ($requestedUserId && $requestedUserId != $user->id) {
            return response()->json([
                'error' => 'Access denied. You can only access your own data.',
            ], 403);
        }

        return $next($request);
    }

    /**
     * Extract user ID from various request formats
     */
    protected function extractUserIdFromRequest(Request $request): ?int
    {
        // Check route parameters
        if ($request->route('user')) {
            return (int) $request->route('user');
        }

        if ($request->route('employee')) {
            return (int) $request->route('employee');
        }

        // Check query parameters
        if ($request->has('user_id')) {
            return (int) $request->get('user_id');
        }

        // Check request body
        if ($request->has('user_id')) {
            return (int) $request->input('user_id');
        }

        // For attendance, leave, etc. models, check their user_id
        $modelRouteKeys = ['attendance', 'leave', 'appreciation', 'permissionRequest', 'salary'];

        foreach ($modelRouteKeys as $key) {
            $model = $request->route($key);
            if ($model && isset($model->user_id)) {
                return (int) $model->user_id;
            }
        }

        return null;
    }
}
