<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use Illuminate\Database\Migrations\Migration;

/** دور الموظف العادي يرى راتبه فقط: تُسحب منه صلاحيات رواتب الغير في القواعد القائمة. */
return new class extends Migration
{
    public function up(): void
    {
        $ids = Permission::withoutGlobalScopes()
            ->whereIn('slug', ['hr.salaries.view_all', 'hr.salaries.create', 'hr.salaries.edit', 'hr.salaries.approve'])
            ->pluck('id');

        foreach (Role::withoutGlobalScopes()->where('slug', 'staff')->get() as $role) {
            $role->permissions()->detach($ids);
        }

        PermissionRegistryService::forgetPermissionCaches();
    }

    public function down(): void
    {
        // لا نعيد الصلاحيات: منحها كان خطأ.
    }
};
