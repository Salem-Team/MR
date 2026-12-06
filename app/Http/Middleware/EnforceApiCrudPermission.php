<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Responses\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Maps REST controller actions to permission slugs (view/create/edit/delete).
 * Uses Gate + cached user permission slugs — O(1) lookup, no per-request DB query.
 * Super Admin: immediate bypass (same cost as one bool check).
 */
class EnforceApiCrudPermission
{
    /** @var array<string, string> */
    private const ACTION_TO_SUFFIX = [
        'index' => 'view',
        'show' => 'view',
        'store' => 'create',
        'update' => 'edit',
        'destroy' => 'delete',
    ];

    public function handle(Request $request, Closure $next, string $permissionPrefix): Response
    {
        $user = $request->user();
        if ($user === null) {
            return ApiResponse::error('Unauthenticated.', 401, 'UNAUTHENTICATED');
        }

        if ($user->isSuperAdmin()) {
            return $next($request);
        }

        $action = $request->route()?->getActionMethod();
        if ($action === null || ! isset(self::ACTION_TO_SUFFIX[$action])) {
            return ApiResponse::error('Unsupported API route for permission mapping.', 500, 'API_ROUTE_CONFIG');
        }

        $slug = $permissionPrefix.'.'.self::ACTION_TO_SUFFIX[$action];
        if (! $user->can($slug)) {
            return ApiResponse::unauthorized('عذراً، ليس لديك الصلاحية لهذا الإجراء.');
        }

        return $next($request);
    }
}
