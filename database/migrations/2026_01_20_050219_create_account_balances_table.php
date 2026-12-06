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
        Schema::create('account_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')
                ->constrained('chart_of_accounts')
                ->onDelete('cascade');
            $table->foreignId('fiscal_period_id')
                ->constrained('fiscal_periods')
                ->onDelete('cascade');
            $table->decimal('debit_balance', 15, 2)->default(0);
            $table->decimal('credit_balance', 15, 2)->default(0);
            $table->decimal('net_balance', 15, 2)->default(0);
            $table->timestamps();

            $table->unique(['account_id', 'fiscal_period_id']);
            $table->index(['fiscal_period_id', 'account_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('account_balances');
    }
};
