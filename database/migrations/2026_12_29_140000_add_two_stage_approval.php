<?php

use App\Services\PermissionRegistryService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('leaves', function (Blueprint $table) {
            $table->foreignId('manager_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('manager_approved_at')->nullable();
            // طلب تعديل إجازة معتمدة
            $table->foreignId('replaces_leave_id')->nullable()->constrained('leaves')->nullOnDelete();
        });

        Schema::create('salary_adjustment_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->index();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 20);
            $table->decimal('amount', 12, 2);
            $table->unsignedTinyInteger('month');
            $table->unsignedSmallInteger('year');
            $table->text('reason');
            $table->string('status', 20)->default('pending');
            $table->foreignId('manager_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('manager_approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'year', 'month', 'status']);
        });

        // الأدمن يأخذ الصلاحيات الجديدة تلقائياً؛ غيره يُمنح من صفحة الأدوار
        PermissionRegistryService::syncDefinitionsToPermissions();
        PermissionRegistryService::forgetPermissionCaches();
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_adjustment_requests');
        Schema::table('leaves', function (Blueprint $table) {
            $table->dropConstrainedForeignId('manager_approved_by');
            $table->dropConstrainedForeignId('replaces_leave_id');
            $table->dropColumn('manager_approved_at');
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('manager_id'));
    }
};
