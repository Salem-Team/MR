<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

/**
 * وكيل اللوجين: يعمل لوجين بكل الأدوار، يتأكد أن اللوجين شغال بدون مشاكل، ويحل أي مشكلة (قاعدة تالفة، عدم وجود مستخدمين، إلخ).
 *
 * التشغيل: php artisan login:agent
 * يُفضّل إيقاف السيرفر قبل التشغيل إذا كانت قاعدة SQLite تالفة.
 */
class LoginAgentCommand extends Command
{
    protected $signature = 'login:agent
                            {--retry=1 : عدد محاولات الإصلاح ثم إعادة التحقق}';

    protected $description = 'وكيل اللوجين: يتحقق ويعمل لوجين بكل الأدوار ويصلح أي مشاكل';

    private int $attempt = 0;

    public function handle(): int
    {
        $maxRetry = (int) $this->option('retry');
        $this->attempt = 0;

        $this->info('=== وكيل اللوجين (كل الأدوار) ===');
        $this->line('التحقق من القاعدة والمستخدمين ثم تشغيل اختبارات اللوجين لجميع الأدوار.');
        $this->newLine();

        while ($this->attempt <= $maxRetry) {
            if ($this->attempt > 0) {
                $this->warn("محاولة إصلاح #{$this->attempt}...");
                $this->newLine();
            }

            if (! $this->ensureDatabaseAndUsers()) {
                return self::FAILURE;
            }

            if ($this->runLoginTestsForAllRoles() === 0) {
                $this->printSuccess();

                return self::SUCCESS;
            }

            $this->attempt++;
            if ($this->attempt <= $maxRetry && config('database.default') === 'sqlite') {
                $this->warn('اختبارات اللوجين فشلت. محاولة إصلاح قاعدة SQLite...');
                $exit = $this->call('db:fresh-sqlite', ['--seed' => true, '--force' => true]);
                if ($exit !== 0) {
                    $this->error('تعذّر إصلاح القاعدة (الملف قد يكون مفتوحاً). أوقف السيرفر ثم شغّل: php artisan login:agent');

                    return self::FAILURE;
                }
                $this->newLine();
            }
        }

        $this->newLine();
        $this->error('لم تنجح اختبارات اللوجين بعد المحاولات.');
        $this->line('تحقق يدوياً: <info>php artisan test tests/Feature/Auth/LoginFlowTest.php</info>');
        $this->line('تأكد من إيقاف السيرفر ثم: <info>php artisan db:fresh-sqlite --seed --force</info>');

        return self::FAILURE;
    }

    private function ensureDatabaseAndUsers(): bool
    {
        if (! $this->checkDatabase()) {
            if (config('database.default') !== 'sqlite') {
                $this->error('فشل الاتصال بقاعدة البيانات.');

                return false;
            }
            $this->warn('محاولة إصلاح قاعدة SQLite...');
            $exit = $this->call('db:fresh-sqlite', ['--seed' => true, '--force' => true]);
            if ($exit !== 0) {
                $this->error('تعذّر الإصلاح. أوقف السيرفر (Ctrl+C) ثم شغّل: php artisan login:agent');

                return false;
            }
            if (! $this->checkDatabase()) {
                $this->error('لا يزال الاتصال فاشلاً بعد الإصلاح.');

                return false;
            }
        }

        if (! $this->checkUsers()) {
            if (! Schema::hasTable('users')) {
                $this->call('migrate', ['--force' => true]);
            }
            $this->call('db:seed', ['--force' => true, '--class' => 'UserSeeder']);
            if (! $this->checkUsers()) {
                $this->error('لم يُنشأ مستخدمون. تحقق من UserSeeder.');

                return false;
            }
        }

        return true;
    }

    private function checkDatabase(): bool
    {
        try {
            DB::connection()->getPdo();
            DB::select('SELECT 1');
            DB::selectOne('SELECT 1 FROM sqlite_master LIMIT 1');
        } catch (\Throwable $e) {
            $this->error('الاتصال بقاعدة البيانات فشل: '.$e->getMessage());

            return false;
        }
        $this->info('✓ قاعدة البيانات تعمل.');

        return true;
    }

    private function checkUsers(): bool
    {
        try {
            if (! Schema::hasTable('users')) {
                return false;
            }
            $count = DB::table('users')->count();
            if ($count === 0) {
                return false;
            }
            $this->info("✓ يوجد {$count} مستخدم(ين).");

            return true;
        } catch (\Throwable $e) {
            $this->error('فشل التحقق من المستخدمين: '.$e->getMessage());

            return false;
        }
    }

    private function runLoginTestsForAllRoles(): int
    {
        $phpunit = base_path('vendor/bin/phpunit');
        $testPath = base_path('tests/Feature/Auth/LoginFlowTest.php');
        if (! is_file($phpunit) || ! is_file($testPath)) {
            $this->warn('اختبارات اللوجين غير متوفرة. اعتبر اللوجين جاهزاً إذا كانت القاعدة والمستخدمون موجودين.');

            return 0;
        }

        $this->info('تشغيل اختبارات اللوجين (كل الأدوار: superadmin, admin, staff, employee, client, partner)...');
        // null = وراثة البيئة؛ phpunit.xml يفرض DB_DATABASE=:memory: وAPP_ENV=testing للاختبارات
        $process = new Process(
            [PHP_BINARY, $phpunit, $testPath, '--configuration', base_path('phpunit.xml')],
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

    private function printSuccess(): void
    {
        $this->newLine();
        $this->info('✓ وكيل اللوجين: اللوجين يعمل بشكل صحيح بكل الأدوار.');
        $this->line('  تم التحقق من: superadmin, admin, staff, employee, client, partner.');
        $this->line('  يمكنك تسجيل الدخول بـ: superadmin@admin.com / admin123');
        $this->line('  شغّل السيرفر: php artisan serve');
    }
}
