<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureClientMustChangePassword
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        if (strtolower((string) $user->role) !== 'client' || ! (bool) $user->must_change_password) {
            return $next($request);
        }

        $routeName = (string) optional($request->route())->getName();
        $allowedRouteNames = [
            'account.settings',
            'account.security',
            'user-password.update',
            'logout',
            'login',
        ];
        if (in_array($routeName, $allowedRouteNames, true)) {
            return $next($request);
        }

        $allowedPaths = [
            '/account/settings',
            '/account/security',
            '/user/password',
            '/logout',
        ];
        if (in_array($request->getPathInfo(), $allowedPaths, true)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'يجب تغيير كلمة المرور قبل متابعة استخدام الحساب.',
                'redirect_to' => route('account.settings'),
            ], 423);
        }

        return redirect()
            ->route('account.settings')
            ->with('warning', 'تم إنشاء كلمة المرور الأولية من الإدارة. يرجى تعيين كلمة مرورك الجديدة للمتابعة.');
    }
}
