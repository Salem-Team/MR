<?php

use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use Illuminate\Database\Migrations\Migration;

/** صلاحية «إنهاء العميل عند المرحلة الحالية»: للأدمن، ويمنحها لغيره من صفحة الأدوار. */
return new class extends Migration
{
    public function up(): void
    {
        PermissionRegistryService::syncDefinitionsToPermissions();
        PermissionRegistryService::forgetPermissionCaches();
        RbacCacheService::bumpVersion();
    }

    public function down(): void
    {
        // الصلاحية تبقى: قد تكون منحت يدوياً.
    }
};
