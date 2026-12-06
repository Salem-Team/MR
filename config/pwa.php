<?php

declare(strict_types=1);

/**
 * Dynamic PWA / install metadata — values filled at request time by BrandingWebManifestController
 * or served as a static fallback. Prefer route /branding/manifest.webmanifest.
 */
return [
    'name' => 'Default Company',
    'short_name' => 'Company',
    'description' => 'Business management platform.',
    'start_url' => '/',
    'display' => 'standalone',
    'background_color' => '#1180ee',
    'theme_color' => '#0B2A6F',
    'lang' => 'ar',
    'dir' => 'rtl',
    'icons' => [
        [
            'src' => '/branding/default-logo.svg',
            'sizes' => '512x512',
            'type' => 'image/png',
            'purpose' => 'any',
        ],
    ],
];
