<?php

use App\Models\CrmOption;
use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Migrations\Migration;

/** يضيف قوائم أنواع/حالات الوحدات (الافتراضية) ويمنح صلاحية إدارتها لمن يملك إدارة مراحل العملاء. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('tenants')->pluck('id')->all() ?: [null] as $tenantId) {
            foreach (CrmOption::UNIT_TYPES as $type) {
                CrmOption::restoreDefaults($type, $tenantId);
            }
        }

        PermissionRegistryService::syncDefinitionsToPermissions();
        $new = Permission::withoutGlobalScopes()->where('slug', 'clients.manage_unit_options')->value('id');
        $old = Permission::withoutGlobalScopes()->where('slug', 'clients.manage_lead_statuses')->value('id');
        if ($new && $old) {
            Role::withoutGlobalScopes()->whereHas('permissions', fn ($q) => $q->where('permissions.id', $old))
                ->get()->each(fn ($role) => $role->permissions()->syncWithoutDetaching([$new]));
            RbacCacheService::bumpVersion();
        }
    }

    public function down(): void
    {
        DB::table('crm_options')->whereIn('type', CrmOption::UNIT_TYPES)->delete();
    }
};
