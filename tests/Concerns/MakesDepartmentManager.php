<?php

namespace Tests\Concerns;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;

trait MakesDepartmentManager
{
    private function makeManager(User $user, string $department): User
    {
        $role = Role::firstOrCreate(['slug' => "boss_{$department}"], ['name' => $department, 'name_ar' => $department, 'is_active' => true]);
        $role->assignPermissions(Permission::whereIn('slug', ['clients.view', "workflow.manager.{$department}"])->pluck('id')->all());
        $user->assignRole($role->id);
        $user->clearPermissionSlugsCache();

        return $user;
    }
}
