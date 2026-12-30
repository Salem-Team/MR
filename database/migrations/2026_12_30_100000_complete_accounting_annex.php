<?php

use App\Models\Finance\Cheque;
use App\Services\Finance\VoucherService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** مستندات تُحذف وتُستعاد من سلة المحذوفات بدل الحذف النهائي. */
    private const SOFT = ['supplier_invoices', 'liabilities', 'cash_transfers', 'cheques', 'bank_instruments'];

    public function up(): void
    {
        foreach (self::SOFT as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->softDeletes());
        }
        // الحساب المقابل للتحصيل بلا فاتورة؛ الفارغ = الإيرادات
        Schema::table('payments', fn (Blueprint $t) => $t->unsignedBigInteger('account_id')->nullable()->index());

        // الشيكات المحصّلة من قبل لطرف غير مسجل: لها قيد بلا سند
        Cheque::withoutGlobalScopes()->whereNotNull('settled_at')->whereNull('client_id')->whereNull('supplier_id')
            ->orderBy('settled_at')->orderBy('id')->get()->each(fn (Cheque $c) => VoucherService::issue('cheque', $c));
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $t) {
            $t->dropIndex(['account_id']);
            $t->dropColumn('account_id');
        });
        foreach (self::SOFT as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropSoftDeletes());
        }
    }
};
