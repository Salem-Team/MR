<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Copies HttpOnly API token cookie into Authorization header for Sanctum when header absent.
 */
class AppendBearerFromApiTokenCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->bearerToken()) {
            return $next($request);
        }

        $name = (string) config('sanctum.api_token_cookie', 'crm_api_token');
        $token = $request->cookie($name);
        if (is_string($token) && $token !== '') {
            $request->headers->set('Authorization', 'Bearer '.$token);
        }

        return $next($request);
    }
}
