<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('budgets', function (Blueprint $table) {
            $table->string('status', 20)->default('draft');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
        });

        PermissionRegistryService::syncDefinitionsToPermissions();

        // من يعتمد المصروفات يعتمد الموازنات
        $id = Permission::withoutGlobalScopes()->where('slug', 'finance.budgets.approve')->value('id');
        Role::withoutGlobalScopes()
            ->where(fn ($q) => $q->where('slug', 'superadmin')
                ->orWhereHas('permissions', fn ($p) => $p->where('slug', 'finance.expenses.approve')))
            ->get()->each(fn ($role) => $role->permissions()->syncWithoutDetaching([$id]));

        PermissionRegistryService::forgetPermissionCaches();
    }

    public function down(): void
    {
        Schema::table('budgets', function (Blueprint $table) {
            $table->dropColumn(['status', 'approved_by', 'approved_at']);
        });
    }
};
