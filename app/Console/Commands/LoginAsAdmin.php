<?php

namespace App\Console\Commands;

use App\Services\Auth\LoginAsAdminService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\URL;

class LoginAsAdmin extends Command
{
    protected $signature = 'login:admin
                            {--url : طباعة رابط موقع لتسجيل الدخول كأدمن فقط}
                            {--check : التحقق من بيانات الأدمن فقط دون طباعة رابط}';

    protected $description = 'التحقق من عمل تسجيل الدخول بالأدمن وطباعة رابط دخول سريع (موقع)';

    public function handle(LoginAsAdminService $loginService): int
    {
        $onlyCheck = $this->option('check');
        $onlyUrl = $this->option('url');

        $this->info('جارٍ التحقق من مستخدم الأدمن...');

        $admin = $loginService->findAdminUser(LoginAsAdminService::ADMIN_EMAIL);
        if (! $admin) {
            $this->error('لم يتم العثور على مستخدم بأيميل: '.LoginAsAdminService::ADMIN_EMAIL);
            $this->line('تأكد من تشغيل: php artisan db:seed --class=UserSeeder');

            return self::FAILURE;
        }

        if ($admin->status !== 'active') {
            $this->error('حساب الأدمن غير نشط (status: '.$admin->status.').');

            return self::FAILURE;
        }

        $credentialsOk = $loginService->validateDefaultAdminCredentials();
        if (! $credentialsOk) {
            $this->error('كلمة المرور الافتراضية غير مطابقة. تأكد من السيدر أو غيّر كلمة المرور.');

            return self::FAILURE;
        }

        $this->info('✓ تم العثور على أدمن نشط وبيانات الدخول صحيحة.');
        $this->line('  البريد: '.LoginAsAdminService::ADMIN_EMAIL);
        $this->line('  الدور: '.$admin->role);

        if ($onlyCheck) {
            return self::SUCCESS;
        }

        $signedUrl = URL::temporarySignedRoute(
            'login-as-admin',
            now()->addMinutes(5)
        );

        if ($onlyUrl) {
            $this->line($signedUrl);

            return self::SUCCESS;
        }

        $this->newLine();
        $this->info('رابط تسجيل دخول سريع (صالح 5 دقائق):');
        $this->line($signedUrl);
        $this->newLine();
        $this->comment('افتح الرابط في المتصفح للتأكد من عمل اللوجين ثم التحويل إلى لوحة التحكم.');

        return self::SUCCESS;
    }
}
