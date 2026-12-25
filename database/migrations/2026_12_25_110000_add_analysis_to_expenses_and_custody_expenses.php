<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('analysis_id')->nullable()->constrained('account_analyses')->restrictOnDelete();
        });
        Schema::table('custody_expenses', function (Blueprint $table) {
            $table->foreignId('account_id')->nullable()->constrained('chart_of_accounts')->restrictOnDelete();
            $table->foreignId('analysis_id')->nullable()->constrained('account_analyses')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('expenses', fn (Blueprint $table) => $table->dropConstrainedForeignId('analysis_id'));
        Schema::table('custody_expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('analysis_id');
            $table->dropConstrainedForeignId('account_id');
        });
    }
};
