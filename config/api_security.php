<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Lock down detailed /api/health/* probes
    |--------------------------------------------------------------------------
    | Minimal GET /api/health stays public for load balancers.
    | When true: detailed, metrics, system-status, api-health require Sanctum + permission.
    | Set API_SECURE_SENSITIVE_HEALTH=false only for legacy monitoring without tokens.
    */
    'secure_sensitive_health' => (bool) env('API_SECURE_SENSITIVE_HEALTH', true),

    'sensitive_health_permission' => 'api.health.sensitive',

];
