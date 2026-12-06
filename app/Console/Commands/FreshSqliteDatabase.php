<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class FreshSqliteDatabase extends Command
{
    protected $signature = 'db:fresh-sqlite
                            {--seed : تشغيل السيدر بعد الـ migrate}
                            {--force : تشغيل بدون تأكيد}';

    protected $description = 'حذف ملف SQLite التالف وإنشاء قاعدة جديدة وتشغيل migrations (أوقف السيرفر أولاً)';

    public function handle(): int
    {
        $connection = config('database.default');
        if ($connection !== 'sqlite') {
            $this->warn('قاعدة البيانات الحالية ليست SQLite. استخدم: php artisan migrate:fresh --seed');

            return self::FAILURE;
        }

        $path = config('database.connections.sqlite.database');
        if ($path === ':memory:') {
            $this->warn('الاتصال يستخدم :memory:. لا يوجد ملف لحذفه.');

            return self::FAILURE;
        }

        // مسار مطلق (مثل C:\... أو /var/...) نستخدمه كما هو؛ وإلا نربطه بـ base_path
        $isAbsolute = preg_match('#^[A-Za-z]:\\\\#', $path) === 1 || str_starts_with($path, '/');
        $fullPath = $isAbsolute ? $path : base_path($path);
        if (! File::exists($fullPath)) {
            $this->line('ملف القاعدة غير موجود. تشغيل migrate فقط...');
            $this->call('migrate', ['--force' => true]);
            if ($this->option('seed')) {
                $this->call('db:seed', ['--force' => true, '--class' => 'UserSeeder']);
            }

            return self::SUCCESS;
        }

        $this->info('ملف القاعدة: '.$fullPath);

        DB::disconnect();
        $this->info('تم فصل الاتصال بقاعدة البيانات.');

        if (! $this->option('force') && ! app()->environment('testing') && ! $this->confirm('حذف الملف وإعادة إنشاء القاعدة؟ (أوقف السيرفر أولاً)', true)) {
            return self::SUCCESS;
        }

        try {
            File::delete($fullPath);
        } catch (\Throwable $e) {
            $this->error('تعذّر حذف الملف: '.$e->getMessage());
            $this->line('أوقف السيرفر (Ctrl+C في نافذة php artisan serve) ثم شغّل: php artisan db:fresh-sqlite --seed --force');

            return self::FAILURE;
        }

        if (File::exists($fullPath)) {
            $this->error('الملف لا يزال موجوداً (قد يكون مفتوحاً من السيرفر). أوقف السيرفر ثم شغّل: php artisan db:fresh-sqlite --seed --force');

            return self::FAILURE;
        }

        $this->info('تم حذف الملف. جاري تشغيل migrations...');
        $this->call('migrate', ['--force' => true]);

        if ($this->option('seed')) {
            $this->call('db:seed', ['--force' => true, '--class' => 'UserSeeder']);
            $this->info('تم تشغيل UserSeeder. يمكنك تسجيل الدخول بـ superadmin@admin.com / admin123');
        }

        $this->newLine();
        $this->info('تم. شغّل السيرفر مجدداً وجرّب تسجيل الدخول.');

        return self::SUCCESS;
    }
}
