<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** قبل add_annex_finance_fields: تعبئة السندات فيها تقرأ الشيكات بنموذج يستخدم deleted_at. */
return new class extends Migration
{
    /** مستندات تُحذف وتُستعاد من سلة المحذوفات بدل الحذف النهائي. */
    private const SOFT = ['supplier_invoices', 'liabilities', 'cash_transfers', 'cheques', 'bank_instruments'];

    public function up(): void
    {
        foreach (self::SOFT as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->softDeletes());
        }
    }

    public function down(): void
    {
        foreach (self::SOFT as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropSoftDeletes());
        }
    }
};
