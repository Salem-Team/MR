<?php

use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** أعمدة المقايسة كما في ملف الإكسل (بيان فرعي، ملاحظات، أعمدة مخصصة) + صلاحيات إدارة الأعمدة وأقسام عرض 3D (لا تُمنح لأي دور). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_boq_items', function (Blueprint $table) {
            $table->string('sub_statement')->nullable()->after('group_name');
            $table->text('notes')->nullable();
            $table->json('extra')->nullable();
        });

        PermissionRegistryService::syncDefinitionsToPermissions();
        RbacCacheService::bumpVersion();
    }

    public function down(): void
    {
        Schema::table('client_boq_items', function (Blueprint $table) {
            $table->dropColumn(['sub_statement', 'notes', 'extra']);
        });
    }
};
