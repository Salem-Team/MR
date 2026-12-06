<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Link government invoices to custody context
        Schema::table('government_invoices', function (Blueprint $table) {
            $table->foreignId('custody_id')
                ->nullable()
                ->after('created_by')
                ->constrained('custodies')
                ->onDelete('set null')
                ->comment('العهدة التي أنشأت هذه الفاتورة الحكومية');

            $table->foreignId('custody_expense_id')
                ->nullable()
                ->after('custody_id')
                ->constrained('custody_expenses')
                ->onDelete('set null')
                ->comment('بند المصروف المرتبط بالفاتورة');

            $table->foreignId('employee_id')
                ->nullable()
                ->after('custody_expense_id')
                ->constrained('users')
                ->onDelete('set null')
                ->comment('الموظف صاحب العهدة الذي أنشأ الفاتورة');

            $table->string('source', 20)
                ->default('manual')
                ->after('employee_id')
                ->comment('مصدر الفاتورة: manual = يدوي, custody = من عهدة موظف');

            $table->index(['source', 'created_at']);
            $table->index('employee_id');
            $table->index('custody_id');
        });

        // Link custody expenses back to their government invoice
        Schema::table('custody_expenses', function (Blueprint $table) {
            $table->foreignId('government_invoice_id')
                ->nullable()
                ->after('created_by')
                ->constrained('government_invoices')
                ->onDelete('set null')
                ->comment('الفاتورة الحكومية المنشأة من هذا المصروف');
        });
    }

    public function down(): void
    {
        Schema::table('custody_expenses', function (Blueprint $table) {
            $table->dropForeign(['government_invoice_id']);
            $table->dropColumn('government_invoice_id');
        });

        Schema::table('government_invoices', function (Blueprint $table) {
            $table->dropIndex(['source', 'created_at']);
            $table->dropIndex(['employee_id']);
            $table->dropIndex(['custody_id']);
            $table->dropForeign(['custody_id']);
            $table->dropForeign(['custody_expense_id']);
            $table->dropForeign(['employee_id']);
            $table->dropColumn(['custody_id', 'custody_expense_id', 'employee_id', 'source']);
        });
    }
};
