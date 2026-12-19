<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** دمج المراحل، وصلاحيات إدارتها: للسوبر أدمن والأدمن، وتُضبط بعدها من صفحة الأدوار. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workflow_stages', fn (Blueprint $t) => $t->string('merged_into', 20)->nullable());

        PermissionRegistryService::syncDefinitionsToPermissions();

        $ids = Permission::withoutGlobalScopes()->where('slug', 'like', 'clients.stages.%')->pluck('id')->all();
        Role::withoutGlobalScopes()->whereIn('slug', ['superadmin', 'admin'])
            ->get()->each(fn ($role) => $role->permissions()->syncWithoutDetaching($ids));

        PermissionRegistryService::forgetPermissionCaches();
    }

    public function down(): void
    {
        // لا نسحب صلاحيات: قد تكون منحت يدوياً.
        Schema::table('workflow_stages', fn (Blueprint $t) => $t->dropColumn('merged_into'));
    }
};
