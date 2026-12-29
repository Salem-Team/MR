<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Dashboard Module Registry
    |--------------------------------------------------------------------------
    | Each module is defined by: key, permission(s) to view, label (Arabic), route, icon.
    | Stats are computed in DashboardService per module — no static data here.
    | Adding a new entry here + implementing the stats in DashboardService makes the
    | dashboard auto-adapt (Phase 8).
    */

    'modules' => [
        'clients' => [
            'label_ar' => 'العملاء',
            'permissions' => ['clients.view'],
            'route' => 'clients.index',
            'icon' => 'tabler-users',
            'color' => 'primary',
        ],
        'work_projects' => [
            'label_ar' => 'المشاريع',
            'permissions' => ['work.projects.view'],
            'route' => 'work.projects.index',
            'icon' => 'tabler-folder',
            'color' => 'success',
        ],
        'work_tasks' => [
            'label_ar' => 'المهام',
            'permissions' => ['work.tasks.view'],
            'route' => 'work.tasks.index',
            'icon' => 'tabler-checklist',
            'color' => 'warning',
        ],
        'work_contracts' => [
            'label_ar' => 'العقود',
            'permissions' => ['work.contracts.view'],
            'route' => 'work.contracts.index',
            'icon' => 'tabler-file-text',
            'color' => 'info',
        ],
        'finance' => [
            'label_ar' => 'المالية',
            'permissions' => ['finance.dashboard.view', 'finance.invoices.view'],
            'route' => 'finance.index',
            'icon' => 'tabler-currency-dollar',
            'color' => 'success',
        ],
        'hr' => [
            'label_ar' => 'الموارد البشرية',
            'permissions' => ['hr.dashboard.view', 'hr.employees.view'],
            'route' => 'hr.index',
            'icon' => 'tabler-users-group',
            'color' => 'info',
        ],
        'hr_attendance' => [
            'label_ar' => 'الحضور والانصراف',
            'permissions' => ['hr.attendance.view', 'hr.attendance.create', 'hr.attendance.checkin'],
            'route' => 'hr.attendance.index',
            'icon' => 'tabler-fingerprint',
            'color' => 'primary',
        ],
        'warehouses' => [
            'label_ar' => 'المخازن',
            'permissions' => ['warehouses.main.view'],
            'route' => 'warehouses.index',
            'icon' => 'tabler-building-warehouse',
            'color' => 'warning',
        ],
        'assets' => [
            'label_ar' => 'الأصول',
            'permissions' => ['assets.main.view'],
            'route' => 'assets.index',
            'icon' => 'tabler-device-desktop',
            'color' => 'info',
        ],
        'tickets' => [
            'label_ar' => 'التذاكر',
            'permissions' => ['tickets.view'],
            'route' => 'tickets.index',
            'icon' => 'tabler-ticket',
            'color' => 'warning',
        ],
        'calendar' => [
            'label_ar' => 'التقويم',
            'permissions' => ['calendar.view'],
            'route' => 'calendar.index',
            'icon' => 'tabler-calendar',
            'color' => 'primary',
        ],
        'custodies' => [
            'label_ar' => 'العهد',
            'permissions' => ['finance.custodies.view'],
            'route' => 'custodies.index',
            'icon' => 'tabler-briefcase',
            'color' => 'info',
        ],
        'branches' => [
            'label_ar' => 'الفروع',
            'permissions' => ['branches.view'],
            'route' => 'branches.index',
            'icon' => 'tabler-building',
            'color' => 'primary',
        ],
        'reports' => [
            'label_ar' => 'التقارير',
            'permissions' => ['reports.view', 'finance.reports.view', 'hr.reports.view'],
            'route' => 'reports.index',
            'icon' => 'tabler-report',
            'color' => 'primary',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache TTL for dashboard (seconds)
    |--------------------------------------------------------------------------
    */
    'cache_ttl' => env('DASHBOARD_CACHE_TTL', 300),

    /*
    |--------------------------------------------------------------------------
    | Attendance summary cache (company-wide today) — seconds
    |--------------------------------------------------------------------------
    */
    'attendance_summary_cache_ttl' => 120,

    /*
    |--------------------------------------------------------------------------
    | Materialized financial rollups (dashboard_daily_rollups)
    |--------------------------------------------------------------------------
    | Rebuilt by `php artisan dashboard:rebuild-rollups` and the scheduler.
    | Read path uses per-day rows for tenant-wide charts (no client filter).
    | Set false to force legacy per-bucket SQL (higher DB load).
    */
    'use_financial_rollups' => (bool) env('DASHBOARD_USE_FINANCIAL_ROLLUPS', true),

    'rollup_history_days' => (int) env('DASHBOARD_ROLLUP_HISTORY_DAYS', 120),

    /*
    |--------------------------------------------------------------------------
    | Sharded work counters (projects / tasks / contracts)
    |--------------------------------------------------------------------------
    | tenant_work_counters: incremental + reconcile; O(1) headline stats for
    | admin/superadmin. Scoped users use live SQL unless user shard enabled.
    */
    'use_work_counters' => (bool) env('DASHBOARD_USE_WORK_COUNTERS', true),

    'use_user_work_counters' => (bool) env('DASHBOARD_USE_USER_WORK_COUNTERS', false),

    'work_counters_user_stale_seconds' => (int) env('DASHBOARD_WORK_COUNTERS_USER_STALE', 3600),

    'reconcile_user_work_counters' => (bool) env('DASHBOARD_RECONCILE_USER_SHARDS', false),

    'log_work_counter_reconcile' => (bool) env('DASHBOARD_LOG_WORK_COUNTER_RECONCILE', false),

    /*
    |--------------------------------------------------------------------------
    | Unified daily time-series (tasks + invoice/payment aggregates per day)
    |--------------------------------------------------------------------------
    | Read path takes precedence over dashboard_daily_rollups for charts when
    | rows exist. Rebuild via scheduler + dashboard:rebuild-daily-metrics.
    */
    'use_daily_metrics' => (bool) env('DASHBOARD_USE_DAILY_METRICS', true),

    'daily_metrics_history_days' => (int) env('DASHBOARD_DAILY_METRICS_HISTORY_DAYS', 120),

    /** Short TTL for in-memory map cache (per tenant + range). */
    'daily_metrics_cache_ttl' => (int) env('DASHBOARD_DAILY_METRICS_CACHE_TTL', 45),

    /*
    |--------------------------------------------------------------------------
    | Dashboard event feed (dashboard_event_feed) + short-lived cache keys
    |--------------------------------------------------------------------------
    | Append-only feed replaces heavy live joins for timeline / recent payments.
    */
    'use_event_feed' => (bool) env('DASHBOARD_USE_EVENT_FEED', true),

    'event_feed_cache_ttl' => (int) env('DASHBOARD_EVENT_FEED_CACHE_TTL', 45),

    /*
    |--------------------------------------------------------------------------
    | Precomputed invoice/payment packs (dashboard_summary_cache)
    |--------------------------------------------------------------------------
    */
    'use_summary_cache' => (bool) env('DASHBOARD_USE_SUMMARY_CACHE', true),

    'summary_cache_ttl' => (int) env('DASHBOARD_SUMMARY_CACHE_TTL', 60),

    /*
    |--------------------------------------------------------------------------
    | Full dashboard stats snapshots (dashboard_snapshots)
    |--------------------------------------------------------------------------
    | Persists the same payload as the app cache block so cold cache + empty Redis
    | still serves from DB. Invalidated when global dashboard version changes or
    | when feed rows change (tenant rows deleted + optional warm job).
    */
    'use_snapshots' => (bool) env('DASHBOARD_USE_SNAPSHOTS', true),

    /** 0 = no extra TTL (rely on dashboard_cache_version match only). المخزون والمتابعات لا ترفع الإصدار، فالعمر الأقصى هو ما يحدّثها */
    'snapshot_max_age_seconds' => (int) env('DASHBOARD_SNAPSHOT_MAX_AGE_SECONDS', 300),

    'invalidate_snapshots_on_feed_push' => (bool) env('DASHBOARD_SNAPSHOT_INVALIDATE_ON_FEED', true),

    'snapshot_dispatch_warm_on_feed_push' => (bool) env('DASHBOARD_SNAPSHOT_WARM_ON_FEED', true),

    'snapshot_warm_enabled' => (bool) env('DASHBOARD_SNAPSHOT_WARM_ENABLED', true),

    'snapshot_warm_max_users' => (int) env('DASHBOARD_SNAPSHOT_WARM_MAX_USERS', 8),

    /** Prefer Redis hot-user ZSET over first-N user ids when warming snapshots */
    'snapshot_warm_prefer_hot_users' => (bool) env('DASHBOARD_SNAPSHOT_WARM_PREFER_HOT', true),

    /**
     * Schema v2 rows include stats + enabledModules + live; read path returns without merge.
     * RefreshDashboardLivePayloadJob refreshes live block after response when true.
     */
    'snapshot_async_live_after_response' => (bool) env('DASHBOARD_SNAPSHOT_ASYNC_LIVE', true),

    'async_live_ttl_seconds' => (int) env('DASHBOARD_ASYNC_LIVE_TTL', 45),

    /** ZINCRBY dashboard:hot_users:{tenant} on each dashboard view (requires Redis extension + Redis server). */
    'hot_users_tracker_enabled' => (bool) env('DASHBOARD_HOT_USERS_TRACKER', true),

    /*
    |--------------------------------------------------------------------------
    | Tiered snapshot cache (request memo → Redis → DB)
    |--------------------------------------------------------------------------
    */
    'snapshot_tier_enabled' => (bool) env('DASHBOARD_SNAPSHOT_TIER_ENABLED', true),

    'snapshot_tier_redis_store' => env('DASHBOARD_SNAPSHOT_TIER_STORE', 'dashboard_snapshot'),

    'snapshot_tier_redis_ttl_seconds' => (int) env('DASHBOARD_SNAPSHOT_TIER_TTL', 45),

    /**
     * If snapshot age (DB computed_at or Redis tier stored_at) exceeds this, queue a background
     * rebuild after the response — reduces cold spikes when TTLs align (no extra sync work).
     */
    'snapshot_soft_revalidate_after_seconds' => (int) env('DASHBOARD_SNAPSHOT_SOFT_REVALIDATE_AFTER', 90),

];
