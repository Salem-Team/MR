<?php

declare(strict_types=1);

namespace App\Http\Middleware\Platform;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user('platform');
        if ($admin === null) {
            return redirect('/login');
        }
        if ($admin->must_change_password && ! $request->is('password', 'logout')) {
            return redirect('/password');
        }

        return $next($request);
    }
}
