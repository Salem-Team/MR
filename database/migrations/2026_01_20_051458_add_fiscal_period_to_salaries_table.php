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
        if (Schema::hasTable('salaries')) {
            Schema::table('salaries', function (Blueprint $table) {
                $table->foreignId('fiscal_period_id')
                    ->nullable()
                    ->after('payment_date')
                    ->constrained('fiscal_periods')
                    ->onDelete('restrict');
                $table->index(['fiscal_period_id', 'status']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('salaries')) {
            Schema::table('salaries', function (Blueprint $table) {
                $table->dropForeign(['fiscal_period_id']);
                $table->dropIndex(['fiscal_period_id', 'status']);
                $table->dropColumn('fiscal_period_id');
            });
        }
    }
};
