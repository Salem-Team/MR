<?php

namespace App\Http\Controllers\Concerns;

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * تعديل تعريفات الأدوار/الصلاحيات ومصفوفة الربط — للمدير العام فقط (وليس «تعيين دور لمستخدم»).
 */
trait AuthorizesRbacDefinitionChanges
{
    protected function authorizeRbacDefinitionsMutation(?Authenticatable $user): void
    {
        if (! $user instanceof User || ! $user->isSuperAdmin()) {
            abort(403, 'تعديل تعريفات الأدوار والصلاحيات متاح للمدير العام فقط.');
        }
    }
}
