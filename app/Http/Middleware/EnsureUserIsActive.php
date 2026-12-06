<?php

namespace App\Http\Middleware;

use App\Services\UserSecurityActivityService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Block disabled/inactive users from accessing the application.
     * Must run after auth middleware.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        $user = Auth::user();

        if (! $user->isActive()) {
            $sessionId = $request->session()->getId();
            UserSecurityActivityService::recordLogout($user, $sessionId, ['reason' => 'account_disabled'], $request);
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson() || $request->header('X-Inertia')) {
                return response()->json([
                    'message' => 'تم تعطيل حسابك. يرجى التواصل مع المسؤول.',
                    'logout' => true,
                ], 403)->header('X-Inertia-Location', route('login').'?disabled=1');
            }

            return redirect()
                ->route('login')
                ->with('error', 'تم تعطيل حسابك. يرجى التواصل مع المسؤول.');
        }

        return $next($request);
    }
}
