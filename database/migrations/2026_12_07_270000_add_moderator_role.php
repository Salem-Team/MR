<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\RbacCacheService;
use Illuminate\Database\Migrations\Migration;

/**
 * يضيف دور المشرف للتثبيتات القائمة دون تشغيل RolesAndPermissionsSeeder (يعيد ضبط صلاحيات كل الأدوار).
 * التثبيت الجديد (بلا صلاحيات بعد) يحصل على الدور من الـ seeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = Permission::query()->whereIn('slug', [
            'dashboard.view', 'notifications.view', 'clients.view', 'clients.create', 'clients.edit',
        ])->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }

        $role = Role::withTrashed()->firstOrCreate(['slug' => 'moderator'], [
            'name' => 'Moderator',
            'name_ar' => 'مشرف العملاء المحتملين',
            'description' => 'Receives and qualifies leads only.',
            'description_ar' => 'يستقبل العملاء المحتملين ويؤهلهم فقط.',
            'is_system' => false,
            'is_active' => true,
        ]);
        if ($role->wasRecentlyCreated) {
            $role->permissions()->attach($ids);
            RbacCacheService::bumpVersion();
        }
    }

    public function down(): void
    {
        // لا نحذف الدور: قد يكون مسنداً لمستخدمين.
    }
};
