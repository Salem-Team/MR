<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Security;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * When public registration is off, requires non-empty invite_token on the request (validated in controller).
 */
class EnsurePublicApiRegistrationAllowed
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Security::allowsPublicApiRegistration()) {
            return $next($request);
        }

        $invite = $request->input('invite_token');
        if (is_string($invite) && trim($invite) !== '') {
            return $next($request);
        }

        return response()->json([
            'message' => 'Public registration is disabled. A valid invite token is required.',
            'code' => 'REGISTRATION_DISABLED',
        ], 403);
    }
}
