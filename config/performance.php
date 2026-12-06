<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Max items per page (pagination)
    |--------------------------------------------------------------------------
    | Prevents excessive payload and DB load; user per_page is capped to this.
    */
    'max_per_page' => (int) env('PERFORMANCE_MAX_PER_PAGE', 100),

    /*
    |--------------------------------------------------------------------------
    | API rate limit (requests per minute per user/IP)
    |--------------------------------------------------------------------------
    | When CACHE_STORE=redis, rate limits are stored in Redis (shared across workers).
    */
    'api_rate_limit_per_minute' => (int) env('API_RATE_LIMIT_PER_MINUTE', 480),

    /*
    |--------------------------------------------------------------------------
    | Finance web mutations (POST/PUT/PATCH/DELETE under /finance/*)
    |--------------------------------------------------------------------------
    | Per authenticated user, per minute. GET listing/report views use global web throttle only.
    */
    'finance_mutation_limit_per_minute' => (int) env('PERFORMANCE_FINANCE_MUTATION_LIMIT_PER_MINUTE', 120),

    /** GET /notifications (لوحة الجرس) — كافٍ مع الكاش؛ يمنع إساءة الاستخدام */
    'notifications_poll_per_minute' => (int) env('NOTIFICATIONS_POLL_PER_MINUTE', 90),

    /*
    |--------------------------------------------------------------------------
    | Dashboard cache TTL (seconds)
    |--------------------------------------------------------------------------
    | Cached dashboard data per user + date range. 90–300 recommended (production: 300 for ≤150ms).
    | Cache is also invalidated when tasks, invoices, attendance, etc. change (version bump).
    | 0 = disable cache.
    */
    'dashboard_cache_ttl' => (int) env('CACHE_TTL_DASHBOARD', 90),

    /*
    |--------------------------------------------------------------------------
    | Default per_page when not specified
    |--------------------------------------------------------------------------
    */
    'default_per_page' => 15,

    /*
    |--------------------------------------------------------------------------
    | Slow request logging (for optimization loop)
    |--------------------------------------------------------------------------
    | When enabled, any request exceeding this many seconds is logged.
    */
    'log_slow_requests' => env('PERFORMANCE_LOG_SLOW_REQUESTS', false),
    'slow_request_threshold_seconds' => (float) env('PERFORMANCE_SLOW_REQUEST_THRESHOLD', 2.0),

    /*
    |--------------------------------------------------------------------------
    | Health response cache TTL (seconds)
    |--------------------------------------------------------------------------
    | GET /api/health: when public index is deep, cache the full JSON payload.
    | 30–120 recommended. 0 = disable live recomputation each request.
    */
    'health_response_cache_ttl' => (int) env('HEALTH_RESPONSE_CACHE_TTL', 60),

    /*
    |--------------------------------------------------------------------------
    | Public /api/health payload
    |--------------------------------------------------------------------------
    | When true (default), /api/health runs DB/cache/redis/queue/disk probes (see HealthController).
    | When false, returns only { status, timestamp } unless HEALTH_PRELOAD_STATIC short-circuits.
    */
    'health_public_index_deep' => (bool) env('HEALTH_PUBLIC_INDEX_DEEP', true),

    /*
    |--------------------------------------------------------------------------
    | OPcache preload static health (optional)
    |--------------------------------------------------------------------------
    | When true, $GLOBALS['health_response'] from preload.php bypasses deep checks (fast but stale).
    */
    'health_preload_response_enabled' => (bool) env('HEALTH_PRELOAD_STATIC', false),

    /*
    |--------------------------------------------------------------------------
    | Disk warning / critical thresholds (percent free)
    |--------------------------------------------------------------------------
    */
    'health_disk_warn_free_percent' => (float) env(
        'HEALTH_DISK_WARN_FREE_PERCENT',
        env('APP_ENV') === 'testing' ? 0 : 10
    ),
    'health_disk_critical_free_percent' => (float) env(
        'HEALTH_DISK_CRITICAL_FREE_PERCENT',
        env('APP_ENV') === 'testing' ? 0 : 5
    ),

    /*
    |--------------------------------------------------------------------------
    | Dashboard /updates JSON cache (seconds)
    |--------------------------------------------------------------------------
    | GET /dashboard/updates: optional micro-cache to cap DB load when many users poll.
    | 0 = disabled (default). Try 5–15 under Redis on a busy single VPS; live attendance lags by this much.
    */
    'dashboard_updates_cache_ttl' => (int) env('DASHBOARD_UPDATES_CACHE_TTL', 0),
];
