<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Light hardening: strip null bytes from string inputs; log suspicious patterns (no blocking).
 */
class SecurityRequestHardening
{
    public function handle(Request $request, Closure $next): Response
    {
        $this->stripNullBytes($request);

        if ($this->looksSuspicious($request)) {
            Log::channel('single')->warning('security_suspicious_request', [
                'ip' => $request->ip(),
                'path' => $request->path(),
                'method' => $request->method(),
                'ua' => substr((string) $request->userAgent(), 0, 200),
            ]);
        }

        return $next($request);
    }

    private function stripNullBytes(Request $request): void
    {
        $input = $request->all();
        $clean = $this->recursiveStripNulls($input);
        $request->merge($clean);
    }

    private function recursiveStripNulls(mixed $data): mixed
    {
        if (is_string($data)) {
            return str_replace("\0", '', $data);
        }
        if (is_array($data)) {
            $out = [];
            foreach ($data as $k => $v) {
                $out[$k] = $this->recursiveStripNulls($v);
            }

            return $out;
        }

        return $data;
    }

    private function looksSuspicious(Request $request): bool
    {
        $blob = json_encode($request->all());
        if (! is_string($blob)) {
            return false;
        }

        return str_contains($blob, '../')
            || str_contains($blob, '..\\')
            || preg_match('/<script[\s>]/i', $blob) === 1;
    }
}
