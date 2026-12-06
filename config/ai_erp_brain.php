<?php

return [
    /*
    |--------------------------------------------------------------------------
    | AI ERP Brain — Global monitoring
    |--------------------------------------------------------------------------
    */

    'enabled' => env('AI_ERP_BRAIN_ENABLED', true),

    'schedule' => [
        'run_every_minutes' => (int) env('AI_ERP_BRAIN_SCHEDULE_MINUTES', 15),
    ],

    'thresholds' => [
        'large_expense_amount' => (float) env('AI_ERP_BRAIN_LARGE_EXPENSE', 10000),
        'large_custody_amount' => (float) env('AI_ERP_BRAIN_LARGE_CUSTODY', 50000),
        'slow_query_ms' => (int) env('AI_ERP_BRAIN_SLOW_QUERY_MS', 500),
    ],

    'notify_admins_on' => ['error', 'critical'],
];
