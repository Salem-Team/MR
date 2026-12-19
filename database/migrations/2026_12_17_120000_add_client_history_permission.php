<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use Illuminate\Database\Migrations\Migration;

/** سجل العميل كان متاحاً لكل من يرى العميل؛ نمنحه لنفس الأدوار ثم يُسحب من صفحة الأدوار عند الحاجة. */
return new class extends Migration
{
    public function up(): void
    {
        PermissionRegistryService::syncDefinitionsToPermissions();

        $history = Permission::withoutGlobalScopes()->where('slug', 'clients.history.view')->value('id');
        $view = Permission::withoutGlobalScopes()->where('slug', 'clients.view')->value('id');
        if (! $history || ! $view) {
            return;
        }

        Role::withoutGlobalScopes()->where('slug', '!=', 'client')
            ->whereHas('permissions', fn ($q) => $q->where('permissions.id', $view))
            ->get()->each(fn ($role) => $role->permissions()->syncWithoutDetaching([$history]));

        RbacCacheService::bumpVersion();
    }

    public function down(): void
    {
        // لا نسحب صلاحيات: قد تكون منحت يدوياً.
    }
};
