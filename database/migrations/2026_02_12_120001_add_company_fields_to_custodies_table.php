<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * إضافة حقول نسبة الشركة والديون والحسابات المتقدمة
     */
    public function up(): void
    {
        Schema::table('custodies', function (Blueprint $table) {
            // نسبة الشركة الافتراضية (يمكن تعديلها لكل مشروع على حدة)
            $table->decimal('company_percentage', 5, 2)->default(0)->after('deduct_from_project'); // مثلاً: 15.50 = 15.5%

            // إجمالي مبالغ الملفات المرتبطة (للعرض فقط)
            $table->decimal('total_projects_amount', 15, 2)->default(0)->after('company_percentage');

            // إجمالي المبالغ المخصومة من الملفات
            $table->decimal('total_deducted_amount', 15, 2)->default(0)->after('total_projects_amount');

            // مبلغ الدين على العميل (لو العهدة أعلى من مبلغ المشروع)
            $table->decimal('client_debt_amount', 15, 2)->default(0)->after('total_deducted_amount');

            // تاريخ استحقاق الدين (عادةً deadline المشروع)
            $table->date('client_debt_due_date')->nullable()->after('client_debt_amount');

            // هل تم إشعار العميل بالدين؟
            $table->boolean('client_notified')->default(false)->after('client_debt_due_date');

            // تاريخ الإشعار
            $table->timestamp('client_notified_at')->nullable()->after('client_notified');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('custodies', function (Blueprint $table) {
            $table->dropColumn([
                'company_percentage',
                'total_projects_amount',
                'total_deducted_amount',
                'client_debt_amount',
                'client_debt_due_date',
                'client_notified',
                'client_notified_at',
            ]);
        });
    }
};
