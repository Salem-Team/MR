<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use Illuminate\Database\Migrations\Migration;

/** دور مصمم 2D (مرحلة تصميم 2D) للتثبيتات القائمة؛ التثبيت الجديد يحصل عليه من RolesAndPermissionsSeeder. */
return new class extends Migration
{
    public function up(): void
    {
        PermissionRegistryService::syncDefinitionsToPermissions();

        $ids = Permission::query()->whereIn('slug', ['dashboard.view', 'notifications.view', 'clients.view'])->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }
        $role = Role::withTrashed()->firstOrCreate(['slug' => 'designer_2d'], [
            'name' => '2D Designer', 'name_ar' => 'مصمم 2D', 'is_system' => false, 'is_active' => true,
        ]);
        if ($role->wasRecentlyCreated) {
            $role->permissions()->attach($ids);
        }
        RbacCacheService::bumpVersion();
    }

    public function down(): void
    {
        // لا نحذف الدور: قد يكون مسنداً لمستخدمين.
    }
};
