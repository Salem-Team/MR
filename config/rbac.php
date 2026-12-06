<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Auto-sync permissions from config/permissions_modules.php
    |--------------------------------------------------------------------------
    | When true, web requests periodically run the same logic as `php artisan permissions:sync`
    | (debounced) so new registry keys reach the DB and superadmin without manual steps.
    */
    'auto_sync_registry' => (bool) env('RBAC_AUTO_SYNC_REGISTRY', true),

    'auto_sync_min_interval_seconds' => (int) env('RBAC_AUTO_SYNC_MIN_INTERVAL', 300),

    /*
    |--------------------------------------------------------------------------
    | Permission slug list cache (per user)
    |--------------------------------------------------------------------------
    | Used by User::getPermissionSlugs() via RbacCacheService versioned keys.
    | When CACHE_STORE=redis (or memcached), this is shared across app instances.
    */
    'permission_slugs_ttl_seconds' => (int) env('RBAC_PERMISSION_SLUGS_TTL', 300),

    /*
    |--------------------------------------------------------------------------
    | Gate registry cache (all active permission slugs from DB)
    |--------------------------------------------------------------------------
    | AuthServiceProvider registers Gate::define for each slug; list is cached to
    | avoid querying permissions on every request during boot.
    */
    'gates_registry_cache_ttl_seconds' => (int) env('RBAC_GATES_REGISTRY_TTL', 3600),

    /*
    |--------------------------------------------------------------------------
    | RBAC audit logging (HR employees index)
    |--------------------------------------------------------------------------
    | عند التفعيل: تسجيل user_id، العمود role، isSuperAdmin، وعدد الصلاحيات قبل authorize
    | (مفيد لإثبات 403 أو قوائم صلاحيات فارغة على الإنتاج). الافتراضي: إيقاف.
    */
    'audit_employee_routes' => (bool) env('RBAC_AUDIT_EMPLOYEE_ROUTES', false),

];
