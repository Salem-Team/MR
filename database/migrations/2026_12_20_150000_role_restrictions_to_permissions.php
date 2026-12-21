<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use Illuminate\Database\Migrations\Migration;

/** القيود التي كانت مثبتة على أدوار في الكود صارت صلاحيات «قيد»: تُمنح هنا لمن كان مقيداً، وتُضبط بعدها من صفحة الأدوار. */
return new class extends Migration
{
    private const RESTRICTED = [
        'finance.figures.hidden' => ['moderator', 'sales', 'site_engineer', 'owner_secretary', 'designer_2d', 'designer_3d', 'technical_office'],
        'clients.own_only' => ['sales'],
        'clients.profile.hidden' => ['technical_office'],
    ];

    public function up(): void
    {
        PermissionRegistryService::syncDefinitionsToPermissions();

        $ids = Permission::withoutGlobalScopes()->whereIn('slug', array_keys(self::RESTRICTED))->pluck('id', 'slug');

        foreach (Role::withoutGlobalScopes()->get() as $role) {
            foreach (self::RESTRICTED as $slug => $roles) {
                if (isset($ids[$slug]) && in_array($role->slug, $roles, true)) {
                    $role->permissions()->syncWithoutDetaching([$ids[$slug]]);
                }
            }
        }

        RbacCacheService::bumpVersion();
    }

    public function down(): void
    {
        // لا نسحب صلاحيات: قد تكون منحت يدوياً.
    }
};
