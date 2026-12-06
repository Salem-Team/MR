<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Observability & Monitoring
    |--------------------------------------------------------------------------
    */

    'enabled' => env('OBSERVABILITY_ENABLED', true),
    'alerts_enabled' => env('OBSERVABILITY_ALERTS_ENABLED', true),

    'slow_request_threshold_ms' => (int) env('OBSERVABILITY_SLOW_REQUEST_MS', 2000),
    'slow_query_threshold_ms' => (int) env('OBSERVABILITY_SLOW_QUERY_MS', 1000),

    'health_detailed_public' => env('HEALTH_DETAILED_PUBLIC', false),

    /** When true, GET /api/health includes queue depth + Redis memory (best-effort; opt-in for production). */
    'health_index_extended' => (bool) env('OBSERVABILITY_HEALTH_INDEX_EXTENDED', false),

    /*
    | Alert thresholds (for automatic alerts).
    */
    'alert_latency_ms' => (int) env('OBSERVABILITY_ALERT_LATENCY_MS', 5000),
    'alert_error_rate_per_minute' => (int) env('OBSERVABILITY_ALERT_ERROR_RATE', 10),

    /*
    | Security: failed login alert (observability:security-scan).
    */
    'failed_login_window_minutes' => (int) env('OBSERVABILITY_FAILED_LOGIN_WINDOW_MINUTES', 15),
    'failed_login_alert_threshold' => (int) env('OBSERVABILITY_FAILED_LOGIN_ALERT_THRESHOLD', 5),

    /*
    | Send email when a critical alert is created (set ALERT_EMAIL in .env).
    */
    'alert_email_enabled' => env('OBSERVABILITY_ALERT_EMAIL_ENABLED', false),
    'alert_email' => env('ALERT_EMAIL'),

    /*
    | Telegram alerts (bot from @BotFather, chat id from getUpdates).
    */
    'alert_telegram_enabled' => env('OBSERVABILITY_ALERT_TELEGRAM_ENABLED', false),
    'telegram_bot_token' => env('TELEGRAM_ALERT_BOT_TOKEN'),
    'telegram_chat_id' => env('TELEGRAM_ALERT_CHAT_ID'),

    /*
    | Cron / external watchdog: GET /api/health and optionally trigger self-healing.
    */
    'health_watch_enabled' => env('OBSERVABILITY_HEALTH_WATCH_ENABLED', false),
    'health_watch_url' => env('OBSERVABILITY_HEALTH_WATCH_URL'),
    'health_watch_self_heal' => env('OBSERVABILITY_HEALTH_WATCH_SELF_HEAL', false),
];
