<?php

use App\Services\PermissionRegistryService;
use Illuminate\Database\Migrations\Migration;

/**
 * يضيف صلاحيات الخرائط الزمنية المستقلة (work.roadmap.*) ويمنحها للسوبر أدمن.
 * يُشغَّل بشكل آمن عند Rollback دون حذف بيانات (نحتفظ بالصلاحيات لتجنب كسر pivot).
 */
return new class extends Migration
{
    public function up(): void
    {
        try {
            // 1. Sync all registry definitions (adds new work.roadmap.* rows if missing)
            $slugToPermission = PermissionRegistryService::syncDefinitionsToPermissions();

            // 2. Grant superadmin every active permission in the DB (includes new roadmap perms)
            PermissionRegistryService::grantSuperAdminAllActivePermissions();

            // 3. Flush RBAC caches so next request picks up the new permissions
            PermissionRegistryService::forgetPermissionCaches();
        } catch (\Throwable $e) {
            // Log but do not fail the migration — app functions without this sync
            \Illuminate\Support\Facades\Log::warning('sync_roadmap_permissions migration: '.$e->getMessage());
        }
    }

    public function down(): void
    {
        // Permissions are not deleted on rollback to avoid breaking role_permission pivot rows.
        // Run `php artisan permissions:sync` after rollback if needed.
    }
};
