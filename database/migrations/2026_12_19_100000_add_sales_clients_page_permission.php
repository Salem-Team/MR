<?php

use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use Illuminate\Database\Migrations\Migration;

/** صلاحية صفحة «العملاء» للمبيعات: تُمنح يدوياً من صفحة الأدوار، ولا تخص باقي الأدوار. */
return new class extends Migration
{
    public function up(): void
    {
        PermissionRegistryService::syncDefinitionsToPermissions();
        RbacCacheService::bumpVersion();
    }

    public function down(): void {}
};
