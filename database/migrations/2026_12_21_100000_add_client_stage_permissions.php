<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\ClientWorkflowService;
use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use Illuminate\Database\Migrations\Migration;

/** صلاحيات كل مرحلة بإجراءاتها: كل دور كان يمسك المرحلة يأخذ إجراءاتها عدا تغيير المسؤول (كان للأدمن)، ومن يرى العملاء يرى المراحل ويضيف ملاحظة كما كان. */
return new class extends Migration
{
    /** مهندس المعاينة يكمل تصميم 2D عند غياب مصمم 2D (كما كان). */
    private const EXTRA_HOLDERS = ['design2d' => 'site_engineer'];

    private const ACTIONS = ['view', 'act', 'note', 'reassign', 'rewind'];

    public function up(): void
    {
        PermissionRegistryService::syncDefinitionsToPermissions();

        $ids = Permission::withoutGlobalScopes()->where('slug', 'like', 'clients.stage.%')->pluck('id', 'slug');
        $ids = $ids->all();

        foreach (Role::withoutGlobalScopes()->get() as $role) {
            $grant = [];
            $seesClients = $role->permissions()->where('permissions.slug', 'clients.view')->exists();
            foreach (ClientWorkflowService::STAGES as $key => $holder) {
                foreach (self::ACTIONS as $action) {
                    // «تغيير المسؤول» كان للأدمن فقط: لا يُمنح تلقائياً
                    if ((in_array($role->slug, [$holder, self::EXTRA_HOLDERS[$key] ?? null], true) && $action !== 'reassign') || (in_array($action, ['view', 'note'], true) && $seesClients)) {
                        isset($ids["clients.stage.$key.$action"]) && $grant[] = $ids["clients.stage.$key.$action"];
                    }
                }
            }
            $grant && $role->permissions()->syncWithoutDetaching($grant);
        }

        RbacCacheService::bumpVersion();
    }

    public function down(): void
    {
        // لا نسحب صلاحيات: قد تكون منحت يدوياً.
    }
};
