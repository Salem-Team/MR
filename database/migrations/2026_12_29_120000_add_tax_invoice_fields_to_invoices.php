<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->boolean('is_tax_invoice')->default(false)->index();
            $t->string('client_tax_number', 50)->nullable();
            $t->string('client_commercial_register', 50)->nullable();
            $t->decimal('retention_percent', 5, 2)->default(0);
            $t->decimal('retention_amount', 15, 2)->default(0);
            $t->json('seller')->nullable(); // بيانات المنشأة وقت الإصدار: تغيير الإعدادات لا يغيّر فاتورة صادرة
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->dropIndex(['is_tax_invoice']);
            $t->dropColumn(['is_tax_invoice', 'client_tax_number', 'client_commercial_register', 'retention_percent', 'retention_amount', 'seller']);
        });
    }
};
