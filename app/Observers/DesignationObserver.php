<?php

namespace App\Observers;

use App\Models\Designation;
use App\Services\JobTitleSync;
use App\Services\RbacCacheService;

class DesignationObserver
{
    public function created(Designation $designation): void
    {
        if (JobTitleSync::ready() && ! $designation->role_id) {
            JobTitleSync::linkDesignation($designation);
        }
    }

    public function updated(Designation $designation): void
    {
        if ($designation->wasChanged(['name', 'name_ar']) && JobTitleSync::isJobRole($designation->role)) {
            $designation->role->forceFill($designation->only('name', 'name_ar'))->saveQuietly();
        }
    }

    public function deleted(Designation $designation): void
    {
        $role = $designation->role_id ? $designation->role : null;
        if (! JobTitleSync::isJobRole($role)) {
            return;
        }
        $designation->forceFill(['role_id' => null])->saveQuietly();
        $role->permissions()->detach();
        $role->deleteQuietly();
        RbacCacheService::bumpVersion();
    }
}
