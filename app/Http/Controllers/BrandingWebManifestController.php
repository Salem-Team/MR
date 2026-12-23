<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * Dynamic web app manifest driven by BrandingService (ROOTK white-label).
 */
class BrandingWebManifestController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $b = branding()->toFrontend();
        $primary = $b['colors']['mobile_splash_color'] ?? $b['colors']['primary_color'] ?? '#1180ee';
        $theme = $b['colors']['theme_color_dark'] ?? $b['colors']['secondary_color'] ?? '#0B2A6F';

        $iconUrl = (string) $b['logoLightUrl'];
        $extension = str_starts_with($iconUrl, 'data:image/svg+xml')
            ? 'svg'
            : strtolower(pathinfo((string) parse_url($iconUrl, PHP_URL_PATH), PATHINFO_EXTENSION));
        $iconType = match ($extension) {
            'svg' => 'image/svg+xml',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'image/png',
        };

        $payload = [
            'name' => $b['mobileAppName'] ?: $b['displayName'],
            'short_name' => $b['shortName'] ?: $b['displayName'],
            'description' => $b['websiteDescription'] ?: 'Business management platform.',
            'start_url' => '/',
            'display' => 'standalone',
            'background_color' => $primary,
            'theme_color' => $theme,
            'lang' => app()->getLocale() === 'en' ? 'en' : 'ar',
            'dir' => app()->getLocale() === 'en' ? 'ltr' : 'rtl',
            'icons' => [
                [
                    'src' => $iconUrl,
                    'sizes' => $extension === 'svg' ? 'any' : '512x512',
                    'type' => $iconType,
                    'purpose' => 'any',
                ],
            ],
            'notification_icon' => $iconUrl,
            'notification_badge' => $b['faviconUrl'],
        ];

        return response()->json($payload)
            ->header('Content-Type', 'application/manifest+json; charset=UTF-8')
            ->header('Cache-Control', 'no-store, max-age=0');
    }
}
