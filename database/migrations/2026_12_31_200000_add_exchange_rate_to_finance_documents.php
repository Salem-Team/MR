<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['invoices', 'payments', 'expenses', 'credit_notes', 'petty_cashes'];

    /** المستندات القديمة بعملة أجنبية تبقى على 1 كما رُحّلت، حتى يكتب المحاسب سعرها. */
    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasColumn($table, 'exchange_rate')) {
                Schema::table($table, fn (Blueprint $t) => $t->decimal('exchange_rate', 14, 6)->default(1)->after('currency'));
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasColumn($table, 'exchange_rate')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('exchange_rate'));
            }
        }
    }
};
