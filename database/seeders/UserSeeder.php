<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class UserSeeder extends Seeder
{
    /**
     * الإنتاج: سوبر أدمن فقط. محلي/اختبار/Staging: حسابات demo للدخول واختبار الأدوار.
     * SiteContentSeeder: محتوى الواجهة العامة عند الحاجة.
     */
    public function run(): void
    {
        $tenantAttrs = Schema::hasColumn('users', 'tenant_id') ? ['tenant_id' => 1] : [];

        User::updateOrCreate(
            ['email' => 'superadmin@admin.com'],
            array_merge([
                'name' => 'مدير عام المكتب',
                'first_name' => 'مدير عام',
                'last_name' => 'المكتب',
                'password' => Hash::make('admin123'),
                'role' => 'superadmin',
                'status' => 'active',
                'email_verified_at' => now(),
            ], $tenantAttrs)
        );

        if ($this->shouldSeedDemoAccounts()) {
            User::updateOrCreate(
                ['email' => 'admin@demo.com'],
                array_merge([
                    'name' => 'مدير النظام',
                    'first_name' => 'مدير النظام',
                    'last_name' => 'Default Company',
                    'password' => Hash::make('admin'),
                    'role' => 'admin',
                    'status' => 'active',
                    'email_verified_at' => now(),
                ], $tenantAttrs)
            );

            User::updateOrCreate(
                ['email' => 'client@demo.com'],
                array_merge([
                    'name' => 'شركة العميل للمراجعة',
                    'first_name' => 'شركة العميل',
                    'last_name' => 'للمراجعة',
                    'password' => Hash::make('client'),
                    'role' => 'client',
                    'status' => 'active',
                    'email_verified_at' => now(),
                ], $tenantAttrs)
            );

            User::updateOrCreate(
                ['email' => 'staff@demo.com'],
                array_merge([
                    'name' => 'محاسب أول - فريق المراجعة',
                    'first_name' => 'محاسب أول',
                    'last_name' => 'فريق المراجعة',
                    'password' => Hash::make('staff'),
                    'role' => 'staff',
                    'status' => 'active',
                    'email_verified_at' => now(),
                ], $tenantAttrs)
            );

            User::updateOrCreate(
                ['email' => 'employee@demo.com'],
                array_merge([
                    'name' => 'محاسب - قسم المحاسبة',
                    'first_name' => 'محاسب',
                    'last_name' => 'قسم المحاسبة',
                    'password' => Hash::make('employee'),
                    'role' => 'employee',
                    'status' => 'active',
                    'email_verified_at' => now(),
                ], $tenantAttrs)
            );

            User::updateOrCreate(
                ['email' => 'moderator@demo.com'],
                array_merge([
                    'name' => 'مشرف تجريبي',
                    'password' => Hash::make('moderator'),
                    'role' => 'moderator',
                    'status' => 'active',
                    'email_verified_at' => now(),
                ], $tenantAttrs)
            );

            foreach (['sales' => ['qa.sales@demo.com', 'sales', 'مبيعات تجريبي'], 'technical_office' => ['qa.tech@demo.com', 'tech-office', 'مكتب فني تجريبي'], 'site_engineer' => ['qa.engineer@demo.com', 'engineer', 'مهندس معاينة تجريبي'], 'owner_secretary' => ['qa.secretary@demo.com', 'secretary', 'سكرتيرة المالك التجريبية'], 'designer_2d' => ['qa.designer2d@demo.com', 'designer-2d', 'مصمم 2D تجريبي'], 'designer_3d' => ['qa.designer3d@demo.com', 'designer-3d', 'مصمم 3D تجريبي'], 'accountant' => ['qa.finance@demo.com', 'finance', 'مالية تجريبي']] as $role => [$email, $password, $name]) {
                User::updateOrCreate(['email' => $email], array_merge([
                    'name' => $name, 'password' => Hash::make($password), 'role' => $role, 'status' => 'active', 'email_verified_at' => now(),
                ], $tenantAttrs));
            }

            User::updateOrCreate(
                ['email' => 'partner@demo.com'],
                array_merge([
                    'name' => 'شريك المكتب المحاسبي',
                    'first_name' => 'شريك المكتب',
                    'last_name' => 'المحاسبي',
                    'password' => Hash::make('partner'),
                    'role' => 'partner',
                    'status' => 'active',
                    'email_verified_at' => now(),
                ], $tenantAttrs)
            );
        }

        // محتوى الواجهة العامة — بعد بذور المستخدمين (نفس تشغيل db:seed --class=UserSeeder)
        $this->call(SiteContentSeeder::class);
    }

    /**
     * حسابات تجريبية: أي بيئة غير الإنتاج (محلي، اختبار، staging، إلخ).
     */
    private function shouldSeedDemoAccounts(): bool
    {
        return ! app()->environment('production');
    }
}
