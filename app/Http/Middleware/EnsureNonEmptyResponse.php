<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * CRITICAL: Never send an empty response body. Blank white page = empty body.
 * This middleware runs after the response is created and replaces any empty
 * body with a minimal HTML fallback so the user always sees something.
 */
class EnsureNonEmptyResponse
{
    private const FALLBACK_HTML = '<!DOCTYPE html><html dir="rtl" lang="ar"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>خطأ في الاستجابة</title></head><body><h1>خطأ في الاستجابة</h1><p>لم يُرجع الخادم محتوى. <a href="/">العودة للرئيسية</a></p></body></html>';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response instanceof Response) {
            return $response;
        }

        if ($response->getStatusCode() === 204) {
            return $response;
        }
        if ($request->path() === 'ping') {
            return $response;
        }

        $content = $response->getContent();
        if ($content !== false && $content !== '' && $content !== null) {
            return $response;
        }

        $status = $response->getStatusCode();
        if ($status < 400) {
            $status = 500;
        }

        return response(self::FALLBACK_HTML, $status)
            ->header('Content-Type', 'text/html; charset=utf-8')
            ->header('X-Empty-Response-Replaced', '1');
    }
}
