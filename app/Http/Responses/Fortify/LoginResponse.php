<?php

namespace App\Http\Responses\Fortify;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

class LoginResponse implements LoginResponseContract
{
    /**
     * @param  \Illuminate\Http\Request  $request
     */
    public function toResponse($request): JsonResponse|\Symfony\Component\HttpFoundation\RedirectResponse
    {
        if ($request->wantsJson()) {
            return response()->json(['two_factor' => false]);
        }

        $user = $request->user();
        $home = $user instanceof User ? $user->defaultHomePath() : (string) config('fortify.home', '/dashboard');

        return redirect()->intended($home);
    }
}
