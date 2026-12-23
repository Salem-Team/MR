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
        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->string('type', 20);
            $table->unsignedSmallInteger('year')->index();
            $table->unsignedTinyInteger('quarter')->nullable(); // فارغ = موازنة سنوية
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('account_id')->nullable();
            $table->decimal('amount', 15, 2);
            $table->text('variance_reason')->nullable();
            $table->timestamps();
        });

        PermissionRegistryService::syncDefinitionsToPermissions();

        // كل دور معه صلاحية على دليل الحسابات يأخذ نظيرتها على الموازنات
        foreach (['view', 'create', 'edit', 'delete'] as $action) {
            $id = Permission::withoutGlobalScopes()->where('slug', "finance.budgets.{$action}")->value('id');
            Role::withoutGlobalScopes()
                ->where(fn ($q) => $q->where('slug', 'superadmin')
                    ->orWhereHas('permissions', fn ($p) => $p->where('slug', "finance.chart_of_accounts.{$action}")))
                ->get()->each(fn ($role) => $role->permissions()->syncWithoutDetaching([$id]));
        }

        PermissionRegistryService::forgetPermissionCaches();
    }

    public function down(): void
    {
        Schema::dropIfExists('budgets');
    }
};
