<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class NormalizeSystemDateTimeResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response instanceof JsonResponse) {
            return $response;
        }

        try {
            $data = $response->getData(true);
            if (is_array($data)) {
                $response->setData(system_format_payload_dates($data, $request->hasHeader('X-Inertia')));
            }
        } catch (\Throwable) {
            // Never break response due to normalization issues.
        }

        return $response;
    }
}
