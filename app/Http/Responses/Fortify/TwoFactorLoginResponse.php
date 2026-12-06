<?php

namespace App\Http\Responses\Fortify;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;

class TwoFactorLoginResponse implements TwoFactorLoginResponseContract
{
    /**
     * @param  \Illuminate\Http\Request  $request
     */
    public function toResponse($request): JsonResponse|\Symfony\Component\HttpFoundation\RedirectResponse
    {
        if ($request->wantsJson()) {
            return new JsonResponse('', 204);
        }

        $user = $request->user();
        $home = $user instanceof User ? $user->defaultHomePath() : (string) config('fortify.home', '/dashboard');

        return redirect()->intended($home);
    }
}
