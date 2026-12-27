<?php

use App\Services\PermissionRegistryService;
use Illuminate\Database\Migrations\Migration;

// الأدمن يملكها تلقائياً؛ باقي الأدوار تُمنح من صفحة الأدوار
return new class extends Migration
{
    public function up(): void
    {
        PermissionRegistryService::syncDefinitionsToPermissions();
        PermissionRegistryService::forgetPermissionCaches();
    }
};
