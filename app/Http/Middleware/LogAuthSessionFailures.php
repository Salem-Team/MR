<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class LogAuthSessionFailures
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if (! $request->is('api/*')) {
            return $response;
        }

        $status = $response->getStatusCode();
        if (! in_array($status, [401, 419], true)) {
            return $response;
        }

        $rawCookie = (string) $request->header('cookie', '');
        $cookieNames = $this->extractCookieNames($rawCookie);
        $setCookieHeaders = $response->headers->get('set-cookie', null, false);

        Log::warning('Auth session failure detected on API request', [
            'status' => $status,
            'path' => $request->path(),
            'method' => $request->method(),
            'url' => $request->fullUrl(),
            'user_id' => optional($request->user())->id,
            'session_id' => $request->hasSession() ? $request->session()->getId() : null,
            'has_laravel_session_cookie' => in_array('laravel_session', $cookieNames, true),
            'has_xsrf_cookie' => in_array(VerifyCsrfToken::COOKIE_NAME, $cookieNames, true),
            'cookie_names' => $cookieNames,
            'origin' => (string) $request->header('origin', ''),
            'referer' => (string) $request->header('referer', ''),
            'host' => (string) $request->header('host', ''),
            'x_forwarded_proto' => (string) $request->header('x-forwarded-proto', ''),
            'x_requested_with' => (string) $request->header('x-requested-with', ''),
            'response_set_cookie' => $setCookieHeaders,
        ]);

        return $response;
    }

    /**
     * @return array<int, string>
     */
    private function extractCookieNames(string $rawCookie): array
    {
        if ($rawCookie === '') {
            return [];
        }

        $names = [];
        foreach (explode(';', $rawCookie) as $part) {
            $eq = strpos($part, '=');
            if ($eq === false) {
                continue;
            }
            $name = trim(substr($part, 0, $eq));
            if ($name !== '') {
                $names[] = $name;
            }
        }

        return array_values(array_unique($names));
    }
}
