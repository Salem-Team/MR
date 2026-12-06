<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;

/**
 * فحص جاهزية الصفحة الرئيسية (/) — يقلل احتمال 500 على السيرفر.
 * نفّذ على السيرفر: php artisan landing:check
 */
class LandingReadinessCommand extends Command
{
    protected $signature = 'landing:check';

    protected $description = 'فحص جاهزية الصفحة الرئيسية (تجنب 500): config، storage، build، seo';

    public function handle(): int
    {
        $this->info('فحص جاهزية الصفحة الرئيسية (/)...');
        $fail = 0;

        // 1. Config قابل للتحميل
        try {
            $name = function_exists('branding') ? branding()->displayName() : 'Default Company';
            $this->line('  ✓ branding.displayName = '.$name);
        } catch (\Throwable $e) {
            $this->error('  ✗ فشل تحميل الإعدادات: '.$e->getMessage());
            $this->line('    جرّب: php artisan config:clear');
            $fail++;
        }

        // 2. Managed ROOTK tenants must keep config uncached for live branding.
        $configCached = File::exists(base_path('bootstrap/cache/config.php'));
        $managedRootk = File::exists(base_path('.rootk/tenant.env'))
            || File::exists(base_path('.rootk/branding.json'));
        if ($managedRootk && $configCached) {
            $this->warn('  ⚠ امسح config cache للمستأجر المُدار: php artisan config:clear');
        } elseif (! $managedRootk && ! app()->environment('local') && ! $configCached) {
            $this->warn('  ⚠ النشر غير المُدار يمكنه استخدام config:cache');
        } else {
            $this->line('  ✓ إعدادات الكاش مناسبة');
        }

        // 3. SEO config (مطلوب لـ app.blade.php)
        try {
            $seo = config('seo.organization');
            if (! is_array($seo)) {
                $this->warn('  ⚠ seo.organization يجب أن يكون مصفوفة');
            } else {
                $this->line('  ✓ seo.organization موجود');
            }
        } catch (\Throwable $e) {
            $this->error('  ✗ seo config: '.$e->getMessage());
            $fail++;
        }

        // 4. storage و bootstrap/cache قابلة للكتابة
        $storage = storage_path();
        $bootstrapCache = base_path('bootstrap/cache');
        if (! is_writable($storage)) {
            $this->error('  ✗ storage غير قابل للكتابة: '.$storage);
            $fail++;
        } else {
            $this->line('  ✓ storage قابل للكتابة');
        }
        if (! is_writable($bootstrapCache)) {
            $this->error('  ✗ bootstrap/cache غير قابل للكتابة');
            $this->line('    جرّب: chmod -R 775 bootstrap/cache');
            $fail++;
        } else {
            $this->line('  ✓ bootstrap/cache قابل للكتابة');
        }

        // 5. وجود build (في الإنتاج ضروري لتحميل الواجهة)
        $manifestPath = public_path('build/manifest.json');
        $hasBuild = File::isFile($manifestPath);
        if (! app()->environment('local') && ! $hasBuild) {
            $this->error('  ✗ ملف البناء مفقود. نفّذ على السيرفر: npm ci && npm run build');
            $fail++;
        } elseif ($hasBuild) {
            $this->line('  ✓ build/manifest.json موجود');
        } else {
            $this->line('  ○ في التطوير: شغّل npm run dev أو npm run build');
        }

        if ($fail > 0) {
            $this->newLine();
            $this->error("تم اكتشاف {$fail} مشكلة. أصلحها ثم حدّث الصفحة الرئيسية.");

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('جاهزية الصفحة الرئيسية OK. إذا استمر 500 راجع storage/logs/laravel.log');

        return self::SUCCESS;
    }
}
