<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Public API registration (POST /api/.../auth/register)
    |--------------------------------------------------------------------------
    | When false (recommended production): registration requires a valid invite token.
    | ALLOW_PUBLIC_REGISTRATION=true enables open signup (non-production testing only).
    | In production (APP_ENV=production) this is always false regardless of env override.
    */
    'allow_public_registration' => (string) env('APP_ENV', 'local') === 'production'
        ? false
        : (bool) env('ALLOW_PUBLIC_REGISTRATION', false),

    /*
    |--------------------------------------------------------------------------
    | API login: strict rate limiting
    |--------------------------------------------------------------------------
    | When true: route throttle stays strict and AuthController applies IP/email limiters.
    | Always true in production. Non-production: false only when LOAD_TEST_RELAX_API_LOGIN=true.
    */
    'force_api_login_rate_limit' => (string) env('APP_ENV', 'local') === 'production'
        ? true
        : ! (bool) env('LOAD_TEST_RELAX_API_LOGIN', false),

    /*
    |--------------------------------------------------------------------------
    | Progressive login lockout (web + API)
    |--------------------------------------------------------------------------
    | After max_attempts failures within attempt_window_seconds, the email is locked
    | for lock_seconds[n] (escalating). Cleared on successful authentication.
    | Aligns with OWASP ASVS V2 / NIST SP 800-63B throttling guidance.
    */
    'login_lockout' => [
        'enabled' => (bool) env('LOGIN_LOCKOUT_ENABLED', true),
        'max_attempts' => max(1, (int) env('LOGIN_LOCKOUT_MAX_ATTEMPTS', 5)),
        'attempt_window_seconds' => max(60, (int) env('LOGIN_LOCKOUT_WINDOW_SECONDS', 900)),
        'base_lock_seconds' => max(30, (int) env('LOGIN_LOCKOUT_BASE_SECONDS', 60)),
        'lock_seconds' => array_values(array_filter(array_map(
            'intval',
            explode(',', (string) env('LOGIN_LOCKOUT_SECONDS', '60,300,900,3600'))
        ), fn (int $v): bool => $v > 0)),
    ],

    /*
    |--------------------------------------------------------------------------
    | API token delivery
    |--------------------------------------------------------------------------
    | When true (default in production): token is set as HttpOnly cookie only; JSON body
    | omits accessToken except in local/testing when api_token_expose_in_json is true.
    */
    'api_token_http_only' => (bool) env('API_TOKEN_HTTP_ONLY', env('APP_ENV') === 'production'),

    'api_token_expose_in_json' => (bool) env('API_TOKEN_EXPOSE_IN_JSON', false),

    /*
    |--------------------------------------------------------------------------
    | Machine / load-test clients (k6, CI): Bearer in JSON
    |--------------------------------------------------------------------------
    | When true, requests with header X-API-Client: machine receive accessToken
    | (and refreshToken when refresh is enabled) in the JSON body. SPA browsers
    | should not send this header; production keeps HttpOnly cookies as default.
    */
    'api_machine_client_bearer' => (bool) env('API_MACHINE_CLIENT_BEARER', false),

    /*
    |--------------------------------------------------------------------------
    | OAuth-style refresh tokens (hashed at rest; plain shown once)
    |--------------------------------------------------------------------------
    | When true: shorter Sanctum access token + api_refresh_tokens row per login.
    | Requires migration. Backward compatible when false (legacy expiration only).
    */
    'api_refresh_tokens_enabled' => (bool) env('API_REFRESH_TOKENS_ENABLED', false),

    'api_refresh_token_ttl_minutes' => max(
        1,
        (int) env('API_REFRESH_TOKEN_TTL_MINUTES', 60 * 24 * 30)
    ),

    /*
    |--------------------------------------------------------------------------
    | Token fingerprint (API Sanctum sessions via user_sessions)
    |--------------------------------------------------------------------------
    | off: no check (default). log: record mismatch in auth_audit_logs only.
    | enforce: 401 and revoke the access token on IP/UA mismatch.
    */
    'api_token_fingerprint_mode' => (string) env('API_TOKEN_FINGERPRINT_MODE', 'off'),

    'api_token_fingerprint_check_ip' => (bool) env('API_TOKEN_FINGERPRINT_CHECK_IP', true),

    'api_token_fingerprint_check_ua' => (bool) env('API_TOKEN_FINGERPRINT_CHECK_UA', true),

    /*
    |--------------------------------------------------------------------------
    | Sliding access-token expiry (Sanctum PAT expires_at)
    |--------------------------------------------------------------------------
    | When true: each authenticated API request may extend expires_at by
    | sliding_extend minutes, capped at token created_at + absolute_max minutes.
    */
    'api_token_sliding_enabled' => (bool) env('API_TOKEN_SLIDING_ENABLED', false),

    'api_token_sliding_extend_minutes' => max(1, (int) env('API_TOKEN_SLIDING_EXTEND_MINUTES', 30)),

    'api_token_absolute_max_minutes' => max(1, (int) env('API_TOKEN_ABSOLUTE_MAX_MINUTES', 60 * 24 * 30)),

    /*
    |--------------------------------------------------------------------------
    | Refresh replay anomaly
    |--------------------------------------------------------------------------
    | When a revoked refresh token is presented again, revoke all Sanctum tokens for that user.
    */
    'api_anomaly_refresh_replay_revoke_all' => (bool) env('API_ANOMALY_REFRESH_REPLAY_REVOKE_ALL', true),

    /*
    |--------------------------------------------------------------------------
    | API token cookie SameSite (HttpOnly cookie set after login)
    |--------------------------------------------------------------------------
    | lax | strict | none (none requires Secure). Empty = strict in production, lax otherwise.
    */
    'api_token_cookie_same_site' => env('API_TOKEN_COOKIE_SAMESITE') !== null && env('API_TOKEN_COOKIE_SAMESITE') !== ''
        ? (string) env('API_TOKEN_COOKIE_SAMESITE')
        : null,

    /*
    |--------------------------------------------------------------------------
    | Role assignment priority (higher = more privileged). Used to block escalation.
    | Unknown slugs default to default_role_priority.
    */
    'role_assignment_priority' => [
        'superadmin' => 1000,
        'admin' => 900,
        'manager' => 700,
        'branch_manager' => 680,
        'accountant' => 600,
        'staff' => 500,
        'employee' => 400,
        'partner' => 350,
        'client' => 100,
    ],

    'default_role_priority' => 200,

    /*
    |--------------------------------------------------------------------------
    | Invite defaults
    |--------------------------------------------------------------------------
    */
    'invite_expiry_hours' => (int) env('INVITE_EXPIRY_HOURS', 168),

    /*
    |--------------------------------------------------------------------------
    | Project attachments: filesystem disk (local = private storage/app/private)
    |--------------------------------------------------------------------------
    */
    'project_attachments_disk' => env('PROJECT_ATTACHMENTS_DISK', 'local'),

];
