<?php

namespace App\Console\Commands;

use App\Support\WebPush\WebPushVapidBootstrap;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Minishlink\WebPush\VAPID;

class WebPushGenerateVapidKeysCommand extends Command
{
    protected $signature = 'webpush:generate-vapid-keys
                            {--force : استبدال الملف إن وُجد}';

    protected $description = 'توليد مفاتيح VAPID لإشعارات المتصفح وحفظها في storage/app/private/webpush_vapid.json (بديل عن لصق المفاتيح في .env)';

    public function handle(): int
    {
        $path = WebPushVapidBootstrap::storagePath();

        $envPublic = env('VAPID_PUBLIC_KEY');
        if (is_string($envPublic) && trim($envPublic) !== '' && ! $this->option('force')) {
            $this->info('المفاتيح مضبوطة في .env (VAPID_PUBLIC_KEY). لا حاجة لملف التخزين. استخدم --force لتوليد ملف رغم ذلك.');

            return self::SUCCESS;
        }

        if (File::exists($path) && ! $this->option('force')) {
            $this->warn('الملف موجود: '.$path);
            $this->line('للاستبدال: php artisan webpush:generate-vapid-keys --force');

            return self::SUCCESS;
        }

        try {
            $keys = VAPID::createVapidKeys();
        } catch (\Throwable $e) {
            $this->error('تعذّر توليد المفاتيح (OpenSSL/EC مطلوب عادةً على الخادم): '.$e->getMessage());
            $this->line('على الجهاز: جرّب الأمر على سيرفر Linux أو ثبّت OpenSSL المناسب.');
            $this->line('بديل: ثبّت npx web-push ثم: npx web-push generate-vapid-keys');
            $this->line('ثم انسخ المفتاحين إلى .env أو أنشئ الملف يدوياً: '.WebPushVapidBootstrap::storagePath());

            return self::FAILURE;
        }

        $subject = WebPushVapidBootstrap::defaultSubject();

        $payload = [
            'subject' => $subject,
            'public_key' => $keys['publicKey'],
            'private_key' => $keys['privateKey'],
        ];

        $dir = dirname($path);
        if (! is_dir($dir)) {
            File::makeDirectory($dir, 0750, true);
        }

        File::put($path, json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        @chmod($path, 0600);

        $this->info('تم إنشاء مفاتيح VAPID وحفظها في:');
        $this->line($path);
        $this->newLine();
        $this->line('VAPID_SUBJECT المستخدم: '.$subject);
        $this->newLine();
        $this->warn('نفّذ على الخادم بعد النشر: php artisan config:clear (أو config:cache) ثم أعد تشغيل PHP-FPM/Octane إن وُجد.');

        return self::SUCCESS;
    }
}
