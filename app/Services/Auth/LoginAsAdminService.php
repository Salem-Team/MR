<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class LoginAsAdminService
{
    /**
     * البريد وكلمة المرور الافتراضية للأدمن (مطابقة السيدر)
     */
    public const ADMIN_EMAIL = 'superadmin@admin.com';

    public const ADMIN_PASSWORD = 'admin123';

    /**
     * إيجاد مستخدم أدمن (superadmin أو admin) للاستخدام في تسجيل الدخول أو الاختبارات.
     */
    public function findAdminUser(?string $email = null): ?User
    {
        if ($email) {
            $user = User::where('email', $email)->first();

            return $user && $this->isAdminRole($user->role) ? $user : null;
        }

        return User::whereIn('role', ['superadmin', 'admin'])
            ->where('status', 'active')
            ->orderByRaw("CASE role WHEN 'superadmin' THEN 0 WHEN 'admin' THEN 1 ELSE 2 END")
            ->first();
    }

    /**
     * التحقق من أن بيانات الأدمن الافتراضية صحيحة (للفحص والاختبار).
     */
    public function validateDefaultAdminCredentials(): bool
    {
        $user = User::where('email', self::ADMIN_EMAIL)->first();

        return $user && Hash::check(self::ADMIN_PASSWORD, $user->password);
    }

    /**
     * تسجيل الدخول كمستخدم (للاستخدام في الطلبات ذات الجلسة، مثلاً عند فتح رابط موقع).
     */
    public function loginAs(User $user, bool $remember = false): void
    {
        Auth::guard('web')->login($user, $remember);
    }

    /**
     * تسجيل الدخول بأدمن: يبحث عن أدمن ثم يسجل الدخول به.
     * يُستخدم من خلال روابط موقع (مثلاً رابط موقع موقّع) وليس من CLI.
     */
    public function loginAsAdmin(?string $email = null, bool $remember = false): ?User
    {
        $user = $this->findAdminUser($email);

        if (! $user) {
            return null;
        }

        if ($user->status !== 'active') {
            return null;
        }

        $this->loginAs($user, $remember);

        return $user;
    }

    private function isAdminRole(string $role): bool
    {
        return in_array($role, ['superadmin', 'admin'], true);
    }
}
