<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\WorkflowStage;
use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use Illuminate\Database\Migrations\Migration;

/** مرحلة «شوب دروينج» الأساسية بعد تصميم 3D. */
return new class extends Migration
{
    public function up(): void
    {
        // المستأجرون ذوو المراحل المخصصة: الباقون يأخذون الترتيب من الكود
        foreach (WorkflowStage::query()->where('key', 'design3d')->get() as $design) {
            $siblings = fn () => WorkflowStage::query()->where('tenant_id', $design->tenant_id);
            // من أضافها بنفسه من «إدارة المراحل» لا تتكرر عنده
            if ($siblings()->where(fn ($q) => $q->where('key', 'shop_drawing')->orWhere(fn ($q) => $q->whereNull('client_id')->where('active', true)->where('name', 'like', 'شوب%')))->exists()) {
                continue;
            }
            $siblings()->where('position', '>', $design->position)->increment('position');
            WorkflowStage::create(['tenant_id' => $design->tenant_id, 'key' => 'shop_drawing', 'name' => 'شوب دروينج', 'role' => 'technical_office', 'position' => $design->position + 1]);
            WorkflowStage::forgetCache((int) $design->tenant_id);
        }

        PermissionRegistryService::syncDefinitionsToPermissions();
        $ids = Permission::withoutGlobalScopes()->where('slug', 'like', 'clients.stage.shop_drawing.%')->pluck('id', 'slug')->all();

        // من له إجراء على تصميم 3D يأخذ نظيره، وموظف المكتب الفني يستلم المرحلة
        foreach (Role::withoutGlobalScopes()->get() as $role) {
            $slugs = $role->permissions()->where('permissions.slug', 'like', 'clients.stage.design3d.%')->pluck('permissions.slug')
                ->map(fn (string $s) => str_replace('.design3d.', '.shop_drawing.', $s))->all();
            if ($role->slug === 'technical_office') {
                $slugs = [...$slugs, ...array_map(fn (string $a) => "clients.stage.shop_drawing.$a", ['view', 'act', 'note'])];
            }
            $grant = array_values(array_intersect_key($ids, array_flip($slugs)));
            $grant && $role->permissions()->syncWithoutDetaching($grant);
        }

        PermissionRegistryService::forgetPermissionCaches();
        RbacCacheService::bumpVersion();
    }

    public function down(): void
    {
        // المرحلة والصلاحيات تبقى: قد يكون عليها عملاء أو منحت يدوياً.
    }
};
