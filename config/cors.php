<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    // نفس أصل الطلب في التطوير (راجع ForceRequestHostForUrls). في local نسمح بـ localhost و 127.0.0.1 و Vite.
    'allowed_origins' => array_filter(array_merge(
        [rtrim(config('app.url', ''), '/')],
        config('app.env') === 'local'
            ? [
                'http://127.0.0.1:8000',
                'http://localhost:8000',
                'http://127.0.0.1:5173',
                'http://localhost:5173',
                env('VITE_DEV_ORIGIN'),
            ]
            : []
    )),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];
