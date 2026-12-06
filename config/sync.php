<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Internal Sync API (local → production safe sync)
    |--------------------------------------------------------------------------
    | Production MUST set SYNC_ENABLED=true and a strong SYNC_SECRET.
    | Never expose production DB directly; sync only via this API.
    */

    'enabled' => env('SYNC_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Secret token (required in header X-Internal-Sync-Token)
    |--------------------------------------------------------------------------
    */
    'secret' => env('SYNC_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | Minimum secret length (production enforcement in middleware)
    |--------------------------------------------------------------------------
    */
    'min_secret_length' => max(16, (int) env('SYNC_MIN_SECRET_LENGTH', 32)),

    /*
    |--------------------------------------------------------------------------
    | Require IP whitelist when sync is enabled (recommended in production)
    |--------------------------------------------------------------------------
    | When true and whitelist is empty, requests are rejected. Set false only for
    | controlled dev/staging. Env overrides default: in production defaults to true.
    */
    'require_ip_whitelist' => env('SYNC_REQUIRE_IP_WHITELIST') !== null
        ? filter_var(env('SYNC_REQUIRE_IP_WHITELIST'), FILTER_VALIDATE_BOOL)
        : (string) env('APP_ENV', 'local') === 'production',

    /*
    |--------------------------------------------------------------------------
    | IP whitelist (empty = no IP check; comma-separated IPs to allow only those)
    |--------------------------------------------------------------------------
    */
    'ip_whitelist' => array_filter(array_map('trim', explode(',', env('SYNC_IP_WHITELIST', '')))),

    /*
    |--------------------------------------------------------------------------
    | Tables allowed for sync (whitelist; empty = none)
    |--------------------------------------------------------------------------
    | Only these tables can receive inserts/updates. No deletes are ever applied.
    */
    'allowed_tables' => array_filter(array_map('trim', explode(',', env('SYNC_ALLOWED_TABLES', 'permissions,roles,leave_types,designations,award_types,departments,branches')))),

    /*
    |--------------------------------------------------------------------------
    | Backup before apply (production runs backup when true)
    |--------------------------------------------------------------------------
    */
    'backup_before_sync' => env('SYNC_BACKUP_BEFORE', true),

    /*
    |--------------------------------------------------------------------------
    | Conflict strategy: skip | overwrite_local_only
    |--------------------------------------------------------------------------
    | skip = if production row has newer updated_at, do not update (log conflict).
    | overwrite_local_only = only allow overwrite when payload updated_at >= production updated_at.
    */
    'conflict_strategy' => env('SYNC_CONFLICT_STRATEGY', 'skip'),

    /*
    |--------------------------------------------------------------------------
    | Rate limit: max sync requests per minute per IP
    |--------------------------------------------------------------------------
    */
    'rate_limit_per_minute' => (int) env('SYNC_RATE_LIMIT', 6),

    /*
    |--------------------------------------------------------------------------
    | Production API URL (used by local db:sync-to-production command)
    |--------------------------------------------------------------------------
    */
    'production_url' => env('SYNC_PRODUCTION_URL'),
];
