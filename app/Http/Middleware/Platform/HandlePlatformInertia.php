<?php

declare(strict_types=1);

namespace App\Http\Middleware\Platform;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandlePlatformInertia extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'branding' => branding()->toFrontend(),
            'appName' => branding()->displayName(),
            'locale' => app()->getLocale(),
            'admin' => fn () => $request->user('platform')?->only('name', 'email', 'must_change_password'),
            // the shared sidebar reads the user's name from here
            'auth' => fn () => ['user' => $request->user('platform')?->only('name')],
            'flash' => fn () => ['success' => $request->session()->get('success'), 'error' => $request->session()->get('error')],
        ];
    }
}
