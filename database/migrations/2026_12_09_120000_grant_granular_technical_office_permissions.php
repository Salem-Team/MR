<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use Illuminate\Database\Migrations\Migration;

/** يمنح صلاحيات المكتب الفني التفصيلية لكل دور يملك workflow.materials.manage (idempotent). */
return new class extends Migration
{
    public const NEW = ['materials.view', 'materials.add', 'materials.export', 'materials.import', 'materials.complete'];

    public function up(): void
    {
        PermissionRegistryService::syncDefinitionsToPermissions();

        $ids = Permission::withoutGlobalScopes()->whereIn('slug', array_map(fn ($s) => "workflow.{$s}", self::NEW))->pluck('id');
        $manage = Permission::withoutGlobalScopes()->where('slug', 'workflow.materials.manage')->value('id');
        if ($ids->isEmpty() || ! $manage) {
            return;
        }

        Role::withoutGlobalScopes()->whereHas('permissions', fn ($q) => $q->where('permissions.id', $manage))
            ->get()->each(fn ($role) => $role->permissions()->syncWithoutDetaching($ids));

        RbacCacheService::bumpVersion();
    }

    public function down(): void
    {
        // لا نسحب صلاحيات: قد تكون منحت يدوياً.
    }
};
