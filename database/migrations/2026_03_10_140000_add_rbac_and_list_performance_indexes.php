<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Adds indexes for RBAC (user_role, role_permission), users.role, and common list/filter columns.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->index('role');
            $table->index('status');
            $table->index(['department_id', 'status']);
        });

        Schema::table('user_role', function (Blueprint $table) {
            $table->index('user_id');
            $table->index('role_id');
        });

        Schema::table('role_permission', function (Blueprint $table) {
            $table->index('role_id');
            $table->index('permission_id');
        });

        if (Schema::hasTable('attendances')) {
            Schema::table('attendances', function (Blueprint $table) {
                $table->index('date');
                $table->index(['user_id', 'date']);
            });
        }

        if (Schema::hasTable('leaves')) {
            Schema::table('leaves', function (Blueprint $table) {
                $table->index('start_date');
                $table->index('status');
                // ['user_id', 'status'] already added in create_leaves_table migration
            });
        }

        // projects: status + client_id already in create_projects_table
        // contracts: status + client_id already in create_contracts_table
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropIndex(['status']);
            $table->dropIndex(['department_id', 'status']);
        });

        Schema::table('user_role', function (Blueprint $table) {
            $table->dropIndex(['user_id']);
            $table->dropIndex(['role_id']);
        });

        Schema::table('role_permission', function (Blueprint $table) {
            $table->dropIndex(['role_id']);
            $table->dropIndex(['permission_id']);
        });

        if (Schema::hasTable('attendances')) {
            Schema::table('attendances', function (Blueprint $table) {
                $table->dropIndex(['date']);
                $table->dropIndex(['user_id', 'date']);
            });
        }

        if (Schema::hasTable('leaves')) {
            Schema::table('leaves', function (Blueprint $table) {
                $table->dropIndex(['start_date']);
                $table->dropIndex(['status']);
            });
        }

    }
};
