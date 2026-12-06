<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * إضافة حقول الفوترة والمستندات
     */
    public function up(): void
    {
        Schema::table('custody_expenses', function (Blueprint $table) {
            // هل تم إدراج هذا المصروف في فاتورة العميل؟
            $table->boolean('billed_to_client')->default(false)->after('notes');

            // رقم البند في الفاتورة
            $table->integer('invoice_item_index')->nullable()->after('billed_to_client');

            // المستندات المرفقة (صور/PDF) - JSON لتخزين متعدد
            $table->json('documents')->nullable()->after('invoice_item_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('custody_expenses', function (Blueprint $table) {
            $table->dropColumn(['billed_to_client', 'invoice_item_index', 'documents']);
        });
    }
};
