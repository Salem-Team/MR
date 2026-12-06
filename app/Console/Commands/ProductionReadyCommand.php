<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

/**
 * جاهزية الإنتاج: كاش الإعدادات والمسارات والـ views، وحذف hot، وربط التخزين.
 * نفّذ على السيرفر بعد النشر: php artisan production:ready
 *
 * ROOTK / multi-tenant: if `.rootk/tenant.env` exists or ROOTK_TENANT_ID is set,
 * skip config:cache (and full optimize) so live branding env overrides stay readable.
 * Prefer `php artisan config:clear` on managed tenants; route/view cache may still run.
 */
class ProductionReadyCommand extends Command
{
    protected $signature = 'production:ready
                            {--no-cache : عدم تشغيل config/route/view cache}
                            {--link-storage : مُهمل — ربط التخزين يُنفّذ دائماً}';

    protected $description = 'إعداد التطبيق للإنتاج (كاش، حذف hot، ربط التخزين)';

    public function handle(): int
    {
        $this->info('إعداد النظام للإنتاج...');

        $isRootkTenant = File::isFile(base_path('.rootk/tenant.env'))
            || filled(env('ROOTK_TENANT_ID'));

        if (! $this->option('no-cache')) {
            if ($isRootkTenant) {
                // BrandingService reads live ROOTK/BRAND_* env — config:cache would freeze stale APP_NAME/seo.
                $this->warn('  ROOTK tenant detected — skipping config:cache (and optimize). Run config:clear if needed.');
                Artisan::call('config:clear');
                $this->line('  ✓ config:clear');

                $this->info('  تشغيل route:cache');
                Artisan::call('route:cache');
                $this->line('  ✓ تم');

                $this->info('  تشغيل view:cache');
                Artisan::call('view:cache');
                $this->line('  ✓ تم');

                $this->info('  تشغيل event:cache');
                Artisan::call('event:cache');
                $this->line('  ✓ تم');
            } else {
                $this->info('  تشغيل config:cache');
                Artisan::call('config:cache');
                $this->line('  ✓ تم');

                $this->info('  تشغيل route:cache');
                Artisan::call('route:cache');
                $this->line('  ✓ تم');

                $this->info('  تشغيل view:cache');
                Artisan::call('view:cache');
                $this->line('  ✓ تم');

                $this->info('  تشغيل event:cache');
                Artisan::call('event:cache');
                $this->line('  ✓ تم');

                $this->info('  تشغيل optimize');
                Artisan::call('optimize');
                $this->line('  ✓ تم');
            }
        }

        $hotPath = public_path('hot');
        if (File::isFile($hotPath)) {
            @unlink($hotPath);
            $this->line('  ✓ حذف ملف hot (استخدام البناء فقط)');
        }

        // دائماً وبلا شرط: غياب public/storage يجعل كل الملفات المرفوعة (شعارات، أغلفة، مرفقات)
        // ترجع 404 على الموقع. الأمر idempotent فتشغيله في كل نشرة آمن.
        $this->info('  ضمان روابط التخزين (public/storage)');
        Artisan::call('storage:ensure-link', [], $this->getOutput());

        $this->newLine();
        $appUrl = (string) (config('app.url') ?: 'https://your-domain.example');
        $this->info("تم. تأكد من: APP_DEBUG=false و APP_URL={$appUrl} ووجود public/build (npm run build).");

        return self::SUCCESS;
    }
}
