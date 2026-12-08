<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\RbacCacheService;
use Illuminate\Database\Migrations\Migration;

/** يضيف دور المبيعات للتثبيتات القائمة؛ التثبيت الجديد يحصل عليه من RolesAndPermissionsSeeder. */
return new class extends Migration
{
    public function up(): void
    {
        $ids = Permission::query()->whereIn('slug', [
            'dashboard.view', 'notifications.view', 'clients.view', 'clients.edit',
        ])->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }

        $role = Role::withTrashed()->firstOrCreate(['slug' => 'sales'], [
            'name' => 'Sales',
            'name_ar' => 'مبيعات',
            'description' => 'Follows up assigned clients only.',
            'description_ar' => 'يتابع العملاء المسندين إليه فقط.',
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
