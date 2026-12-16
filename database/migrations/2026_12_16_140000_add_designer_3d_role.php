<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use Illuminate\Database\Migrations\Migration;

/** دور مصمم 3D (مرحلة تصميم 3D) للتثبيتات القائمة؛ التثبيت الجديد يحصل عليه من RolesAndPermissionsSeeder. */
return new class extends Migration
{
    public function up(): void
    {
        PermissionRegistryService::syncDefinitionsToPermissions();

        $ids = Permission::query()->whereIn('slug', ['dashboard.view', 'notifications.view', 'clients.view'])->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }
        $role = Role::withTrashed()->firstOrCreate(['slug' => 'designer_3d'], [
            'name' => '3D Designer', 'name_ar' => 'مصمم 3D', 'is_system' => false, 'is_active' => true,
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
