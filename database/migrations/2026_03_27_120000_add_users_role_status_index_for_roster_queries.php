<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * تسريع فلاتر قائمة الموظفين (role + status) وتقليل تكلفة الفرز.
     */
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        if (! Schema::hasColumn('users', 'role') || ! Schema::hasColumn('users', 'status')) {
            return;
        }

        if (Schema::hasIndex('users', 'users_role_status_index')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->index(['role', 'status'], 'users_role_status_index');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasIndex('users', 'users_role_status_index')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_role_status_index');
        });
    }
};
