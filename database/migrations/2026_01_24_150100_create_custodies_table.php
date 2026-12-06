<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('custodies', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique(); // Auto-generated: CUST-YYYY-####
            $table->decimal('amount', 15, 2); // المبلغ
            $table->foreignId('employee_id')->constrained('users')->onDelete('cascade'); // الموظف
            $table->foreignId('branch_id')->nullable()->constrained('branches')->onDelete('set null'); // الفرع
            $table->foreignId('project_id')->nullable()->constrained('projects')->onDelete('set null'); // المشروع
            $table->foreignId('client_id')->nullable()->constrained('clients')->onDelete('set null'); // العميل
            $table->text('purpose')->nullable(); // الغرض من العهدة
            $table->text('notes')->nullable();

            // حالة العهدة
            $table->enum('status', [
                'pending_accountant_approval', // في انتظار موافقة المحاسب
                'pending_admin_approval', // في انتظار موافقة الأدمن
                'approved', // معتمدة (يمكن تسجيل المصروفات)
                'closed', // مغلقة
                'settled', // مسواة ومعتمدة
                'rejected', // مرفوضة
            ])->default('pending_accountant_approval');

            // موافقات
            $table->foreignId('accountant_approved_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('accountant_approved_at')->nullable();
            $table->text('accountant_rejection_reason')->nullable();

            $table->foreignId('admin_approved_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('admin_approved_at')->nullable();
            $table->text('admin_rejection_reason')->nullable();

            // إغلاق وتسوية
            $table->foreignId('settled_by_accountant')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('settled_by_manager')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('settled_at')->nullable();
            $table->decimal('total_expenses', 15, 2)->default(0); // إجمالي المصروفات
            $table->decimal('remaining_amount', 15, 2)->default(0); // المبلغ المتبقي
            $table->text('settlement_notes')->nullable();

            // ربط بالمشروع (لخصم المبلغ تلقائياً)
            $table->boolean('deduct_from_project')->default(false); // هل يتم الخصم من المشروع؟

            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
            $table->index('employee_id');
            $table->index('branch_id');
            $table->index('project_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('custodies');
    }
};
