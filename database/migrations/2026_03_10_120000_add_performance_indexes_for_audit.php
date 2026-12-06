<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Adds indexes to improve list/dashboard query performance (Technical Audit recommendation).
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->index('created_at');
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->index(['project_id', 'status']);
            $table->index('created_at');
        });

        Schema::table('journal_entries', function (Blueprint $table) {
            $table->index('created_at');
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['project_id', 'status']);
            $table->dropIndex(['created_at']);
        });

        Schema::table('journal_entries', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });
    }
};
