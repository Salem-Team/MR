<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use Illuminate\Database\Migrations\Migration;

/** فصل «عميل محتمل» (leads.view) عن «العملاء» (clients.view)، وتُضبط بعدها من صفحة الأدوار. */
return new class extends Migration
{
    public function up(): void
    {
        PermissionRegistryService::syncDefinitionsToPermissions();

        $ids = Permission::withoutGlobalScopes()
            ->whereIn('slug', ['leads.view', 'clients.view', 'clients.potential.view', 'clients.list.view'])
            ->pluck('id', 'slug');

        foreach (Role::withoutGlobalScopes()->with('permissions:id')->get() as $role) {
            $has = fn (string $slug) => isset($ids[$slug]) && $role->permissions->contains('id', $ids[$slug]);

            if ($has('clients.potential.view')) {
                $role->permissions()->syncWithoutDetaching([$ids['leads.view']]);
            }
            // المبيعات كانت ترى «العملاء» بـ list.view فقط؛ clients.view الآن هي صلاحية الصفحة.
            if ($role->slug === 'sales' && ! $has('clients.list.view') && $has('clients.view')) {
                $role->permissions()->syncWithoutDetaching([$ids['leads.view']]);
                $role->permissions()->detach($ids['clients.view']);
            }
        }

        Permission::withoutGlobalScopes()->whereIn('slug', ['clients.potential.view', 'clients.list.view'])
            ->get()->each(function (Permission $old) {
                $old->roles()->detach();
                $old->delete();
            });

        RbacCacheService::bumpVersion();
    }

    public function down(): void
    {
        // لا نسحب صلاحيات: قد تكون منحت يدوياً.
    }
};
