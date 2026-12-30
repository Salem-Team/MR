<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** معاملات مالية بلا طريقة دفع حتى الآن. */
    private const METHOD_TABLES = ['custodies', 'custody_expenses', 'petty_cashes', 'salaries', 'salary_advance_requests', 'trips'];

    public function up(): void
    {
        // التحصيل على العهدة: عمود enum لا يقبل قيمة "custody" فنحوّله لنص
        Schema::table('payments', function (Blueprint $t) {
            $t->string('payment_method', 30)->default('bank_transfer')->change();
            $t->unsignedBigInteger('custody_id')->nullable()->index();
        });
        Schema::table('client_file_invoice_payments', function (Blueprint $t) {
            $t->string('payment_method', 30)->default('cash')->change();
            $t->unsignedBigInteger('custody_id')->nullable()->index();
        });
        // PostgreSQL يحتفظ بقيد enum القديم بعد تحويل العمود لنص
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_payment_method_check');
            DB::statement('ALTER TABLE client_file_invoice_payments DROP CONSTRAINT IF EXISTS client_file_invoice_payments_payment_method_check');
        }
        Schema::table('custodies', fn (Blueprint $t) => $t->decimal('collected_amount', 15, 2)->default(0));

        foreach (self::METHOD_TABLES as $name) {
            Schema::table($name, fn (Blueprint $t) => $t->string('payment_method', 30)->nullable());
        }
    }

    public function down(): void
    {
        foreach (self::METHOD_TABLES as $name) {
            Schema::table($name, fn (Blueprint $t) => $t->dropColumn('payment_method'));
        }
        Schema::table('custodies', fn (Blueprint $t) => $t->dropColumn('collected_amount'));
        foreach (['payments', 'client_file_invoice_payments'] as $name) {
            Schema::table($name, function (Blueprint $t) {
                $t->dropIndex(['custody_id']);
                $t->dropColumn('custody_id');
            });
        }
        // عمود payment_method يبقى نصاً: إرجاع enum قد يفشل مع قيمة custody المخزّنة
    }
};
