<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Compress response with gzip when client supports it.
 * Reduces payload size significantly for HTML/JSON (e.g. 70%+) and improves TTI.
 * Skip in debug and for small responses.
 */
class CompressResponse
{
    private const MIN_LENGTH = 1024;

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->shouldCompress($request, $response)) {
            return $response;
        }

        $content = $response->getContent();
        if ($content === false || strlen($content) < self::MIN_LENGTH) {
            return $response;
        }

        $compressed = @gzencode($content, 6);
        if ($compressed === false) {
            return $response;
        }

        $response->setContent($compressed);
        $response->headers->set('Content-Encoding', 'gzip');
        $response->headers->set('Vary', 'Accept-Encoding');
        $response->headers->remove('Content-Length');

        return $response;
    }

    private function shouldCompress(Request $request, Response $response): bool
    {
        if (config('app.debug')) {
            return false;
        }

        $accept = $request->header('Accept-Encoding', '');
        if (! is_string($accept) || stripos($accept, 'gzip') === false) {
            return false;
        }

        $type = $response->headers->get('Content-Type', '');
        $compressible = str_contains($type, 'text/html')
            || str_contains($type, 'application/json')
            || str_contains($type, 'text/plain')
            || str_contains($type, 'application/javascript');

        return $compressible
            && $response->getStatusCode() === 200
            && ! $response->headers->has('Content-Encoding');
    }
}
