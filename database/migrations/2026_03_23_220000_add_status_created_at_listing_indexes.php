<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Supports common API/index shapes: optional status filter + orderByDesc(created_at).
     */
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'clients_status_created_at_index');
        });

        Schema::table('contracts', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'contracts_status_created_at_index');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'projects_status_created_at_index');
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'tasks_status_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropIndex('clients_status_created_at_index');
        });

        Schema::table('contracts', function (Blueprint $table) {
            $table->dropIndex('contracts_status_created_at_index');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->dropIndex('projects_status_created_at_index');
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex('tasks_status_created_at_index');
        });
    }
};
