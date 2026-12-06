<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class ResetSuperAdminPassword extends Command
{
    protected $signature = 'user:reset-superadmin-password
                            {--email=superadmin@admin.com : البريد الإلكتروني}
                            {--password=admin123 : كلمة المرور الجديدة}';

    protected $description = 'إعادة تعيين كلمة مرور حساب واحد. لجميع الحسابات التجريبية استخدم: php artisan user:reset-demo-passwords';

    public function handle(): int
    {
        $email = $this->option('email');
        $password = $this->option('password');

        $user = User::where('email', $email)->first();

        if (! $user) {
            $this->error("المستخدم غير موجود: {$email}. شغّل: php artisan db:seed --class=UserSeeder");

            return self::FAILURE;
        }

        $user->password = Hash::make($password);
        $user->save();

        $this->info("تم تحديث كلمة المرور بنجاح لـ: {$email}");
        $this->line('يمكنك تسجيل الدخول الآن بالبريد وكلمة المرور الجديدة.');

        return self::SUCCESS;
    }
}
