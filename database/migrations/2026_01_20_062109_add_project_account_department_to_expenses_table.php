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
        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('project_id')
                ->nullable()
                ->after('fiscal_period_id')
                ->constrained('projects')
                ->onDelete('set null');

            $table->foreignId('account_id')
                ->nullable()
                ->after('project_id')
                ->constrained('chart_of_accounts')
                ->onDelete('set null');

            $table->foreignId('department_id')
                ->nullable()
                ->after('account_id')
                ->constrained('departments')
                ->onDelete('set null');

            $table->index(['project_id', 'expense_date']);
            $table->index(['account_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropForeign(['project_id']);
            $table->dropForeign(['account_id']);
            $table->dropForeign(['department_id']);
            $table->dropIndex(['project_id', 'expense_date']);
            $table->dropIndex(['account_id', 'status']);
            $table->dropColumn(['project_id', 'account_id', 'department_id']);
        });
    }
};
