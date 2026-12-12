<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Permission;
use App\Services\PermissionRegistryService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** صلاحيات الموردين/أوامر التوريد/تقارير المخزون؛ تُمنح لمن يملك صلاحية المخازن المكافئة (idempotent). */
return new class extends Migration
{
    private const MAP = [
        'main.view' => ['suppliers.view', 'supply_orders.view', 'reports.view', 'reports.export', 'movements.view', 'transfers.view', 'damage.view'],
        'main.create' => ['suppliers.create'],
        'main.edit' => ['suppliers.edit', 'supply_orders.edit'],
        'main.delete' => ['suppliers.delete', 'supply_orders.delete'],
    ];

    public function up(): void
    {
        PermissionRegistryService::syncDefinitionsToPermissions();

        $ids = Permission::withoutGlobalScopes()->where('module', 'warehouses')->pluck('id', 'slug');
        $superadmin = DB::table('roles')->where('slug', 'superadmin')->value('id');

        foreach (self::MAP as $old => $new) {
            $oldId = $ids["warehouses.{$old}"] ?? null;
            if (! $oldId) {
                continue;
            }
            $roleIds = DB::table('role_permission')->where('permission_id', $oldId)->pluck('role_id')
                ->push($superadmin)->filter()->unique();
            $overrides = DB::table('user_permission_overrides')->where('permission_id', $oldId)->get();

            foreach ($new as $slug) {
                $newId = $ids["warehouses.{$slug}"];
                Permission::withoutGlobalScopes()->findOrFail($newId)->roles()->syncWithoutDetaching($roleIds->all());

                // المنح والمنع يُنسخان معاً حتى لا يكسب مستخدم ممنوع ولا يفقد مستخدم ممنوح
                foreach ($overrides as $o) {
                    $row = (array) $o;
                    unset($row['id']);
                    DB::table('user_permission_overrides')->insertOrIgnore(['permission_id' => $newId] + $row);
                }
            }
        }

        PermissionRegistryService::forgetPermissionCaches();
        HandleInertiaRequests::forgetAllAuthUserCaches();
    }

    public function down(): void
    {
        // لا نسحب صلاحيات: قد تكون منحت يدوياً.
    }
};
