<?php

/**
 * Rule-based self-healing (no ML). Master switch off by default.
 *
 * @see deployment/SELF-HEALING-SYSTEM-REPORT.md
 */
return [

    'enabled' => env('SELF_HEALING_ENABLED', false),

    'cooldown_minutes' => (int) env('SELF_HEALING_COOLDOWN_MINUTES', 15),

    'max_actions_per_run' => (int) env('SELF_HEALING_MAX_ACTIONS_PER_RUN', 3),

    /*
    |--------------------------------------------------------------------------
    | Legacy AutoRepairEngine (dashboard alerts → cache flush)
    |--------------------------------------------------------------------------
    | Full application cache flush is disruptive at scale. Default: denied.
    */
    'allow_legacy_aggressive_cache_flush' => env('SELF_HEALING_ALLOW_LEGACY_CACHE_FLUSH', false),

    'rules' => [

        'high_error_rate' => [
            'enabled' => env('SELF_HEALING_RULE_HIGH_ERROR_RATE', true),
            'window_minutes' => (int) env('SELF_HEALING_ERROR_WINDOW_MINUTES', 5),
            'threshold' => (int) env('SELF_HEALING_ERROR_THRESHOLD', 30),
            'observability_alert' => env('SELF_HEALING_ALERT_ON_HIGH_ERRORS', true),
            'queue_restart' => env('SELF_HEALING_ACTION_QUEUE_RESTART', false),
        ],

        'queue_backlog' => [
            'enabled' => env('SELF_HEALING_RULE_QUEUE_BACKLOG', true),
            'threshold_redis' => (int) env('SELF_HEALING_QUEUE_DEPTH_REDIS', 500),
            'threshold_database' => (int) env('SELF_HEALING_QUEUE_DEPTH_DB', 500),
            'observability_alert' => true,
            'queue_restart' => env('SELF_HEALING_ACTION_QUEUE_RESTART', false),
        ],

        'db_circuit_open' => [
            'enabled' => env('SELF_HEALING_RULE_DB_CIRCUIT', true),
            'observability_alert' => true,
        ],

        'slow_route_spike' => [
            'enabled' => env('SELF_HEALING_RULE_SLOW_ROUTE_SPIKE', true),
            'window_minutes' => (int) env('SELF_HEALING_SLOW_WINDOW_MINUTES', 5),
            'slow_ms' => (int) env('SELF_HEALING_SLOW_ROUTE_MS', 3000),
            'min_slow_requests' => (int) env('SELF_HEALING_SLOW_ROUTE_MIN_REQUESTS', 25),
            'observability_alert' => true,
            'view_clear' => env('SELF_HEALING_ACTION_VIEW_CLEAR', false),
        ],
    ],

    'learning' => [
        'enabled' => env('SELF_HEALING_LEARNING_ENABLED', true),
        'escalate_after_repeats' => (int) env('SELF_HEALING_ESCALATE_AFTER_REPEATS', 4),
        'repeat_window_hours' => (int) env('SELF_HEALING_REPEAT_WINDOW_HOURS', 24),
    ],
];
