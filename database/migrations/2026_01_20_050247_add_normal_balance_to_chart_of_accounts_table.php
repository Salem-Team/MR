<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->enum('normal_balance', ['Debit', 'Credit'])
                ->nullable()
                ->after('account_type');
            $table->string('category')->nullable()->after('account_type'); // Asset, Liability, Equity, Revenue, Expense
            $table->index('normal_balance');
        });

        // Set normal balance based on account type (after column is created)
        DB::statement("UPDATE chart_of_accounts SET normal_balance = CASE 
            WHEN account_type IN ('assets', 'expenses') THEN 'Debit'
            WHEN account_type IN ('liabilities', 'equity', 'revenue') THEN 'Credit'
            ELSE NULL
        END");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->dropIndex(['normal_balance']);
            $table->dropColumn(['normal_balance', 'category']);
        });
    }
};
