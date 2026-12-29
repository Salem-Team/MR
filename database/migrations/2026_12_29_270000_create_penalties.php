<?php

use App\Services\PermissionRegistryService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penalty_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->decimal('default_deduction', 12, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('penalties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('penalty_type_id')->constrained()->restrictOnDelete();
            $table->date('penalty_date');
            $table->text('reason');
            $table->foreignId('salary_adjustment_request_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        // أنواع مبدئية تُعدَّل من الصفحة
        foreach (DB::table('tenants')->pluck('id') as $tenant) {
            foreach (['إنذار شفهي', 'إنذار كتابي', 'خصم من الراتب', 'وقف عن العمل'] as $name) {
                DB::table('penalty_types')->insert(['tenant_id' => $tenant, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        // حذف قابل للاستعادة لما كان يُحذف نهائياً
        Schema::table('work_sites', fn (Blueprint $table) => $table->softDeletes());
        Schema::table('employee_documents', fn (Blueprint $table) => $table->softDeletes());

        // الأدمن يأخذ الصلاحيات الجديدة تلقائياً؛ غيره يُمنح من صفحة الأدوار
        PermissionRegistryService::syncDefinitionsToPermissions();
        PermissionRegistryService::forgetPermissionCaches();
    }

    public function down(): void
    {
        Schema::table('employee_documents', fn (Blueprint $table) => $table->dropSoftDeletes());
        Schema::table('work_sites', fn (Blueprint $table) => $table->dropSoftDeletes());
        Schema::dropIfExists('penalties');
        Schema::dropIfExists('penalty_types');
    }
};
