<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Tenant resolution
    |--------------------------------------------------------------------------
    | When true, tenant must be resolved from subdomain (e.g. acme.example.com).
    | When false, tenant is resolved from authenticated user's tenant_id (single-tenant or same-domain multi-tenant).
    */
    'subdomain_required' => env('TENANT_SUBDOMAIN_REQUIRED', false),

    /*
    |--------------------------------------------------------------------------
    | Default tenant slug (when no subdomain and not authenticated)
    |--------------------------------------------------------------------------
    */
    'default_slug' => env('TENANT_DEFAULT_SLUG', 'default'),

    /*
    |--------------------------------------------------------------------------
    | Cache TTL for tenant lookup (seconds)
    |--------------------------------------------------------------------------
    */
    'cache_ttl' => (int) env('TENANT_CACHE_TTL', 300),

    /*
    |--------------------------------------------------------------------------
    | Client rows with tenant_id = NULL (legacy / shared-DB)
    |--------------------------------------------------------------------------
    | When true, staff with a non-null tenant_id may view/edit clients whose tenant_id is NULL.
    | Matches finance pickers (ChartOfAccount / Client::forFinanceContext). Set false for strict
    | isolation where legacy rows must be migrated or assigned to a tenant.
    */
    'legacy_null_client_visible_to_tenant_users' => filter_var(
        env('TENANT_LEGACY_NULL_CLIENT_VISIBLE', true),
        FILTER_VALIDATE_BOOL
    ),
];
