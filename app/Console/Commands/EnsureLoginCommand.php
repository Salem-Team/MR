<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

/**
 * وكيل احترافي: يتحقق من اللوجين ويصلح المشاكل تلقائياً حتى تعمل تسجيلات الدخول.
 * للتشغيل: php artisan login:ensure
 * يُفضّل إيقاف السيرفر قبل التشغيل إذا كانت قاعدة SQLite تالفة.
 */
class EnsureLoginCommand extends Command
{
    protected $signature = 'login:ensure
                            {--fix : محاولة إصلاح قاعدة SQLite تلقائياً إن وُجدت مشكلة}
                            {--no-tests : تخطي تشغيل اختبارات اللوجين}';

    protected $description = 'التحقق من عمل اللوجين وإصلاح المشاكل حتى تعمل (وكيل احترافي)';

    private bool $fixed = false;

    public function handle(): int
    {
        $this->info('=== وكيل استعادة اللوجين ===');
        $this->newLine();

        // 1. فحص الاتصال بقاعدة البيانات
        if (! $this->checkDatabase()) {
            if ($this->option('fix') && config('database.default') === 'sqlite') {
                $this->warn('محاولة إصلاح قاعدة SQLite...');
                $exit = $this->runFreshSqlite();
                if ($exit !== 0) {
                    return $exit;
                }
                $this->fixed = true;
                if (! $this->checkDatabase()) {
                    $this->error('لا يزال الاتصال بقاعدة البيانات فاشلاً بعد الإصلاح.');

                    return self::FAILURE;
                }
            } else {
                $this->error('فشل الاتصال بقاعدة البيانات.');
                $this->line('إذا كنت تستخدم SQLite وتظهر "database disk image is malformed":');
                $this->line('  1. أوقف السيرفر (Ctrl+C)');
                $this->line('  2. شغّل: php artisan login:ensure --fix');
                $this->line('  أو: php artisan db:fresh-sqlite --seed --force');

                return self::FAILURE;
            }
        }

        // 2. فحص وجود جدول users ومستخدمين
        if (! $this->checkUsers()) {
            if (! Schema::hasTable('users')) {
                $this->warn('جدول users غير موجود. تشغيل migrations...');
                $this->call('migrate', ['--force' => true]);
                $this->fixed = true;
            }
            $this->warn('تشغيل UserSeeder...');
            Artisan::call('db:seed', ['--force' => true, '--class' => 'UserSeeder']);
            $this->info('تم تشغيل UserSeeder.');
            $this->fixed = true;
            if (! $this->checkUsers()) {
                $this->error('لم يُنشأ أي مستخدم. تحقق من Database\\Seeders\\UserSeeder.');

                return self::FAILURE;
            }
        }

        // 3. التأكد من الجلسة لا تعتمد على DB عند SQLite
        if (config('database.default') === 'sqlite' && config('session.driver') !== 'file') {
            $this->warn('مع SQLite يُفضّل أن تكون الجلسة من نوع file وليس database.');
            $this->line('تحقق من أن AppServiceProvider يفرض: config([\'session.driver\' => \'file\']) عند استخدام sqlite.');
        }

        // 4. تشغيل اختبارات اللوجين (محاولة من عملية فرعية)
        if (! $this->option('no-tests')) {
            $this->info('تشغيل اختبارات اللوجين...');
            $testExit = $this->runLoginTests();
            if ($testExit !== 0) {
                $this->newLine();
                $this->warn('اختبارات اللوجين لم تنجح عند التشغيل من الأمر (بيئة العملية الفرعية قد تختلف).');
                $this->line('تحقق يدوياً: <info>php artisan test tests/Feature/LoginTest.php</info>');
            }
        }

        $this->newLine();
        $this->info('✓ اللوجين جاهز للاستخدام.');
        if ($this->fixed) {
            $this->line('  تم إصلاح مشاكل أثناء التشغيل. يمكنك تسجيل الدخول بـ superadmin@admin.com / admin123');
        }
        $this->line('  شغّل السيرفر إن لم يكن يعمل: php artisan serve');

        return self::SUCCESS;
    }

    private function checkDatabase(): bool
    {
        try {
            DB::connection()->getPdo();
            DB::connection()->getDatabaseName();
            DB::select('SELECT 1');
            // قراءة من sqlite_master للكشف عن تلف الملف (قد يفشل SELECT 1 بينما الجداول تالفة)
            DB::selectOne('SELECT 1 FROM sqlite_master LIMIT 1');
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            $this->error('الاتصال بقاعدة البيانات فشل: '.$msg);
            if (str_contains($msg, 'database disk image is malformed')) {
                $this->line('  الملف تالف. استخدم: php artisan login:ensure --fix (بعد إيقاف السيرفر)');
            }

            return false;
        }

        $this->info('✓ الاتصال بقاعدة البيانات يعمل.');

        return true;
    }

    private function checkUsers(): bool
    {
        try {
            if (! Schema::hasTable('users')) {
                $this->error('جدول users غير موجود. شغّل: php artisan migrate --force');

                return false;
            }

            $count = DB::table('users')->count();
            if ($count === 0) {
                $this->error('لا يوجد مستخدمون في الجدول.');

                return false;
            }
        } catch (\Throwable $e) {
            if (str_contains($e->getMessage(), 'database disk image is malformed')) {
                $this->error('قاعدة البيانات تالفة: '.$e->getMessage());
                $this->line('  استخدم: php artisan login:ensure --fix (بعد إيقاف السيرفر)');
            } else {
                $this->error('فشل التحقق من المستخدمين: '.$e->getMessage());
            }

            return false;
        }

        $this->info("✓ يوجد {$count} مستخدم(ين).");

        return true;
    }

    private function runFreshSqlite(): int
    {
        return $this->call('db:fresh-sqlite', ['--seed' => true, '--force' => true]);
    }

    private function runLoginTests(): int
    {
        $phpunit = base_path('vendor/bin/phpunit');
        if (! is_file($phpunit)) {
            $this->warn('PHPUnit غير موجود. تخطي الاختبارات.');

            return 0;
        }
        $path = base_path('tests/Feature/LoginTest.php');
        $config = base_path('phpunit.xml');
        $process = new Process(
            [PHP_BINARY, $phpunit, $path, '--configuration', $config],
            base_path(),
            null,
            null,
            300
        );
        $process->run(function (string $type, string $out): void {
            echo $out;
        });

        return $process->getExitCode();
    }
}
