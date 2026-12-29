<?php

use App\Services\PermissionRegistryService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// قسم المرحلة المضافة + صلاحيتا مديري الأقسام (تُمنحان من صفحة الأدوار، لا دور افتراضياً)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workflow_stages', fn (Blueprint $table) => $table->string('department', 40)->nullable());
        PermissionRegistryService::syncDefinitionsToPermissions();
        PermissionRegistryService::forgetPermissionCaches();
    }

    public function down(): void
    {
        Schema::table('workflow_stages', fn (Blueprint $table) => $table->dropColumn('department'));
    }
};
