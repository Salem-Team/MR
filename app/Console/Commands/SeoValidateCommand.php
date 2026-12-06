<?php

namespace App\Console\Commands;

use App\Models\SiteService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class SeoValidateCommand extends Command
{
    protected $signature = 'seo:validate';

    protected $description = 'Run a quick SEO audit: config, sitemap, robots, branding.';

    public function handle(): int
    {
        $this->info('SEO validation — branding + routes');
        $this->newLine();

        $ok = true;

        // 1. Branding display name (white-label; not a fixed product string)
        $displayName = function_exists('branding') ? trim((string) branding()->displayName()) : 'Default Company';

        if ($displayName !== '') {
            $this->components->twoColumnDetail('Branding display name', $displayName.' [OK]');
        } else {
            $this->components->twoColumnDetail('Branding display name', '[FAIL: empty — set branding or APP_NAME]');
            $ok = false;
        }

        // 2. SEO config
        $siteName = function_exists('branding') ? branding()->websiteTitle() : 'Default Company';
        $desc = function_exists('branding') ? branding()->websiteDescription() : 'Business management platform.';
        $len = mb_strlen($desc);
        $this->components->twoColumnDetail('SEO site name', $siteName ?: '—');
        $this->components->twoColumnDetail('Default meta description length', "{$len} chars ".($len >= 140 && $len <= 160 ? '[OK]' : '[WARN: aim 140–160]'));

        // 3. Sitemap URLs (config + dynamic /services/{slug} same as SitemapController)
        $urls = config('seo.sitemap_urls', []);
        $n = count($urls);
        if (Schema::hasTable('site_services')) {
            $n += SiteService::query()
                ->active()
                ->whereNotNull('slug')
                ->where('slug', '!=', '')
                ->count();
        }
        $this->components->twoColumnDetail('Sitemap URLs count (config + services)', $n.' [OK]');

        // 4. Routes
        $hasSitemap = \Illuminate\Support\Facades\Route::has('sitemap');
        $hasRobots = \Illuminate\Support\Facades\Route::has('robots');
        $this->components->twoColumnDetail('Route sitemap.xml', $hasSitemap ? 'registered [OK]' : 'missing [FAIL]');
        $this->components->twoColumnDetail('Route robots.txt', $hasRobots ? 'registered [OK]' : 'missing [FAIL]');
        $hasPublicServices = \Illuminate\Support\Facades\Route::has('public.services.show');
        $hasPublicLocations = \Illuminate\Support\Facades\Route::has('public.locations.show');
        $this->components->twoColumnDetail('Route public services', $hasPublicServices ? 'registered [OK]' : 'missing [FAIL]');
        $this->components->twoColumnDetail('Route public locations', $hasPublicLocations ? 'registered [OK]' : 'missing [FAIL]');
        $branchCount = count(app(\App\Services\Seo\SeoService::class)->branches());
        $this->components->twoColumnDetail('Public branches for local SEO', (string) $branchCount.' [OK]');
        if (! $hasSitemap || ! $hasRobots || ! $hasPublicServices || ! $hasPublicLocations) {
            $ok = false;
        }

        $this->newLine();
        $this->info($ok ? 'SEO validation passed.' : 'Review warnings above.');

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
