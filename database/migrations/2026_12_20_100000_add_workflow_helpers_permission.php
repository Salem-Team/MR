<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        PermissionRegistryService::syncDefinitionsToPermissions();

        // تُمنح لباقي الأدوار من صفحة الأدوار
        $id = Permission::withoutGlobalScopes()->where('slug', 'workflow.helpers.act')->value('id');
        Role::withoutGlobalScopes()->whereIn('slug', ['superadmin', 'admin'])
            ->get()->each(fn ($role) => $role->permissions()->syncWithoutDetaching([$id]));

        PermissionRegistryService::forgetPermissionCaches();
    }
};
