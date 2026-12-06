<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Log Inertia auth share diagnostics
    |--------------------------------------------------------------------------
    | When true, each Inertia request logs INERTIA FINAL STATE (path, user id, superadmin).
    | Enable only briefly during debugging (INERTIA_LOG_AUTH_STATE=true in .env).
    */
    'log_auth_share' => (bool) env('INERTIA_LOG_AUTH_STATE', false),

];
