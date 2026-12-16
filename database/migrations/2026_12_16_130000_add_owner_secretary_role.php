<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use Illuminate\Database\Migrations\Migration;

/** دور سكرتيرة المالك (مرحلة اجتماع المالك) للتثبيتات القائمة؛ التثبيت الجديد يحصل عليه من RolesAndPermissionsSeeder. */
return new class extends Migration
{
    public function up(): void
    {
        PermissionRegistryService::syncDefinitionsToPermissions();

        $ids = Permission::query()->whereIn('slug', ['dashboard.view', 'notifications.view', 'clients.view'])->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }
        $role = Role::withTrashed()->firstOrCreate(['slug' => 'owner_secretary'], [
            'name' => 'Owner Secretary', 'name_ar' => 'سكرتيرة المالك', 'is_system' => false, 'is_active' => true,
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
