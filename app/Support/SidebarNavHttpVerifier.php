<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * يمرّر كل مسارات السايدبار عبر الـ HTTP kernel كمستخدم مسجّل (مثل المتصفح لأول زيارة)
 * ويتحقق من 200 + وجود حمولة Inertia في HTML (فرونت + باك).
 */
final class SidebarNavHttpVerifier
{
    /**
     * استجابة زيارة Inertia الأولى: HTML يحتوي data-page أو JSON مضمّن بـ component+props.
     */
    public static function looksLikeInertiaPageResponse(string $content): bool
    {
        if (str_contains($content, 'data-page=') || str_contains($content, 'data-page="')) {
            return true;
        }

        return str_contains($content, '"component"')
            && str_contains($content, '"props"')
            && (str_contains($content, '"url"') || str_contains($content, '@vite'));
    }

    /**
     * @return array<string, string> متغيرات SERVER لطلبات CLI تتماشى مع APP_URL (مهم مع tenant/URLs).
     */
    public static function serverVarsForAppUrl(): array
    {
        $url = (string) config('app.url', 'http://localhost');
        $parts = parse_url($url) ?: [];
        $scheme = $parts['scheme'] ?? 'http';
        $host = $parts['host'] ?? 'localhost';
        $port = $parts['port'] ?? null;
        $httpHost = $host;
        if ($port !== null && ! in_array((int) $port, [80, 443], true)) {
            $httpHost .= ':'.$port;
        }

        return [
            'HTTP_HOST' => $httpHost,
            'SERVER_NAME' => $host,
            'SERVER_PORT' => (string) ($port ?? ($scheme === 'https' ? 443 : 80)),
            'REQUEST_SCHEME' => $scheme,
            'HTTPS' => $scheme === 'https' ? 'on' : '',
            'SERVER_PROTOCOL' => 'HTTP/1.1',
        ];
    }

    /**
     * @return list<string> رسائل فشل؛ فارغ إذا نجح الكل
     */
    public static function failedFullStackResponses(Kernel $kernel, User $user): array
    {
        /** @var list<string> $uris */
        $uris = config('sidebar_nav_paths.get_uris', []);
        $failures = [];

        Auth::shouldUse('web');

        foreach ($uris as $uri) {
            $parsed = parse_url($uri);
            $path = $parsed['path'] ?? '/';
            if ($path === '') {
                $path = '/';
            }
            $query = [];
            if (! empty($parsed['query'])) {
                parse_str($parsed['query'], $query);
            }

            $requestUri = $path;
            if (! empty($parsed['query'])) {
                $requestUri .= '?'.$parsed['query'];
            }

            $server = array_merge(self::serverVarsForAppUrl(), [
                'REQUEST_URI' => $requestUri,
                'HTTP_ACCEPT' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.8',
                'HTTP_ACCEPT_ENCODING' => 'identity',
                'REMOTE_ADDR' => '127.0.0.1',
            ]);

            $request = Request::create($path, 'GET', $query, [], [], $server);

            Auth::guard('web')->setUser($user);

            try {
                $response = $kernel->handle($request);
                $status = $response->getStatusCode();
                $content = $response->getContent();
                $ctype = (string) $response->headers->get('Content-Type', '');

                if ($status !== 200) {
                    $failures[] = sprintf('%s → HTTP %s', $uri, $status);
                } elseif (! is_string($content) || $content === '') {
                    $failures[] = sprintf('%s → HTTP 200 but empty body', $uri);
                } elseif (! str_contains(strtolower($ctype), 'text/html')) {
                    $failures[] = sprintf('%s → HTTP 200 but Content-Type is not HTML (%s)', $uri, $ctype);
                } elseif (! self::looksLikeInertiaPageResponse($content)) {
                    $failures[] = sprintf('%s → HTTP 200 HTML but missing Inertia page shell', $uri);
                }
            } catch (\Throwable $e) {
                $failures[] = sprintf('%s → %s', $uri, $e->getMessage());
            } finally {
                if (isset($response)) {
                    $kernel->terminate($request, $response);
                }
            }
        }

        return $failures;
    }
}
