<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Database circuit breaker
    |--------------------------------------------------------------------------
    */
    'db_circuit' => [
        'failure_threshold' => (int) env('RESILIENCE_DB_FAILURE_THRESHOLD', 5),
        'success_threshold' => (int) env('RESILIENCE_DB_SUCCESS_THRESHOLD', 2),
        'open_seconds' => (int) env('RESILIENCE_DB_OPEN_SECONDS', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Retry (transient errors)
    |--------------------------------------------------------------------------
    */
    'retry' => [
        'max_attempts' => (int) env('RESILIENCE_RETRY_MAX_ATTEMPTS', 3),
        'base_delay_ms' => (int) env('RESILIENCE_RETRY_BASE_DELAY_MS', 50),
        'max_delay_ms' => (int) env('RESILIENCE_RETRY_MAX_DELAY_MS', 250),
    ],

    /*
    |--------------------------------------------------------------------------
    | Request timeout (seconds; 0 = leave default)
    |--------------------------------------------------------------------------
    */
    'request_timeout_seconds' => (int) env('RESILIENCE_REQUEST_TIMEOUT_SECONDS', 60),

    /*
    |--------------------------------------------------------------------------
    | Web rate limits (0 = disabled for that bucket)
    |--------------------------------------------------------------------------
    | Guest / unauthenticated: per IP (login pages, public). Default 120/min.
    | Authenticated: per user id — avoids one IP (office NAT) starving all SPA users.
    | Superadmin bypass is applied in ThrottleWeb middleware.
    |
    | Guest login path (`/login` GET+POST only): separate bucket so legitimate login
    | bursts (NAT, k6, mobile retries) do not exhaust the general guest IP budget.
    |
    | Trusted IPs (comma-separated, e.g. load-test VPS): high guest budget only for
    | those addresses — set explicitly; empty = disabled.
    */
    'web_throttle_per_minute' => (int) env('RESILIENCE_WEB_THROTTLE_PER_MINUTE', 200),

    'web_throttle_guest_login_per_minute' => (int) env('RESILIENCE_WEB_THROTTLE_GUEST_LOGIN_PER_MINUTE', 900),

    'web_throttle_trusted_guest_per_minute' => (int) env('RESILIENCE_WEB_THROTTLE_TRUSTED_GUEST_PER_MINUTE', 20000),

    /** Exact IPs (IPv4/IPv6) that use the trusted guest bucket when unauthenticated. */
    'web_throttle_trusted_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('RESILIENCE_WEB_THROTTLE_TRUSTED_IPS', ''))))),

    'web_throttle_user_per_minute' => (int) env('RESILIENCE_WEB_THROTTLE_USER_PER_MINUTE', 800),

    /*
    |--------------------------------------------------------------------------
    | Fortify login POST throttling (email+IP by default; wider when trusted IP)
    |--------------------------------------------------------------------------
    */
    // Production-safe defaults (~OWASP ASVS auth throttle). Raise only via env / trusted IPs.
    'fortify_login_per_minute' => (int) env('RESILIENCE_FORTIFY_LOGIN_PER_MINUTE', 10),

    'fortify_login_per_minute_trusted_ip' => (int) env('RESILIENCE_FORTIFY_LOGIN_PER_MINUTE_TRUSTED_IP', 2500),

    /*
    |--------------------------------------------------------------------------
    | POST /login — per-IP capacity (bcrypt + PHP-FPM protection)
    |--------------------------------------------------------------------------
    | Second layer after general web throttles: limits how many password checks
    | can hit the app from one IP per minute, reducing worker starvation from
    | abusive parallel POST /login (Fortify's "login" limiter keys by email|IP).
    |
    | - Trusted IPs (same list as web_throttle_trusted_ips): high ceiling for k6/VPN ops.
    | - Set RESILIENCE_LOGIN_POST_IP_PER_MINUTE=0 to disable this limiter (not recommended).
    |
    | Does NOT replace bcrypt; it bounds concurrent CPU-heavy work per source IP.
    */
    'login_post_ip_per_minute' => (int) env('RESILIENCE_LOGIN_POST_IP_PER_MINUTE', 20),

    'login_post_ip_per_minute_trusted' => (int) env('RESILIENCE_LOGIN_POST_IP_PER_MINUTE_TRUSTED', 6000),

    /*
    |--------------------------------------------------------------------------
    | Light web routes (Echo companions: tiny JSON / auth)
    |--------------------------------------------------------------------------
    | Separate per-user bucket so real-time companion traffic does not exhaust
    | the general SPA limit and cause 429 during normal use under NAT.
    | Applies to: GET notifications (panel JSON), GET dashboard/updates, POST broadcasting/auth.
    */
    'web_throttle_light_user_per_minute' => (int) env('RESILIENCE_WEB_THROTTLE_LIGHT_USER_PER_MINUTE', 4000),

    /*
    |--------------------------------------------------------------------------
    | Performance / overload protection
    |--------------------------------------------------------------------------
    */
    'overload' => [
        'memory_threshold_bytes' => (int) env('RESILIENCE_MEMORY_THRESHOLD_BYTES', 0), // 0 = disabled
        'skip_heavy_when_degraded' => (bool) env('RESILIENCE_SKIP_HEAVY_WHEN_DEGRADED', true),
        /** Ops toggle: treat system as degraded (skip non-critical writes, e.g. UX analytics ingest). */
        'force_degraded' => (bool) env('SCALE_FORCE_DEGRADED', false),
        /**
         * Linux: 1m load average divided by CPU cores. When >= threshold, non-critical work is skipped (same as memory pressure).
         * Example: 0.85 ≈ heavy saturation — Inertia يُسقط adaptive UX، لقطات الحضور اليومية، وتجارب UX غير حرجة.
         * 0 = disabled (Windows/non-Linux: always off).
         */
        'load_avg_per_core_threshold' => (float) env('RESILIENCE_LOAD_AVG_PER_CORE_THRESHOLD', 0),
    ],
];
