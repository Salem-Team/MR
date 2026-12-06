<?php

namespace App\Console\Commands;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Console\Command;

class ClearAuthUserCache extends Command
{
    protected $signature = 'auth:clear-user-cache
                            {--user= : مسح كاش مستخدم معيّن (ID) فقط}';

    protected $description = 'مسح كاش بيانات المستخدمين (auth.user) لجميع المستخدمين حتى يظهر التحديث بعد إعادة تسجيل الدخول';

    public function handle(): int
    {
        $userId = $this->option('user');

        if ($userId !== null) {
            $userId = (int) $userId;
            HandleInertiaRequests::forgetAuthUserCache($userId);
            $this->info("تم مسح كاش المستخدم: {$userId}");

            return self::SUCCESS;
        }

        $ids = User::pluck('id');
        $count = $ids->count();

        foreach ($ids as $id) {
            HandleInertiaRequests::forgetAuthUserCache($id);
        }

        $this->info("تم مسح كاش بيانات المستخدمين لـ {$count} مستخدم.");
        $this->line('اطلب من المستخدمين تسجيل الخروج ثم الدخول مرة أخرى لرؤية التحديثات.');

        return self::SUCCESS;
    }
}
