<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Speeds HR employee list API when filtering by department + status (common filters).
 */
return new class extends Migration
{
    private const INDEX = 'users_department_id_status_index';

    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }
        if (! Schema::hasColumn('users', 'department_id') || ! Schema::hasColumn('users', 'status')) {
            return;
        }
        if (Schema::hasIndex('users', self::INDEX)) {
            return;
        }
        Schema::table('users', function (Blueprint $table) {
            $table->index(['department_id', 'status'], self::INDEX);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasIndex('users', self::INDEX)) {
            return;
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(self::INDEX);
        });
    }
};
