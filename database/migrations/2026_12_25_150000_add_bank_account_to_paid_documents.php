<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['custodies', 'salaries', 'salary_advance_requests', 'petty_cashes', 'trips', 'client_file_invoice_payments'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && ! Schema::hasColumn($name, 'bank_account_id')) {
                Schema::table($name, fn (Blueprint $t) => $t->unsignedBigInteger('bank_account_id')->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasColumn($name, 'bank_account_id')) {
                Schema::table($name, fn (Blueprint $t) => $t->dropColumn('bank_account_id'));
            }
        }
    }
};
