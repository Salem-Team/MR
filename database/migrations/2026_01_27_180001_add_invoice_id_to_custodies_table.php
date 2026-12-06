<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * ربط العهدة بالفاتورة المُنشأة عند الخصم من ميزانية المشروع (رسوم وأتعاب)
     */
    public function up(): void
    {
        Schema::table('custodies', function (Blueprint $table) {
            $table->foreignId('invoice_id')->nullable()->after('deduct_from_project')
                ->constrained('invoices')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('custodies', function (Blueprint $table) {
            $table->dropForeign(['invoice_id']);
        });
    }
};
