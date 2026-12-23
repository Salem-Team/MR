<?php

declare(strict_types=1);

namespace App\Services\Branding;

use App\Models\PlatformBrand;
use App\Support\Platform\Tenancy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Central white-label branding resolver for ROOTK multi-tenant deploys.
 *
 * Priority (highest first):
 * 1. Runtime override from ROOTK (.rootk/* + ROOTK_* / BRAND_* env)
 * 2. Local branding/*.json files
 * 3. Database platform_brands (is_default = true)
 * 4. Neutral local-dev defaults (no real product name)
 *
 * Reads live — do not rely on config:cache for managed ROOTK tenants.
 */
class BrandingService
{
    public const CACHE_KEY = 'platform_brand:default';

    /** @var array<string, mixed>|null */
    private ?array $resolved = null;

    private ?string $runtimeSignature = null;

    /**
     * @return array{
     *   displayName: string,
     *   displayNameAr: string,
     *   shortName: string,
     *   logoLightUrl: string,
     *   logoDarkUrl: string,
     *   faviconUrl: string,
     *   colors: array<string, string>,
     *   websiteTitle: string,
     *   websiteDescription: string,
     *   exportPrefix: string,
     *   mobileAppName: string,
     *   domain: string|null
     * }
     */
    public function get(): array
    {
        $signature = $this->runtimeFilesSignature();
        if ($this->resolved !== null && $this->runtimeSignature === $signature) {
            return $this->resolved;
        }

        $this->runtimeSignature = $signature;
        $this->resolved = null;

        // Another company (or the admin panel) must never fall back to this install's own files and env.
        if (($brand = Tenancy::brand()) !== null) {
            return $this->resolved = $this->normalize(array_replace_recursive($this->neutralDefaults(), $brand));
        }

        // Priority (last wins): defaults < DB < local branding/*.json < .rootk + env
        $merged = array_replace_recursive(
            $this->neutralDefaults(),
            $this->fromDatabase(),
            $this->fromLocalJsonFiles(),
            $this->fromEnvAndRootk(),
        );

        $this->resolved = $this->normalize($merged);

        return $this->resolved;
    }

    public function displayName(?string $locale = null): string
    {
        $b = $this->get();
        $locale ??= app()->getLocale();

        if (str_starts_with(strtolower((string) $locale), 'ar') && filled($b['displayNameAr'])) {
            return $b['displayNameAr'];
        }

        return $b['displayName'] !== '' ? $b['displayName'] : $b['displayNameAr'];
    }

    public function displayNameAr(): string
    {
        $b = $this->get();

        return $b['displayNameAr'] !== '' ? $b['displayNameAr'] : $b['displayName'];
    }

    public function shortName(): string
    {
        return $this->get()['shortName'];
    }

    public function websiteTitle(): string
    {
        $b = $this->get();

        return $b['websiteTitle'] !== '' ? $b['websiteTitle'] : $this->displayName();
    }

    public function websiteDescription(): string
    {
        return $this->get()['websiteDescription'];
    }

    public function logoLightUrl(): string
    {
        return $this->resolvePublicUrl($this->get()['logoLightUrl']);
    }

    public function logoDarkUrl(): string
    {
        return $this->resolvePublicUrl($this->get()['logoDarkUrl']);
    }

    public function faviconUrl(): string
    {
        return $this->resolvePublicUrl($this->get()['faviconUrl']);
    }

    public function logoLightAbsoluteUrl(): string
    {
        return $this->absolutePublicUrl($this->logoLightUrl());
    }

    public function faviconAbsoluteUrl(): string
    {
        return $this->absolutePublicUrl($this->faviconUrl());
    }

    public function exportPrefix(): string
    {
        return $this->get()['exportPrefix'];
    }

    /**
     * Prefixed download filename, e.g. ACME_employees_2026-07-22.pdf
     */
    public function exportFilename(string $base, string $extension = ''): string
    {
        $prefix = preg_replace('/[^\pL\pN\-_]+/u', '_', $this->exportPrefix()) ?: 'EXPORT';
        $base = preg_replace('/[^\pL\pN\-_\.\s]+/u', '_', $base) ?: 'export';
        $name = trim($prefix.'_'.$base, '_');
        $ext = ltrim($extension, '.');

        return $ext !== '' ? $name.'.'.$ext : $name;
    }

    public function mobileAppName(): string
    {
        return $this->get()['mobileAppName'];
    }

    /**
     * Product/release version shown in footer (ROOTK white-label convention).
     * Prefer ROOTK_RELEASE_VERSION, then APP_VERSION, then package.json.
     */
    public function releaseVersion(): string
    {
        return $this->get()['releaseVersion'];
    }

    public function domain(): ?string
    {
        return $this->get()['domain'];
    }

    /**
     * @return array<string, string>
     */
    public function colors(): array
    {
        return $this->get()['colors'];
    }

    public function primaryColor(): string
    {
        return $this->colors()['primary_color'] ?? '#1180ee';
    }

    public function secondaryColor(): string
    {
        return $this->colors()['secondary_color'] ?? '#0B2A6F';
    }

    public function accentColor(): string
    {
        return $this->colors()['accent_color'] ?? '#4AA3DF';
    }

    /**
     * Payload shared to Inertia / Blade / frontend.
     *
     * @return array<string, mixed>
     */
    public function toFrontend(): array
    {
        $b = $this->get();

        return [
            'displayName' => $b['displayName'],
            'displayNameAr' => $b['displayNameAr'],
            'shortName' => $b['shortName'],
            'logoLightUrl' => $this->logoLightUrl(),
            'logoDarkUrl' => $this->logoDarkUrl(),
            'faviconUrl' => $this->faviconUrl(),
            'colors' => $b['colors'],
            'websiteTitle' => $this->websiteTitle(),
            'websiteDescription' => $b['websiteDescription'],
            'exportPrefix' => $b['exportPrefix'],
            'mobileAppName' => $b['mobileAppName'],
            'releaseVersion' => $b['releaseVersion'],
            'domain' => $b['domain'],
        ];
    }

    /**
     * Inline :root CSS custom properties for anti-FOUC branding.
     */
    public function cssVariablesBlock(): string
    {
        $c = $this->colors();
        $lines = [];
        foreach ($c as $name => $value) {
            if (preg_match('/^[a-zA-Z][a-zA-Z0-9_-]*$/', $name)) {
                $lines[] = '--brand-'.str_replace('_', '-', $name).': '.$value.';';
            }
        }
        foreach (['primary' => 'primary_color', 'secondary' => 'secondary_color', 'accent' => 'accent_color'] as $alias => $key) {
            if (isset($c[$key]) && preg_match('/^#([0-9a-f]{6})$/i', $c[$key], $matches)) {
                $rgb = sprintf('%d, %d, %d',
                    hexdec(substr($matches[1], 0, 2)),
                    hexdec(substr($matches[1], 2, 2)),
                    hexdec(substr($matches[1], 4, 2)));
                $lines[] = sprintf('--brand-%s-rgb: %s;', $alias, $rgb);
                $dsAlias = match ($alias) {
                    'primary' => 'primary',
                    'secondary' => 'primary-dark',
                    default => 'accent',
                };
                $lines[] = sprintf('--ds-brand-%s-rgb: %s;', $dsAlias, $rgb);
                if ($alias === 'primary') {
                    $lines[] = '--ds-primary-rgb: '.$rgb.';';
                }
            }
        }
        array_push($lines,
            '--brand-primary: '.($c['primary_color'] ?? '#1180ee').';',
            '--brand-secondary: '.($c['secondary_color'] ?? '#0B2A6F').';',
            '--brand-accent: '.($c['accent_color'] ?? '#4AA3DF').';',
            '--brand-primary-hover: '.($c['primary_hover'] ?? '#0B5FBF').';',
            '--ds-brand-primary: '.($c['primary_color'] ?? '#1180ee').';',
            '--ds-brand-primary-dark: '.($c['secondary_color'] ?? '#0B2A6F').';',
            '--ds-brand-accent: '.($c['accent_color'] ?? '#4AA3DF').';',
            '--ds-primary: '.($c['primary_color'] ?? '#1180ee').';',
        );

        return ':root{'.implode('', $lines).'}';
    }

    public function bustCache(): void
    {
        $this->resolved = null;
        $this->runtimeSignature = null;
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable $e) {
            Log::channel('single')->debug('BrandingService::bustCache', ['message' => $e->getMessage()]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function neutralDefaults(): array
    {
        return [
            'displayName' => 'Default Company',
            'displayNameAr' => 'الشركة الافتراضية',
            'shortName' => 'Company',
            'logoLightUrl' => '/branding/default-logo.svg',
            'logoDarkUrl' => '/branding/default-logo.svg',
            'faviconUrl' => '/branding/default-favicon.svg',
            'colors' => [
                'primary_color' => '#1180ee',
                'secondary_color' => '#0B2A6F',
                'accent_color' => '#4AA3DF',
                'primary_hover' => '#0B5FBF',
                'theme_color_light' => '#1180ee',
                'theme_color_dark' => '#0B2A6F',
                'mobile_splash_color' => '#1180ee',
            ],
            'websiteTitle' => 'Default Company',
            'websiteDescription' => 'Business management platform.',
            'exportPrefix' => 'EXPORT',
            'mobileAppName' => 'Default Company',
            'releaseVersion' => $this->normalizeReleaseVersion(''),
            'domain' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fromLocalJsonFiles(): array
    {
        $out = [];

        $brand = $this->readJson(base_path('branding/brand.json'));
        if ($brand !== []) {
            $out = array_merge($out, $this->mapBrandFile($brand));
        }

        $colors = $this->readJson(base_path('branding/colors.json'));
        if ($colors !== []) {
            $out['colors'] = $this->normalizeColors($colors);
        }

        $assets = $this->readJson(base_path('branding/assets.json'));
        if ($assets !== []) {
            if (! empty($assets['logo_light'])) {
                $out['logoLightUrl'] = (string) $assets['logo_light'];
            }
            if (! empty($assets['logo_dark'])) {
                $out['logoDarkUrl'] = (string) $assets['logo_dark'];
            }
            if (! empty($assets['favicon'])) {
                $out['faviconUrl'] = (string) $assets['favicon'];
            }
            // Prefer fallbacks when injected branding assets are missing on disk
            $out = $this->applyAssetFallbacks($out, $assets);
        }

        $seo = $this->readJson(base_path('branding/seo.json'));
        if ($seo !== []) {
            if (! empty($seo['website_title'])) {
                $out['websiteTitle'] = (string) $seo['website_title'];
            }
            $desc = $seo['website_description_ar'] ?? $seo['website_description'] ?? null;
            if (is_string($desc) && $desc !== '') {
                $out['websiteDescription'] = $desc;
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function fromDatabase(): array
    {
        try {
            if (! Schema::hasTable('platform_brands')) {
                return [];
            }

            $ttl = (int) (config('branding.cache_ttl') ?: 300);
            /** @var PlatformBrand|null $row */
            $row = Cache::remember(self::CACHE_KEY, $ttl, function () {
                return PlatformBrand::query()->where('is_default', true)->first();
            });

            if (! $row) {
                return [];
            }

            $colors = is_array($row->colors) ? $this->normalizeColors($row->colors) : [];

            return array_filter([
                'displayName' => $row->display_name ?: null,
                'displayNameAr' => $row->display_name_ar ?: null,
                'shortName' => $row->short_name ?: null,
                'logoLightUrl' => $row->logo_light ?: null,
                'logoDarkUrl' => $row->logo_dark ?: null,
                'faviconUrl' => $row->favicon ?: null,
                'colors' => $colors !== [] ? $colors : null,
                'websiteTitle' => $row->website_title ?: null,
                'websiteDescription' => $row->website_description ?: null,
                'exportPrefix' => $row->export_prefix ?: null,
                'mobileAppName' => $row->mobile_app_name ?: null,
                'domain' => $row->domain ?: null,
            ], static fn ($v) => $v !== null && $v !== '');
        } catch (\Throwable $e) {
            Log::channel('single')->debug('BrandingService::fromDatabase', ['message' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Highest priority: live env + .rootk JSON (never from config cache alone).
     *
     * @return array<string, mixed>
     */
    private function fromEnvAndRootk(): array
    {
        $out = [];

        $rootkBranding = $this->readJson(base_path('.rootk/branding.json'));
        if ($rootkBranding !== []) {
            $company = is_array($rootkBranding['company'] ?? null) ? $rootkBranding['company'] : [];
            $logos = is_array($rootkBranding['logos'] ?? null) ? $rootkBranding['logos'] : [];
            $colors = is_array($rootkBranding['colors'] ?? null) ? $rootkBranding['colors'] : [];
            $seo = is_array($rootkBranding['seo'] ?? null) ? $rootkBranding['seo'] : [];
            $pdf = is_array($rootkBranding['pdf'] ?? null) ? $rootkBranding['pdf'] : [];
            $mobile = is_array($rootkBranding['mobile'] ?? null) ? $rootkBranding['mobile'] : [];
            $variables = is_array($rootkBranding['variables'] ?? null) ? $rootkBranding['variables'] : [];

            if (! empty($company['name'])) {
                $out['displayName'] = (string) $company['name'];
            }
            if (! empty($company['nameAr'])) {
                $out['displayNameAr'] = (string) $company['nameAr'];
            }
            if (! empty($company['shortName'])) {
                $out['shortName'] = (string) $company['shortName'];
            }
            if (! empty($logos['light'])) {
                $out['logoLightUrl'] = (string) $logos['light'];
                $out['logoDarkUrl'] = (string) $logos['light'];
            }
            if (! empty($logos['dark'])) {
                $out['logoDarkUrl'] = (string) $logos['dark'];
            }
            if (! empty($logos['favicon'])) {
                $out['faviconUrl'] = (string) $logos['favicon'];
            }
            if (! empty($seo['title'])) {
                $out['websiteTitle'] = (string) $seo['title'];
            }
            if (! empty($seo['description'])) {
                $out['websiteDescription'] = (string) $seo['description'];
            }
            if (! empty($rootkBranding['domain'])) {
                $out['domain'] = (string) $rootkBranding['domain'];
            }
            $pdfPrefix = $pdf['exportPrefix'] ?? $pdf['export_prefix'] ?? null;
            if (is_string($pdfPrefix) && $pdfPrefix !== '') {
                $out['exportPrefix'] = $pdfPrefix;
            }
            $mobileName = $mobile['appName'] ?? $mobile['app_name'] ?? $mobile['name'] ?? null;
            if (is_string($mobileName) && $mobileName !== '') {
                $out['mobileAppName'] = $mobileName;
            }

            $mappedColors = [];
            if (! empty($colors['primary'])) {
                $mappedColors['primary_color'] = (string) $colors['primary'];
            }
            if (! empty($colors['secondary'])) {
                $mappedColors['secondary_color'] = (string) $colors['secondary'];
            }
            if (! empty($colors['accent'])) {
                $mappedColors['accent_color'] = (string) $colors['accent'];
            }
            foreach ($variables as $var) {
                if (! is_array($var) || empty($var['name']) || empty($var['value'])) {
                    continue;
                }
                $mappedColors[(string) $var['name']] = (string) $var['value'];
            }
            if ($mappedColors !== []) {
                $out['colors'] = $this->normalizeColors($mappedColors);
            }
        }

        $tenant = $this->readJson(base_path('.rootk/tenant.json'));
        if ($tenant !== []) {
            if (! empty($tenant['displayName'])) {
                $out['displayName'] = (string) $tenant['displayName'];
            }
            if (! empty($tenant['displayNameAr'])) {
                $out['displayNameAr'] = (string) $tenant['displayNameAr'];
            }
            if (! empty($tenant['domain'])) {
                $out['domain'] = (string) $tenant['domain'];
            }
            $tenantLogo = $tenant['logoUrl'] ?? $tenant['logo_url'] ?? $tenant['logo'] ?? null;
            if (is_string($tenantLogo) && $tenantLogo !== '') {
                $out['logoLightUrl'] = $tenantLogo;
                $out['logoDarkUrl'] = $tenantLogo;
            }
            $tenantColors = is_array($tenant['colors'] ?? null) ? $tenant['colors'] : [];
            foreach ([
                'primary_color' => $tenant['primaryColor'] ?? $tenant['primary_color'] ?? $tenantColors['primary'] ?? null,
                'secondary_color' => $tenant['secondaryColor'] ?? $tenant['secondary_color'] ?? $tenantColors['secondary'] ?? null,
                'accent_color' => $tenant['accentColor'] ?? $tenant['accent_color'] ?? $tenantColors['accent'] ?? null,
            ] as $key => $value) {
                if (is_string($value) && $value !== '') {
                    $out['colors'][$key] = $value;
                }
            }
            $tenantBrandColors = $tenant['brandColors'] ?? $tenant['brand_colors'] ?? [];
            if (is_array($tenantBrandColors)) {
                foreach ($tenantBrandColors as $item) {
                    if (is_array($item) && ! empty($item['name']) && ! empty($item['value'])) {
                        $out['colors'][(string) $item['name']] = (string) $item['value'];
                    }
                }
            }
        }

        $runtimeConfig = $this->readJson(base_path('.rootk/runtime-config.json'));
        if ($runtimeConfig !== []) {
            if (! empty($runtimeConfig['domain'])) {
                $out['domain'] = (string) $runtimeConfig['domain'];
            }
        }

        // Runtime files are read directly on each signature change. tenant.env is the
        // authoritative live sync and wins over deployment/runtime variables and stale process env.
        $runtimeFileEnv = array_replace(
            $this->parseRuntimeVariables($runtimeConfig['runtimeVariables'] ?? []),
            $this->parseRootkEnvFile(base_path('.rootk/deployment.env')),
            $this->parseRootkEnvFile(base_path('.rootk/tenant.env')),
        );

        // Official ROOTK/BRAND env overrides JSON. Generic APP_NAME is only a last
        // runtime fallback so a stale local .env cannot mask .rootk/branding.json.
        $envMap = [
            'displayName' => ['ROOTK_TENANT_DISPLAY_NAME', 'BRAND_WEBSITE_TITLE'],
            'displayNameAr' => ['ROOTK_TENANT_DISPLAY_NAME_AR'],
            'logoLightUrl' => ['ROOTK_TENANT_LOGO_URL', 'BRAND_LOGO_LIGHT'],
            'logoDarkUrl' => ['BRAND_LOGO_DARK', 'ROOTK_TENANT_LOGO_URL'],
            'faviconUrl' => ['BRAND_FAVICON'],
            'websiteTitle' => ['BRAND_WEBSITE_TITLE', 'ROOTK_TENANT_DISPLAY_NAME'],
            'exportPrefix' => ['BRAND_EXPORT_PREFIX'],
            'mobileAppName' => ['BRAND_MOBILE_APP_NAME', 'ROOTK_TENANT_DISPLAY_NAME'],
            'domain' => ['ROOTK_TENANT_DOMAIN'],
            'shortName' => ['BRAND_SHORT_NAME'],
            'websiteDescription' => ['BRAND_WEBSITE_DESCRIPTION'],
            'releaseVersion' => ['ROOTK_RELEASE_VERSION', 'APP_VERSION', 'BRAND_RELEASE_VERSION'],
        ];

        foreach ($envMap as $key => $names) {
            foreach ($names as $name) {
                $val = $this->runtimeEnv($name, $runtimeFileEnv);
                if ($val !== null && $val !== '') {
                    $out[$key] = $val;
                    break;
                }
            }
        }

        $appName = $this->runtimeEnv('APP_NAME', $runtimeFileEnv);
        if ($appName !== null) {
            $out['displayName'] ??= $appName;
            $out['websiteTitle'] ??= $appName;
            $out['mobileAppName'] ??= $appName;
        }

        $colorEnv = [
            'primary_color' => ['BRAND_PRIMARY_COLOR', 'ROOTK_TENANT_PRIMARY_COLOR'],
            'secondary_color' => ['BRAND_SECONDARY_COLOR', 'ROOTK_TENANT_SECONDARY_COLOR'],
            'accent_color' => ['BRAND_ACCENT_COLOR'],
            'primary_hover' => ['BRAND_PRIMARY_HOVER'],
            'theme_color_light' => ['BRAND_THEME_COLOR_LIGHT'],
            'theme_color_dark' => ['BRAND_THEME_COLOR_DARK'],
            'mobile_splash_color' => ['BRAND_MOBILE_SPLASH_COLOR'],
        ];
        $envColors = [];
        foreach ($colorEnv as $ck => $names) {
            foreach ($names as $name) {
                $val = $this->runtimeEnv($name, $runtimeFileEnv);
                if ($val !== null && $val !== '') {
                    $envColors[$ck] = $val;
                    break;
                }
            }
        }

        $brandColorsJson = $this->runtimeEnv('ROOTK_TENANT_BRAND_COLORS', $runtimeFileEnv);
        if ($brandColorsJson) {
            $decoded = json_decode($brandColorsJson, true);
            if (is_array($decoded)) {
                foreach ($decoded as $item) {
                    if (! is_array($item) || empty($item['name']) || empty($item['value'])) {
                        continue;
                    }
                    $envColors[(string) $item['name']] = (string) $item['value'];
                }
            }
        }

        if ($envColors !== []) {
            $out['colors'] = array_merge($out['colors'] ?? [], $this->normalizeColors($envColors));
        }
        if (! empty($out['displayName']) && empty($out['displayNameAr'])) {
            $out['displayNameAr'] = (string) $out['displayName'];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $merged
     * @return array{
     *   displayName: string,
     *   displayNameAr: string,
     *   shortName: string,
     *   logoLightUrl: string,
     *   logoDarkUrl: string,
     *   faviconUrl: string,
     *   colors: array<string, string>,
     *   websiteTitle: string,
     *   websiteDescription: string,
     *   exportPrefix: string,
     *   mobileAppName: string,
     *   domain: string|null
     * }
     */
    private function normalize(array $merged): array
    {
        $colors = $this->normalizeColors(is_array($merged['colors'] ?? null) ? $merged['colors'] : []);

        $displayName = trim((string) ($merged['displayName'] ?? 'Default Company'));
        $displayNameAr = trim((string) ($merged['displayNameAr'] ?? 'الشركة الافتراضية'));

        // If APP_NAME / displayName is Arabic but AR field is still the neutral default, mirror it
        if (
            $displayName !== ''
            && $displayName !== 'Default Company'
            && ($displayNameAr === '' || $displayNameAr === 'الشركة الافتراضية')
            && preg_match('/\p{Arabic}/u', $displayName)
        ) {
            $displayNameAr = $displayName;
        }

        $short = trim((string) ($merged['shortName'] ?? ''));
        if ($short === '' || $short === 'Company') {
            $source = $displayNameAr !== '' ? $displayNameAr : $displayName;
            if ($source !== 'Default Company' && $source !== 'الشركة الافتراضية') {
                $short = mb_substr($source, 0, 32);
            } else {
                $short = 'Company';
            }
        }

        return [
            'displayName' => $displayName !== '' ? $displayName : 'Default Company',
            'displayNameAr' => $displayNameAr !== '' ? $displayNameAr : $displayName,
            'shortName' => $short,
            'logoLightUrl' => (string) ($merged['logoLightUrl'] ?? '/branding/default-logo.svg'),
            'logoDarkUrl' => (string) ($merged['logoDarkUrl'] ?? $merged['logoLightUrl'] ?? '/branding/default-logo.svg'),
            'faviconUrl' => (string) ($merged['faviconUrl'] ?? '/branding/default-favicon.svg'),
            'colors' => $colors,
            'websiteTitle' => trim((string) ($merged['websiteTitle'] ?? $displayName)) ?: $displayName,
            'websiteDescription' => trim((string) ($merged['websiteDescription'] ?? 'Business management platform.')),
            'exportPrefix' => trim((string) ($merged['exportPrefix'] ?? 'EXPORT')) ?: 'EXPORT',
            'mobileAppName' => trim((string) ($merged['mobileAppName'] ?? $displayName)) ?: $displayName,
            'releaseVersion' => $this->normalizeReleaseVersion((string) ($merged['releaseVersion'] ?? '')),
            'domain' => isset($merged['domain']) && is_string($merged['domain']) && $merged['domain'] !== ''
                ? $merged['domain']
                : null,
        ];
    }

    private function normalizeReleaseVersion(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            $raw = $this->packageJsonVersion() ?: '1.1.0';
        }
        if ($raw !== '' && ! str_starts_with(strtolower($raw), 'v')) {
            $raw = 'v'.$raw;
        }

        return $raw !== '' ? $raw : 'v1.6.6';
    }

    private function packageJsonVersion(): ?string
    {
        try {
            $path = base_path('package.json');
            if (! is_file($path)) {
                return null;
            }
            $data = json_decode((string) File::get($path), true);
            $v = is_array($data) ? ($data['version'] ?? null) : null;

            return is_string($v) && $v !== '' ? $v : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $colors
     * @return array<string, string>
     */
    private function normalizeColors(array $colors): array
    {
        $aliases = [
            'primary' => 'primary_color',
            'secondary' => 'secondary_color',
            'accent' => 'accent_color',
        ];
        $out = [];
        foreach ($colors as $k => $v) {
            if (! is_string($k) || ! is_string($v) || $v === '') {
                continue;
            }
            $key = $aliases[$k] ?? $k;
            $hex = $this->normalizeHex($v);
            if ($hex !== null) {
                $out[$key] = $hex;
            }
        }

        return $out;
    }

    private function normalizeHex(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value)) {
            if (strlen($value) === 4) {
                return sprintf('#%s%s%s%s%s%s', $value[1], $value[1], $value[2], $value[2], $value[3], $value[3]);
            }

            return strtoupper($value[0]).strtolower(substr($value, 1));
        }
        if (preg_match('/^([0-9a-fA-F]{6})$/', $value)) {
            return '#'.strtolower($value);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $brand
     * @return array<string, mixed>
     */
    private function mapBrandFile(array $brand): array
    {
        return array_filter([
            'displayName' => isset($brand['display_name']) ? (string) $brand['display_name'] : null,
            'displayNameAr' => isset($brand['display_name_ar']) ? (string) $brand['display_name_ar'] : null,
            'shortName' => isset($brand['short_name']) ? (string) $brand['short_name'] : null,
            'exportPrefix' => isset($brand['export_prefix']) ? (string) $brand['export_prefix'] : null,
            'mobileAppName' => isset($brand['mobile_app_name']) ? (string) $brand['mobile_app_name'] : null,
            'domain' => isset($brand['domain']) && is_string($brand['domain']) ? $brand['domain'] : null,
        ], static fn ($v) => $v !== null && $v !== '');
    }

    /**
     * @param  array<string, mixed>  $out
     * @param  array<string, mixed>  $assets
     * @return array<string, mixed>
     */
    private function applyAssetFallbacks(array $out, array $assets): array
    {
        foreach (['logoLightUrl' => 'logo_light', 'logoDarkUrl' => 'logo_dark', 'faviconUrl' => 'favicon'] as $outKey => $assetKey) {
            $path = $out[$outKey] ?? null;
            if (! is_string($path) || $path === '' || str_starts_with($path, 'http')) {
                continue;
            }
            $relative = ltrim(parse_url($path, PHP_URL_PATH) ?: $path, '/');
            if ($relative !== '' && is_file(public_path($relative))) {
                continue;
            }
            $fallbackKey = $assetKey === 'favicon' ? 'fallback_favicon' : 'fallback_logo';
            if (! empty($assets[$fallbackKey])) {
                $out[$outKey] = (string) $assets[$fallbackKey];
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $path): array
    {
        try {
            if (! is_file($path)) {
                return [];
            }
            $raw = File::get($path);
            $data = json_decode($raw, true);

            return is_array($data) ? $data : [];
        } catch (\Throwable) {
            return [];
        }
    }

    private function env(string $key): ?string
    {
        $v = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        if ($v === false || $v === null) {
            return null;
        }
        $s = trim((string) $v);

        return $s === '' ? null : $s;
    }

    /**
     * @return array<string, string>
     */
    private function parseRootkEnvFile(string $path): array
    {
        try {
            if (! is_file($path)) {
                return [];
            }
            $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if ($lines === false) {
                return [];
            }
            $values = [];
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
                    continue;
                }
                [$key, $value] = explode('=', $line, 2);
                $key = trim($key);
                if ($key === '' || ! preg_match('/^[A-Z0-9_]+$/', $key)) {
                    continue;
                }
                $value = trim($value);
                if ((str_starts_with($value, '"') && str_ends_with($value, '"'))
                    || (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
                    $value = substr($value, 1, -1);
                }
                $values[$key] = $value;
            }

            return $values;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return array<string, string>
     */
    private function parseRuntimeVariables(mixed $variables): array
    {
        if (! is_array($variables)) {
            return [];
        }
        $values = [];
        foreach ($variables as $key => $item) {
            $name = is_string($key) ? $key : (is_array($item) ? ($item['name'] ?? null) : null);
            $value = is_string($key) ? $item : (is_array($item) ? ($item['value'] ?? null) : null);
            if (is_string($name) && preg_match('/^[A-Z0-9_]+$/', $name) && is_scalar($value)) {
                $values[$name] = (string) $value;
            }
        }

        return $values;
    }

    /** @param array<string, string> $runtimeFileEnv */
    private function runtimeEnv(string $key, array $runtimeFileEnv): ?string
    {
        if (array_key_exists($key, $runtimeFileEnv)) {
            $value = trim($runtimeFileEnv[$key]);

            return $value === '' ? null : $value;
        }

        return $this->env($key);
    }

    private function runtimeFilesSignature(): string
    {
        $parts = [];
        foreach ([
            '.rootk/branding.json',
            '.rootk/tenant.json',
            '.rootk/tenant.env',
            '.rootk/runtime-config.json',
            '.rootk/deployment.env',
            'branding/brand.json',
            'branding/colors.json',
            'branding/assets.json',
            'branding/seo.json',
        ] as $relativePath) {
            $path = base_path($relativePath);
            $parts[] = is_file($path) ? ($relativePath.':'.(sha1_file($path) ?: 'unreadable')) : ($relativePath.':missing');
        }

        return sha1(implode('|', $parts));
    }

    private function absolutePublicUrl(string $path): string
    {
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, 'data:')) {
            return $path;
        }
        $domain = trim((string) ($this->get()['domain'] ?? ''));
        if ($domain !== '') {
            $origin = preg_match('#^https?://#i', $domain) ? $domain : 'https://'.$domain;

            return rtrim($origin, '/').'/'.ltrim($path, '/');
        }

        return url('/'.ltrim($path, '/'));
    }

    private function resolvePublicUrl(string $path): string
    {
        if ($path === '') {
            return '/branding/default-logo.svg';
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, 'data:')) {
            return $path;
        }

        return '/'.ltrim($path, '/');
    }
}
