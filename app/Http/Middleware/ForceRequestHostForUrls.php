<?php

namespace App\Http\Middleware;

use App\Support\Platform\Tenancy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * في التطوير: جعل route() و redirect() يستخدمان نفس الـ host الذي فتح منه المستخدم التطبيق
 * (localhost vs 127.0.0.1) لتجنب CORS عند إعادة التوجيه من localhost إلى 127.0.0.1.
 */
class ForceRequestHostForUrls
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = $request->getHost();
        $isLocalHost = in_array($host, ['localhost', '127.0.0.1', '::1'], true);

        // دائماً: إذا الطلب من localhost أو 127.0.0.1 استخدم نفس الـ host لجميع الروابط
        // (سواء APP_ENV=local أو production) لتجنب CORS عند فتح 127.0.0.1 بينما APP_URL=localhost.
        if ($isLocalHost) {
            $port = $request->getPort();
            $scheme = $request->getScheme();
            $portSegment = ($port && ! in_array((int) $port, [80, 443], true)) ? ':'.$port : '';
            $root = $scheme.'://'.$host.$portSegment;
            URL::forceRootUrl($root);

            return $next($request);
        }

        // لوحة المستأجرين ومواقعهم: APP_URL هو موقع الشركة الأصلية، والمتصفح يرفض ملفات الواجهة من دومين آخر
        if (Tenancy::hostType() !== Tenancy::HOST_DEFAULT) {
            URL::forceRootUrl(config('platform.url_scheme').'://'.$request->getHttpHost());
            URL::forceScheme(config('platform.url_scheme'));

            return $next($request);
        }

        // الإنتاج (وليس من localhost): فرض APP_URL لضمان روابط صحيحة خلف reverse proxy
        if (! app()->environment('local')) {
            $appUrl = rtrim((string) config('app.url'), '/');
            if ($appUrl === '') {
                $scheme = $request->header('X-Forwarded-Proto', $request->getScheme());
                $host = $request->header('X-Forwarded-Host', $request->getHost());
                $port = in_array((int) $request->getPort(), [80, 443], true) ? '' : (':'.$request->getPort());
                $appUrl = $scheme.'://'.$host.$port;
            }
            if ($appUrl !== '') {
                URL::forceRootUrl($appUrl);
                if (str_starts_with($appUrl, 'https://')) {
                    URL::forceScheme('https');
                }
            }
        }

        return $next($request);
    }
}
