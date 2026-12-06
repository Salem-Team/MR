<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\PlatformBrand;
use App\Services\Branding\BrandingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

/**
 * ROOTK post-deploy installer.
 * Safe to re-run: migrates, ensures default platform_brands row, clears caches.
 * Does not overwrite ROOTK-injected branding files; ROOTK may re-sync after this.
 */
class RootkInstallCommand extends Command
{
    protected $signature = 'rootk:install';

    protected $description = 'ROOTK product install: migrate, ensure default brand, clear caches (no config:cache)';

    public function handle(BrandingService $branding): int
    {
        $this->info('ROOTK install starting…');

        $this->info('  migrate --force');
        Artisan::call('migrate', ['--force' => true]);
        $this->line(trim(Artisan::output()) ?: '  ✓ migrate');

        $this->ensureDefaultBrandRow();

        // Managed tenants: never config:cache — ROOTK syncs branding live after install
        foreach (['config:clear', 'route:clear', 'view:clear', 'cache:clear', 'queue:restart'] as $cmd) {
            $this->info("  {$cmd}");
            try {
                Artisan::call($cmd);
                $this->line('  ✓');
            } catch (\Throwable $e) {
                $this->warn("  skipped {$cmd}: ".$e->getMessage());
            }
        }

        $branding->bustCache();
        if (Artisan::has('octane:reload')) {
            try {
                Artisan::call('octane:reload');
                $this->line('  ✓ octane:reload');
            } catch (\Throwable $e) {
                $this->warn('  skipped octane:reload: '.$e->getMessage());
            }
        }
        $resolved = $branding->get();
        $this->info('  Branding: '.$resolved['displayName'].' / '.$resolved['displayNameAr']);
        $this->info('ROOTK install complete.');

        return self::SUCCESS;
    }

    private function ensureDefaultBrandRow(): void
    {
        if (! Schema::hasTable('platform_brands')) {
            return;
        }

        $exists = PlatformBrand::query()->where('is_default', true)->exists();
        if ($exists) {
            $this->line('  ✓ platform_brands default row exists');

            return;
        }

        PlatformBrand::query()->create([
            'is_default' => true,
            'display_name' => 'Default Company',
            'display_name_ar' => 'الشركة الافتراضية',
            'short_name' => 'Company',
            'logo_light' => '/branding/default-logo.svg',
            'logo_dark' => '/branding/default-logo.svg',
            'favicon' => '/branding/default-favicon.svg',
            'colors' => [
                'primary_color' => '#1180ee',
                'secondary_color' => '#0B2A6F',
                'accent_color' => '#4AA3DF',
            ],
            'website_title' => 'Default Company',
            'website_description' => 'Business management platform.',
            'export_prefix' => 'EXPORT',
            'mobile_app_name' => 'Default Company',
        ]);

        $this->line('  ✓ created neutral platform_brands default row');
    }
}
