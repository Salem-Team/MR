<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** الحفظ والحذف من داخل /hr/settings يرجع لنفس التبويب بدل صفحة المورد */
class StayOnHrSettings
{
    public function handle(Request $request, Closure $next): mixed
    {
        $response = $next($request);
        $referer = (string) $request->headers->get('referer');

        if (! $request->isMethodSafe() && $response instanceof RedirectResponse && parse_url($referer, PHP_URL_PATH) === route('hr.settings', absolute: false)) {
            $response->setTargetUrl($referer);
        }

        return $response;
    }
}
