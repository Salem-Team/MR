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
        Schema::table('invoices', function (Blueprint $table) {
            // ربط الفاتورة بالعقد والمشروع (اختياري)
            $table->foreignId('contract_id')
                ->nullable()
                ->after('client_id')
                ->constrained('contracts')
                ->onDelete('set null');

            $table->foreignId('project_id')
                ->nullable()
                ->after('contract_id')
                ->constrained('projects')
                ->onDelete('set null');

            $table->index(['contract_id', 'status']);
            $table->index(['project_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign(['contract_id']);
            $table->dropForeign(['project_id']);
            $table->dropIndex(['contract_id', 'status']);
            $table->dropIndex(['project_id', 'status']);
            $table->dropColumn(['contract_id', 'project_id']);
        });
    }
};
