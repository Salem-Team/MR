<?php

namespace App\Http\Traits;

use Illuminate\Http\Request;

/**
 * Trait for CRUD controllers to standardize permission-based "can" payload for Inertia.
 * Ensures backend is the source of truth; Super Admin is handled in User::canCrud.
 *
 * @see docs/RBAC_ROOT_CAUSE_AND_ARCHITECTURE.md دليل المطور: إضافة صلاحيات CRUD لصفحة جديدة
 */
trait AuthorizesCrud
{
    /**
     * Return can.create, can.edit, can.delete for the given permission slugs.
     * Use in index() and pass to Inertia as 'can' => $this->crudCan($request, ...).
     *
     * @param  array{create?: string, edit?: string, delete?: string}  $slugs  e.g. ['create' => 'clients.create', 'edit' => 'clients.edit', 'delete' => 'clients.delete']
     * @return array{create: bool, edit: bool, delete: bool}
     */
    protected function crudCan(Request $request, array $slugs): array
    {
        $user = $request->user();
        if (! $user) {
            return ['create' => false, 'edit' => false, 'delete' => false];
        }

        return $user->canCrud($slugs);
    }
}
