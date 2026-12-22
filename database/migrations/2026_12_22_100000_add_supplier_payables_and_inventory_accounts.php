<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // المورد على سطر القيد: تجميع الذمم الدائنة بحسب المورد من القيود المرحّلة نفسها
        Schema::table('journal_entry_lines', fn (Blueprint $t) => $t->unsignedBigInteger('supplier_id')->nullable()->index());

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->unsignedBigInteger('supplier_id')->index();
            $table->decimal('amount', 15, 2);
            $table->date('payment_date');
            $table->string('payment_method', 30)->default('cash');
            $table->unsignedBigInteger('bank_account_id')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        // حسابا المخزون وتكلفة المشاريع للدفاتر القائمة (الدفاتر الجديدة تأخذهما من ChartOfAccountsSeeder)
        $tenant = DB::table('chart_of_accounts')->where('account_code', '2100')->value('tenant_id');
        foreach ([['1400', 'المخزون', 'assets'], ['5400', 'تكلفة مواد المشاريع', 'expenses']] as [$code, $name, $type]) {
            if (DB::table('chart_of_accounts')->where('account_code', $code)->doesntExist() && DB::table('chart_of_accounts')->exists()) {
                DB::table('chart_of_accounts')->insert([
                    'tenant_id' => $tenant, 'account_code' => $code, 'account_name' => $name, 'account_type' => $type,
                    'normal_balance' => 'Debit', 'is_active' => true, 'opening_balance' => 0, 'current_balance' => 0,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payments');
        Schema::table('journal_entry_lines', function (Blueprint $t) {
            $t->dropIndex(['supplier_id']);
            $t->dropColumn('supplier_id');
        });
    }
};
