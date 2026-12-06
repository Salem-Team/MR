<?php

declare(strict_types=1);

/**
 * Branding defaults for local development only.
 * Production / ROOTK tenants: BrandingService reads live from .rootk/*, env, branding/*.json, platform_brands.
 * Do NOT rely on config:cache for managed ROOTK tenants — branding is resolved at runtime.
 */
return [
    'display_name' => env('BRAND_WEBSITE_TITLE', env('ROOTK_TENANT_DISPLAY_NAME', env('APP_NAME', 'MR Architecture-Studio'))),
    'display_name_ar' => env('ROOTK_TENANT_DISPLAY_NAME_AR', 'إم آر للاستشارات المعمارية'),
    'short_name' => env('BRAND_SHORT_NAME', 'MR'),
    'export_prefix' => env('BRAND_EXPORT_PREFIX', 'MR'),
    'mobile_app_name' => env('BRAND_MOBILE_APP_NAME', env('APP_NAME', 'MR')),
    'website_title' => env('BRAND_WEBSITE_TITLE', env('APP_NAME', 'MR Architecture-Studio')),
    'website_description' => env('BRAND_WEBSITE_DESCRIPTION', 'Architecture studio business management platform.'),

    'logo_light' => env('BRAND_LOGO_LIGHT', env('ROOTK_TENANT_LOGO_URL', '/branding/logo-light.png')),
    'logo_dark' => env('BRAND_LOGO_DARK', env('ROOTK_TENANT_LOGO_URL', '/branding/logo-dark.png')),
    'favicon' => env('BRAND_FAVICON', '/branding/favicon.ico'),

    'primary_color' => env('BRAND_PRIMARY_COLOR', env('ROOTK_TENANT_PRIMARY_COLOR', '#111111')),
    'secondary_color' => env('BRAND_SECONDARY_COLOR', env('ROOTK_TENANT_SECONDARY_COLOR', '#000000')),
    'accent_color' => env('BRAND_ACCENT_COLOR', '#6B6B6B'),
    'primary_hover' => env('BRAND_PRIMARY_HOVER', '#2A2A2A'),
    'theme_color_light' => env('BRAND_THEME_COLOR_LIGHT', '#111111'),
    'theme_color_dark' => env('BRAND_THEME_COLOR_DARK', '#000000'),
    'mobile_splash_color' => env('BRAND_MOBILE_SPLASH_COLOR', '#000000'),

    'domain' => env('ROOTK_TENANT_DOMAIN', 'mr.rootk-eg.com'),

    /**
     * Cache TTL for DB brand row (seconds). Bust via BrandingService::bustCache().
     * ROOTK sync calls bustCache after updating platform_brands.
     */
    'cache_ttl' => (int) env('BRANDING_CACHE_TTL', 300),
];
