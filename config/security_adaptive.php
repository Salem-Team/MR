<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Master switch — adaptive risk engine
    |--------------------------------------------------------------------------
    | When false: no scoring, no geo, no auto-response (fully backward compatible).
    */
    'enabled' => (bool) env('SECURITY_ADAPTIVE_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | API request sampling (% of requests evaluated for risk)
    |--------------------------------------------------------------------------
    | 0 = never run mid-request risk (login-only). 5–10 recommended if enabled.
    */
    'risk_sample_percent' => max(0, min(100, (int) env('SECURITY_ADAPTIVE_RISK_SAMPLE_PERCENT', 0))),

    /*
    |--------------------------------------------------------------------------
    | Score weights (0–100 cumulative cap applied in engine)
    |--------------------------------------------------------------------------
    */
    'weight_ip_change' => max(0, (int) env('SECURITY_ADAPTIVE_WEIGHT_IP', 18)),
    'weight_country_change' => max(0, (int) env('SECURITY_ADAPTIVE_WEIGHT_COUNTRY', 35)),
    'weight_ua_change' => max(0, (int) env('SECURITY_ADAPTIVE_WEIGHT_UA', 15)),
    'weight_request_rate' => max(0, (int) env('SECURITY_ADAPTIVE_WEIGHT_RATE', 22)),
    'weight_refresh_replay' => max(0, (int) env('SECURITY_ADAPTIVE_WEIGHT_REPLAY', 50)),

    'weight_impossible_travel' => max(0, (int) env('SECURITY_ADAPTIVE_WEIGHT_TRAVEL', 40)),

    'band_low_max' => max(0, (int) env('SECURITY_ADAPTIVE_BAND_LOW_MAX', 39)),
    'band_medium_max' => max(0, (int) env('SECURITY_ADAPTIVE_BAND_MEDIUM_MAX', 69)),

    /*
    |--------------------------------------------------------------------------
    | Auto-response when risk band is high
    |--------------------------------------------------------------------------
    */
    'auto_revoke_token_on_high' => (bool) env('SECURITY_ADAPTIVE_AUTO_REVOKE_TOKEN', true),
    'auto_revoke_all_sessions_on_high' => (bool) env('SECURITY_ADAPTIVE_AUTO_REVOKE_ALL', false),

    'auto_response_on_medium' => (bool) env('SECURITY_ADAPTIVE_AUTO_LOG_MEDIUM', true),

    /*
    |--------------------------------------------------------------------------
    | Geo / impossible travel
    |--------------------------------------------------------------------------
    | provider: none | http_ipapi  (public HTTP, cached — use only if acceptable for your policy)
    */
    'geo_provider' => (string) env('SECURITY_GEO_PROVIDER', 'none'),

    'geo_cache_ttl_seconds' => max(60, (int) env('SECURITY_GEO_CACHE_TTL', 86400)),

    /*
    | Minimum plausible speed km/h between last and current point.
    | If implied speed exceeds this (distance / elapsed time), flag travel anomaly.
    */
    'impossible_travel_max_kmh' => max(1, (float) env('SECURITY_IMPOSSIBLE_TRAVEL_MAX_KMH', 900)),

    'impossible_travel_min_hours' => max(0.01, (float) env('SECURITY_IMPOSSIBLE_TRAVEL_MIN_HOURS', 0.05)),

    /*
    |--------------------------------------------------------------------------
    | Token abuse (sliding window per Sanctum token id)
    |--------------------------------------------------------------------------
    */
    'token_rate_window_seconds' => max(10, (int) env('SECURITY_TOKEN_RATE_WINDOW', 60)),
    'token_rate_max_requests' => max(1, (int) env('SECURITY_TOKEN_RATE_MAX', 300)),

    /*
    |--------------------------------------------------------------------------
    | Alerts
    |--------------------------------------------------------------------------
    */
    'alert_email_enabled' => (bool) env('SECURITY_ALERT_EMAIL_ENABLED', false),

    'alert_webhook_enabled' => (bool) env('SECURITY_ALERT_WEBHOOK_ENABLED', false),

    'alert_webhook_url' => env('SECURITY_ALERT_WEBHOOK_URL'),

    'alert_on_medium' => (bool) env('SECURITY_ALERT_ON_MEDIUM', false),

    'notify_user_on_high' => (bool) env('SECURITY_NOTIFY_USER_ON_HIGH', false),

];
