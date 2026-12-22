<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Sibling apps on *.rootk-eg.com set "XSRF-TOKEN" for the whole parent domain, which shadows ours in the
 * browser and makes every POST fail with 419. An app-specific cookie name cannot collide.
 */
class VerifyCsrfToken extends ValidateCsrfToken
{
    /** Keep in sync with XSRF_COOKIE_NAME in resources/js/utils/xsrfHeaders.ts */
    public const COOKIE_NAME = 'MR-XSRF-TOKEN';

    protected function newCookie($request, $config)
    {
        $cookie = parent::newCookie($request, $config);

        return new Cookie(
            self::COOKIE_NAME,
            $cookie->getValue(),
            $cookie->getExpiresTime(),
            $cookie->getPath(),
            $cookie->getDomain(),
            $cookie->isSecure(),
            $cookie->isHttpOnly(),
            $cookie->isRaw(),
            $cookie->getSameSite(),
            $cookie->isPartitioned()
        );
    }
}
