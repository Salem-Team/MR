<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cache GET /up (Laravel health) across PHP-FPM workers.
 *
 * Per-process static caching alone fails under load: each worker pays full bootstrap once,
 * which dominated latency (~1s avg @ 50 conn in production wrk). Shared cache (Redis when
 * configured) yields one cold path per TTL window for the whole pool.
 */
class CacheUpResponse
{
    private const CACHE_KEY = 'http:up:payload:v2';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->method() !== 'GET' || trim($request->path(), '/') !== 'up') {
            return $next($request);
        }

        $ttl = (int) config('performance.health_response_cache_ttl', 0);

        static $localUntil = 0;
        /** @var array{body: string, headers: array<string, string>}|null $localPayload */
        static $localPayload = null;
        if ($ttl > 0 && is_array($localPayload) && time() < $localUntil) {
            return $this->fromPayload($localPayload);
        }

        if ($ttl > 0) {
            try {
                $payload = Cache::get(self::CACHE_KEY);
                if (is_array($payload) && isset($payload['body']) && is_string($payload['body'])) {
                    $localPayload = $payload;
                    $localUntil = time() + max(1, $ttl);

                    return $this->fromPayload($payload);
                }
            } catch (\Throwable) {
                // fall through — cache store may be unavailable during incidents
            }
        }

        $response = $next($request);

        if ($ttl > 0 && $response->getStatusCode() === 200) {
            $payload = [
                'body' => (string) $response->getContent(),
                'headers' => $this->copySafeHeaders($response),
            ];
            try {
                Cache::put(self::CACHE_KEY, $payload, $ttl);
                $localPayload = $payload;
                $localUntil = time() + max(1, $ttl);
            } catch (\Throwable) {
                // ignore
            }
        }

        return $response;
    }

    /**
     * @param  array{body: string, headers: array<string, string>}  $payload
     */
    private function fromPayload(array $payload): Response
    {
        return response($payload['body'], 200, $payload['headers']);
    }

    /**
     * @return array<string, string>
     */
    private function copySafeHeaders(Response $response): array
    {
        $headers = [];
        if ($response->headers->has('Content-Type')) {
            $headers['Content-Type'] = (string) $response->headers->get('Content-Type');
        }

        return $headers;
    }
}
