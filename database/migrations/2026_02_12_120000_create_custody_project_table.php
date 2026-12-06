<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * جدول وسيط لربط العهد بأكثر من مشروع
     * يمكن للموظف الحصول على عهدة من عدة ملفات في نفس الوقت
     */
    public function up(): void
    {
        Schema::create('custody_project', function (Blueprint $table) {
            $table->id();
            $table->foreignId('custody_id')->constrained('custodies')->onDelete('cascade');
            $table->foreignId('project_id')->constrained('projects')->onDelete('cascade');

            // مبلغ العهدة المخصص من هذا المشروع
            $table->decimal('allocated_amount', 15, 2);

            // الرصيد الأصلي للمشروع وقت إنشاء العهدة
            $table->decimal('project_original_amount', 15, 2)->nullable();

            // الرصيد المتبقي بعد الخصم
            $table->decimal('project_remaining_amount', 15, 2)->nullable();

            // نسبة الشركة من هذا المشروع (يمكن أن تختلف من مشروع لآخر)
            $table->decimal('company_percentage', 5, 2)->default(0); // مثلاً: 15.50 = 15.5%

            // ملاحظات خاصة بهذا المشروع
            $table->text('notes')->nullable();

            $table->timestamps();

            // index
            $table->index(['custody_id', 'project_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('custody_project');
    }
};
