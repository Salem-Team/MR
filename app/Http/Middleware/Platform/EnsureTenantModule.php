<?php

declare(strict_types=1);

namespace App\Http\Middleware\Platform;

use App\Support\Platform\Tenancy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** URL fence around modules the tenant did not buy; holds even where a controller checks roles instead of permissions. */
class EnsureTenantModule
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->path() === '/' && ! Tenancy::hasModule('website')) {
            return redirect('/dashboard');
        }
        abort_if(Tenancy::deniesPath($request->path()), 403, 'هذه الخدمة غير مفعّلة في اشتراككم.');

        return $next($request);
    }
}
