<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use Illuminate\Database\Migrations\Migration;

/** قائمة «عميل محتمل»: للإدارة والمبيعات والمودريتور، وتُضبط بعدها من صفحة الأدوار. */
return new class extends Migration
{
    public function up(): void
    {
        PermissionRegistryService::syncDefinitionsToPermissions();

        $potential = Permission::withoutGlobalScopes()->where('slug', 'clients.potential.view')->value('id');
        if (! $potential) {
            return;
        }

        Role::withoutGlobalScopes()
            ->whereIn('slug', ['superadmin', 'admin', 'manager', 'branch_manager', 'sales', 'moderator'])
            ->get()->each(fn ($role) => $role->permissions()->syncWithoutDetaching([$potential]));

        RbacCacheService::bumpVersion();
    }

    public function down(): void
    {
        // لا نسحب صلاحيات: قد تكون منحت يدوياً.
    }
};
