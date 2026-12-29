<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use Illuminate\Database\Migrations\Migration;

/** اعتماد ساعات المشاريع يوزع الراتب على مراكز التكلفة: يأخذه من يعتمد الرواتب، والمدير المباشر بلا صلاحية. */
return new class extends Migration
{
    public function up(): void
    {
        PermissionRegistryService::syncDefinitionsToPermissions();

        $id = Permission::withoutGlobalScopes()->where('slug', 'work.timesheets.approve')->value('id');
        Role::withoutGlobalScopes()
            ->where(fn ($q) => $q->where('slug', 'superadmin')
                ->orWhereHas('permissions', fn ($p) => $p->where('slug', 'hr.salaries.approve')))
            ->get()->each(fn ($role) => $role->permissions()->syncWithoutDetaching([$id]));

        PermissionRegistryService::forgetPermissionCaches();
    }

    public function down(): void
    {
        // تعريف الصلاحية في config؛ لا شيء يُرجع
    }
};
