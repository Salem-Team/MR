<?php

use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use Illuminate\Database\Migrations\Migration;

/** صلاحية التسجيل في فترة مغلقة: لا تُمنح لأي دور (السوبر أدمن والأدمن يملكانها أصلاً بواجهتهما الكاملة، والباقي من صفحة الأدوار). */
return new class extends Migration
{
    public function up(): void
    {
        PermissionRegistryService::syncDefinitionsToPermissions();
        RbacCacheService::bumpVersion();
    }

    public function down(): void {}
};
