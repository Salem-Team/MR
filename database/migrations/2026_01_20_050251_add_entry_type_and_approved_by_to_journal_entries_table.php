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
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->enum('entry_type', [
                'Manual',
                'AutoSales',
                'AutoPurchase',
                'AutoPayroll',
                'AutoExpense',
                'AutoPayment',
                'Adjustment',
                'Closing',
            ])->default('Manual')->after('narration');
            $table->unsignedBigInteger('approved_by')->nullable()->after('created_by');
            $table->timestamp('approved_at')->nullable()->after('approved_by');

            $table->foreign('approved_by')->references('id')->on('users')->onDelete('set null');
            $table->index('entry_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->dropForeign(['approved_by']);
            $table->dropIndex(['entry_type']);
            $table->dropColumn(['entry_type', 'approved_by', 'approved_at']);
        });
    }
};
