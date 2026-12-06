<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class ResetDemoUsersPasswords extends Command
{
    protected $signature = 'user:reset-demo-passwords';

    protected $description = 'إعادة ضبط كلمات مرور كل حسابات التجربة (كل الرولز) لحل مشكلة عدم تطابق الاعتماديات عند تسجيل الدخول';

    /** الحسابات التجريبية كما في UserSeeder: بريد => كلمة مرور */
    private const DEMO_ACCOUNTS = [
        'admin@demo.com' => 'admin',
        'superadmin@admin.com' => 'admin123',
        'staff@demo.com' => 'staff',
        'client@demo.com' => 'client',
        'employee@demo.com' => 'employee',
    ];

    public function handle(): int
    {
        $this->info('جاري إعادة ضبط كلمات مرور حسابات التجربة...');

        $fixed = 0;
        $missing = [];

        foreach (self::DEMO_ACCOUNTS as $email => $password) {
            $user = User::where('email', $email)->first();

            if (! $user) {
                $missing[] = $email;

                continue;
            }

            $user->password = Hash::make($password);
            $user->save();
            $this->line("  ✓ {$email}");
            $fixed++;
        }

        if ($fixed > 0) {
            $this->newLine();
            $this->info("تم تحديث كلمات المرور لـ {$fixed} حساب. يمكنك تسجيل الدخول الآن بأي من الحسابات أعلاه.");
        }

        if (! empty($missing)) {
            $this->newLine();
            $this->warn('الحسابات التالية غير موجودة في قاعدة البيانات: '.implode(', ', $missing));
            $this->line('شغّل: php artisan db:seed --class=UserSeeder');
        }

        return $fixed > 0 ? self::SUCCESS : self::FAILURE;
    }
}
