<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\WorkflowStage;
use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** مرحلة «المقايسة» صارت «حصر الكمية» (نفس المفتاح materials) وبعدها «التسعير» للحسابات. */
return new class extends Migration
{
    public function up(): void
    {
        $this->renameLabel('المقايسة', 'حصر الكمية');
        WorkflowStage::query()->where('key', 'materials')->where('name', 'المقايسة')->update(['name' => 'حصر الكمية']);

        // المستأجرون ذوو المراحل المخصصة: الباقون يأخذون الترتيب من الكود
        foreach (WorkflowStage::query()->where('key', 'materials')->get() as $materials) {
            $siblings = fn () => WorkflowStage::query()->where('tenant_id', $materials->tenant_id);
            if ($siblings()->where('key', 'boq_pricing')->exists()) {
                continue;
            }
            $siblings()->where('position', '>', $materials->position)->increment('position');
            WorkflowStage::create(['tenant_id' => $materials->tenant_id, 'key' => 'boq_pricing', 'name' => 'التسعير', 'role' => 'accountant', 'position' => $materials->position + 1]);
            WorkflowStage::forgetCache((int) $materials->tenant_id);
        }

        PermissionRegistryService::syncDefinitionsToPermissions();
        $ids = Permission::withoutGlobalScopes()->where(fn ($q) => $q->where('slug', 'like', 'clients.stage.%')->orWhereIn('slug', ['clients.boq.view', 'clients.boq.edit']))
            ->pluck('id', 'slug')->all();

        // من له إجراء على مرحلة العرض يأخذ نظيره على التسعير، والمحاسب يفتح المقايسة ويسعّرها
        foreach (Role::withoutGlobalScopes()->get() as $role) {
            $slugs = $role->permissions()->where('permissions.slug', 'like', 'clients.stage.offer.%')->pluck('permissions.slug')
                ->map(fn (string $s) => str_replace('.offer.', '.boq_pricing.', $s))->all();
            if ($role->slug === 'accountant') {
                $slugs = [...$slugs, 'clients.boq.view', 'clients.boq.edit'];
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
        $this->renameLabel('حصر الكمية', 'المقايسة');
    }

    /** اسم المرحلة مخزن كنوع ملف وداخل وصف النشاط. */
    private function renameLabel(string $from, string $to): void
    {
        DB::table('client_documents')->where('file_type', $from)->update(['file_type' => $to]);
        DB::table('client_activities')->where('description', 'like', "%«{$from}»%")
            ->update(['description' => DB::raw('REPLACE(description, '.DB::getPdo()->quote("«{$from}»").', '.DB::getPdo()->quote("«{$to}»").')')]);
    }
};
