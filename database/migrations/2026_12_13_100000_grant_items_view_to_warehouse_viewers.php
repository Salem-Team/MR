<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Permission;
use App\Services\PermissionRegistryService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** صفحات الأصناف صارت تتطلب warehouses.items.view؛ تُمنح لمن يملك عرض المخازن حتى لا يفقد أحد وصوله (idempotent). */
return new class extends Migration
{
    public function up(): void
    {
        PermissionRegistryService::syncDefinitionsToPermissions();

        $ids = Permission::withoutGlobalScopes()->where('module', 'warehouses')->pluck('id', 'slug');
        $oldId = $ids['warehouses.main.view'];
        $newId = $ids['warehouses.items.view'];

        $roleIds = DB::table('role_permission')->where('permission_id', $oldId)->pluck('role_id');
        Permission::withoutGlobalScopes()->findOrFail($newId)->roles()->syncWithoutDetaching($roleIds->all());

        // المنح والمنع الفردي يُنسخان معاً
        foreach (DB::table('user_permission_overrides')->where('permission_id', $oldId)->get() as $o) {
            $row = (array) $o;
            unset($row['id']);
            DB::table('user_permission_overrides')->insertOrIgnore(['permission_id' => $newId] + $row);
        }

        PermissionRegistryService::forgetPermissionCaches();
        HandleInertiaRequests::forgetAllAuthUserCaches();
    }

    public function down(): void
    {
        // لا نسحب صلاحيات: قد تكون منحت يدوياً.
    }
};
