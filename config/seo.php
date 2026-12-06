<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Site name (branding)
    |--------------------------------------------------------------------------
    */
    'site_name' => env('SEO_SITE_NAME', env('BRAND_WEBSITE_TITLE', env('APP_NAME', 'Default Company'))),

    /*
    |--------------------------------------------------------------------------
    | Default meta description (140–160 chars)
    | Prefer BRAND_WEBSITE_DESCRIPTION / BrandingService at runtime for tenants.
    |--------------------------------------------------------------------------
    */
    'default_description' => env('BRAND_WEBSITE_DESCRIPTION', env('SEO_DEFAULT_DESCRIPTION', 'Business management platform.')),

    /*
    |--------------------------------------------------------------------------
    | Optional title suffix after display name (empty = use websiteTitle only)
    |--------------------------------------------------------------------------
    */
    'title_suffix' => env('SEO_TITLE_SUFFIX', ''),

    /*
    |--------------------------------------------------------------------------
    | Schema.org types (comma-separated or array) — vertical-agnostic defaults
    | Override per tenant via env, e.g. AccountingService,AccountingFirm,Organization
    |--------------------------------------------------------------------------
    */
    'organization_schema_types' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SEO_ORGANIZATION_SCHEMA_TYPES', 'Organization'))
    ))),

    'local_business_schema_types' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SEO_LOCAL_BUSINESS_SCHEMA_TYPES', 'LocalBusiness,Organization'))
    ))),

    'default_service_type' => env('SEO_DEFAULT_SERVICE_TYPE', 'ProfessionalService'),

    'offer_catalog_name' => env('SEO_OFFER_CATALOG_NAME', 'Services'),

    'area_served_country' => env('SEO_AREA_SERVED_COUNTRY', 'Egypt'),

    /*
    |--------------------------------------------------------------------------
    | Location keyword templates ({name}, {locality}, {governorate})
    |--------------------------------------------------------------------------
    */
    'location_keyword_templates' => [
        '{name} {locality}',
        '{name} {governorate}',
    ],

    /*
    |--------------------------------------------------------------------------
    | Default keywords
    |--------------------------------------------------------------------------
    */
    'default_keywords' => env('SEO_DEFAULT_KEYWORDS', 'business management, services, consulting'),

    /*
    |--------------------------------------------------------------------------
    | Location-focused keywords (merged into location pages)
    |--------------------------------------------------------------------------
    */
    'location_keywords' => env('SEO_LOCATION_KEYWORDS', 'branches, services, consulting'),

    /*
    |--------------------------------------------------------------------------
    | Schema.org service catalog (tenant-configurable; keep neutral in template)
    |--------------------------------------------------------------------------
    */
    'service_catalog' => array_values(array_filter(array_map(
        'trim',
        explode('|', (string) env('SEO_SERVICE_CATALOG', 'Consulting|Operations|Support'))
    ))),

    /*
    |--------------------------------------------------------------------------
    | Schema.org knowsAbout topics
    |--------------------------------------------------------------------------
    */
    'knows_about' => array_values(array_filter(array_map(
        'trim',
        explode('|', (string) env('SEO_KNOWS_ABOUT', 'Business management|Operations|Customer service'))
    ))),

    /*
    |--------------------------------------------------------------------------
    | Open Graph
    |--------------------------------------------------------------------------
    */
    'og_type' => 'website',
    'og_image' => '/branding/default-logo.svg',
    'og_image_width' => 512,
    'og_image_height' => 512,
    'og_locale' => 'ar_EG',

    /*
    |--------------------------------------------------------------------------
    | Twitter Card
    |--------------------------------------------------------------------------
    */
    'twitter_card' => 'summary_large_image',

    /*
    |--------------------------------------------------------------------------
    | Schema.org Organization
    |--------------------------------------------------------------------------
    */
    'organization' => [
        'name' => env('SEO_ORGANIZATION_NAME', env('BRAND_WEBSITE_TITLE', env('APP_NAME', 'Default Company'))),
        'alternate_names' => array_values(array_filter(array_map('trim', explode(',', (string) env('SEO_ORGANIZATION_ALTERNATE_NAMES', ''))))),
        'url' => null,
        'logo' => null,
        'description' => env('SEO_ORGANIZATION_DESCRIPTION', env('BRAND_WEBSITE_DESCRIPTION', 'Business management platform.')),
        'address' => [
            '@type' => 'PostalAddress',
            'addressLocality' => env('SEO_ORG_LOCALITY', ''),
            'addressRegion' => env('SEO_ORG_REGION', ''),
            'addressCountry' => env('SEO_ORG_COUNTRY', 'EG'),
        ],
        'contact_point' => [
            '@type' => 'ContactPoint',
            'contactType' => 'customer service',
            'availableLanguage' => ['Arabic', 'English'],
            'telephone' => env('SEO_ORGANIZATION_TELEPHONE', ''),
            'email' => env('SEO_ORGANIZATION_EMAIL', ''),
        ],
        'telephone' => env('SEO_ORGANIZATION_TELEPHONE', ''),
        'email' => env('SEO_ORGANIZATION_EMAIL', ''),
        'same_as' => array_values(array_filter([
            env('SEO_FACEBOOK_URL'),
            env('SEO_GOOGLE_BUSINESS_URL'),
        ])),
    ],

    /*
    |--------------------------------------------------------------------------
    | Public branch definitions (fallback + slug mapping for CMS rows)
    |--------------------------------------------------------------------------
    */
    /*
    | Tenant branches come from CMS / ROOTK sync. Keep config empty so the
    | product template never ships another client's addresses or keywords.
    */
    'branches' => [],

    /*
    |--------------------------------------------------------------------------
    | Public URLs for sitemap (path => [changefreq, priority, lastmod_key?])
    |--------------------------------------------------------------------------
    */
    'sitemap_urls' => [
        '/' => ['changefreq' => 'weekly', 'priority' => '1.0'],
        '/locations' => ['changefreq' => 'weekly', 'priority' => '0.95'],
        '/services' => ['changefreq' => 'weekly', 'priority' => '0.95'],
        '/resources' => ['changefreq' => 'weekly', 'priority' => '0.9'],
    ],

];
