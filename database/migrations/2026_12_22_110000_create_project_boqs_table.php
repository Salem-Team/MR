<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** نسخ المقايسة المجمدة لكل مشروع، وصلاحية التجميد. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_boqs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->index();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('number', 60)->nullable();
            $table->date('issued_at')->nullable();
            $table->decimal('admin_pct', 5, 2)->default(0);
            $table->decimal('vat_pct', 5, 2)->default(0);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('total', 15, 2);
            $table->json('items');
            $table->decimal('estimated_cost', 15, 2)->nullable();
            $table->foreignId('frozen_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('frozen_at');
            $table->timestamps();
        });

        PermissionRegistryService::syncDefinitionsToPermissions();

        // تُمنح لباقي الأدوار من صفحة الأدوار
        $id = Permission::withoutGlobalScopes()->where('slug', 'work.projects.boq_freeze')->value('id');
        Role::withoutGlobalScopes()->whereIn('slug', ['superadmin', 'admin'])
            ->get()->each(fn ($role) => $role->permissions()->syncWithoutDetaching([$id]));

        PermissionRegistryService::forgetPermissionCaches();
    }

    public function down(): void
    {
        Schema::dropIfExists('project_boqs');
    }
};
