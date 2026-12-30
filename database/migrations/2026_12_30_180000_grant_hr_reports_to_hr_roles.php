<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use Illuminate\Database\Migrations\Migration;

/** صفحة تقارير الموارد البشرية: تُمنح لمن يدير إعدادات الموارد البشرية أو يعتمد الرواتب، وللأدمن. */
return new class extends Migration
{
    public function up(): void
    {
        PermissionRegistryService::syncDefinitionsToPermissions();

        $id = Permission::withoutGlobalScopes()->where('slug', 'hr.reports.view')->value('id');
        Role::withoutGlobalScopes()
            ->where(fn ($q) => $q->where('slug', 'superadmin')
                ->orWhereHas('permissions', fn ($p) => $p->whereIn('slug', ['hr.settings.manage', 'hr.salaries.approve'])))
            ->get()->each(fn ($role) => $role->permissions()->syncWithoutDetaching([$id]));

        // الموظف العادي والشريك لا يطّلعون على حضور وإجازات زملائهم
        Role::withoutGlobalScopes()->whereIn('slug', ['staff', 'partner'])
            ->get()->each(fn ($role) => $role->permissions()->detach($id));

        PermissionRegistryService::forgetPermissionCaches();
        RbacCacheService::bumpVersion();
    }

    public function down(): void
    {
        // الصلاحية تبقى: قد تكون منحت يدوياً.
    }
};
