<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['journal_entry_lines', 'expenses', 'custodies', 'custody_expenses'];

    public function up(): void
    {
        Schema::create('cost_centers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->string('code', 50);
            $table->string('name');
            $table->unsignedBigInteger('project_id')->nullable()->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $t) => $t->unsignedBigInteger('cost_center_id')->nullable()->index());
        }

        DB::table('projects')->orderBy('id')->chunk(200, function ($projects) {
            DB::table('cost_centers')->insert($projects->map(fn ($p) => [
                'tenant_id' => $p->tenant_id,
                'code' => $p->code ?: 'PRJ-'.$p->id,
                'name' => $p->name,
                'project_id' => $p->id,
                'created_at' => now(),
                'updated_at' => now(),
            ])->all());
        });

        PermissionRegistryService::syncDefinitionsToPermissions();

        // كل دور معه صلاحية على دليل الحسابات يأخذ نظيرتها على مراكز التكلفة
        foreach (['view', 'create', 'edit', 'delete'] as $action) {
            $id = Permission::withoutGlobalScopes()->where('slug', "finance.cost_centers.{$action}")->value('id');
            Role::withoutGlobalScopes()
                ->where(fn ($q) => $q->where('slug', 'superadmin')
                    ->orWhereHas('permissions', fn ($p) => $p->where('slug', "finance.chart_of_accounts.{$action}")))
                ->get()->each(fn ($role) => $role->permissions()->syncWithoutDetaching([$id]));
        }

        PermissionRegistryService::forgetPermissionCaches();
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $t) {
                $t->dropIndex(['cost_center_id']);
                $t->dropColumn('cost_center_id');
            });
        }
        Schema::dropIfExists('cost_centers');
    }
};
