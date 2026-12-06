<?php

use Laravel\Sanctum\Sanctum;

return [

    /*
    |--------------------------------------------------------------------------
    | Stateful Domains
    |--------------------------------------------------------------------------
    |
    | Requests from the following domains / hosts will receive stateful API
    | authentication cookies. Typically, these should include your local
    | and production domains which access your API via a frontend SPA.
    |
    */

    'stateful' => explode(',', env('SANCTUM_STATEFUL_DOMAINS', sprintf(
        '%s%s',
        'localhost,localhost:3000,localhost:5173,127.0.0.1,127.0.0.1:8000,127.0.0.1:8001,::1',
        Sanctum::currentApplicationUrlWithPort(),
        // Sanctum::currentRequestHost(),
    ))),

    /*
    |--------------------------------------------------------------------------
    | Sanctum Guards
    |--------------------------------------------------------------------------
    |
    | This array contains the authentication guards that will be checked when
    | Sanctum is trying to authenticate a request. If none of these guards
    | are able to authenticate the request, Sanctum will use the bearer
    | token that's present on an incoming request for authentication.
    |
    */

    'guard' => ['web'],

    /*
    |--------------------------------------------------------------------------
    | Expiration Minutes
    |--------------------------------------------------------------------------
    |
    | This value controls the number of minutes until an issued token will be
    | considered expired. This will override any values set in the token's
    | "expires_at" attribute, but first-party sessions are not affected.
    |
    */

    'expiration' => env('SANCTUM_EXPIRATION') !== null && env('SANCTUM_EXPIRATION') !== ''
        ? max(1, (int) env('SANCTUM_EXPIRATION'))
        : ((string) env('APP_ENV', 'local') === 'production' ? 1440 : 10080),

    /*
    |--------------------------------------------------------------------------
    | Access token TTL when API_REFRESH_TOKENS_ENABLED=true (minutes)
    |--------------------------------------------------------------------------
    | Ignored when refresh tokens are disabled (sanctum.expiration applies).
    */
    'access_token_ttl_minutes' => env('SANCTUM_ACCESS_TOKEN_TTL_MINUTES') !== null && env('SANCTUM_ACCESS_TOKEN_TTL_MINUTES') !== ''
        ? max(1, (int) env('SANCTUM_ACCESS_TOKEN_TTL_MINUTES'))
        : 60,

    /*
    |--------------------------------------------------------------------------
    | Max personal access tokens per user (optional)
    |--------------------------------------------------------------------------
    |
    | When set (e.g. 10), oldest Sanctum tokens are removed after each new login
    | so DB growth stays bounded under many devices. Null = unlimited (default).
    |
    */

    'max_tokens_per_user' => env('SANCTUM_MAX_TOKENS_PER_USER') !== null && env('SANCTUM_MAX_TOKENS_PER_USER') !== ''
        ? (int) env('SANCTUM_MAX_TOKENS_PER_USER')
        : null,

    /*
    |--------------------------------------------------------------------------
    | Token Prefix
    |--------------------------------------------------------------------------
    |
    | Sanctum can prefix new tokens in order to take advantage of numerous
    | security scanning initiatives maintained by open source platforms
    | that notify developers if they commit tokens into repositories.
    |
    | See: https://docs.github.com/en/code-security/secret-scanning/about-secret-scanning
    |
    */

    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', ''),

    /*
    |--------------------------------------------------------------------------
    | HttpOnly API token cookie (first-party SPA)
    |--------------------------------------------------------------------------
    */
    'api_token_cookie' => env('SANCTUM_API_TOKEN_COOKIE', 'crm_api_token'),

    'api_token_cookie_path' => env('SANCTUM_API_TOKEN_COOKIE_PATH', '/api'),

    /*
    |--------------------------------------------------------------------------
    | Sanctum Middleware
    |--------------------------------------------------------------------------
    |
    | When authenticating your first-party SPA with Sanctum you may need to
    | customize some of the middleware Sanctum uses while processing the
    | request. You may change the middleware listed below as required.
    |
    */

    'middleware' => [
        'authenticate_session' => Laravel\Sanctum\Http\Middleware\AuthenticateSession::class,
        'encrypt_cookies' => Illuminate\Cookie\Middleware\EncryptCookies::class,
        'validate_csrf_token' => Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
    ],

];
