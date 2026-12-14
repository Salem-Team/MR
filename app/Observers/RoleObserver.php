<?php

namespace App\Observers;

use App\Models\Role;
use App\Services\JobTitleSync;

class RoleObserver
{
    public function created(Role $role): void
    {
        if (JobTitleSync::isJobRole($role) && JobTitleSync::ready()) {
            JobTitleSync::linkRole($role);
        }
    }

    public function updated(Role $role): void
    {
        if (! $role->wasChanged(['name', 'name_ar']) || ! JobTitleSync::isJobRole($role) || ! JobTitleSync::ready()) {
            return;
        }
        $designation = $role->designation;
        if ($designation) {
            $designation->forceFill($role->only('name', 'name_ar'))->saveQuietly();
            JobTitleSync::forgetList($designation);
        }
    }

    public function deleted(Role $role): void
    {
        $designation = JobTitleSync::ready() ? $role->designation : null;
        if ($designation) {
            $designation->forceFill(['role_id' => null])->saveQuietly();
            $designation->deleteQuietly();
            JobTitleSync::forgetList($designation);
        }
    }
}
