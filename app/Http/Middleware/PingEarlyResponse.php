<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * حل جذري لـ 500 على /ping: الرد فوراً قبل تشغيل الجلسة أو قاعدة البيانات.
 * يمنع أي استثناء من middleware لاحق (Session، DB، إلخ) من إرجاع 500 لطلبات ping.
 */
class PingEarlyResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('ping') && in_array(strtoupper($request->method()), ['GET', 'HEAD'], true)) {
            return response('', 200)->header('Cache-Control', 'no-store');
        }

        return $next($request);
    }
}
