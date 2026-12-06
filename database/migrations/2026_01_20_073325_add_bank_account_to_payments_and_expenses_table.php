<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Add bank_account_id to payments table
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('bank_account_id')
                ->nullable()
                ->after('payment_method')
                ->constrained('bank_accounts')
                ->onDelete('set null');

            $table->index(['bank_account_id', 'status']);
            $table->index(['payment_method', 'status']);
        });

        // Add bank_account_id and payment_method to expenses table
        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('bank_account_id')
                ->nullable()
                ->after('account_id')
                ->constrained('bank_accounts')
                ->onDelete('set null');

            $table->enum('payment_method', ['cash', 'bank_transfer', 'credit_card', 'cheque', 'online', 'other'])
                ->default('cash')
                ->after('bank_account_id');

            $table->index(['bank_account_id', 'status']);
            $table->index(['payment_method', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['bank_account_id']);
            $table->dropIndex(['bank_account_id', 'status']);
            $table->dropIndex(['payment_method', 'status']);
            $table->dropColumn('bank_account_id');
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropForeign(['bank_account_id']);
            $table->dropIndex(['bank_account_id', 'status']);
            $table->dropIndex(['payment_method', 'status']);
            $table->dropColumn(['bank_account_id', 'payment_method']);
        });
    }
};
