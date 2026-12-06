<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tenant-scoped user rosters ordered by created_at (e.g. HR / employees API lists).
     */
    public function up(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'tenant_id') || ! Schema::hasColumn('users', 'created_at')) {
            return;
        }

        $indexName = 'users_tenant_id_created_at_index';
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'sqlite') {
            DB::statement('CREATE INDEX IF NOT EXISTS "'.$indexName.'" ON "users" ("tenant_id", "created_at")');

            return;
        }

        try {
            Schema::table('users', function (Blueprint $table) use ($indexName) {
                $table->index(['tenant_id', 'created_at'], $indexName);
            });
        } catch (\Throwable $e) {
            if (str_contains($e->getMessage(), 'already exists') || str_contains($e->getMessage(), 'Duplicate')) {
                return;
            }
            throw $e;
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }
        $driver = Schema::getConnection()->getDriverName();
        $indexName = 'users_tenant_id_created_at_index';
        if ($driver === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS "'.$indexName.'"');

            return;
        }
        try {
            Schema::table('users', function (Blueprint $blueprint) use ($indexName) {
                $blueprint->dropIndex($indexName);
            });
        } catch (\Throwable) {
        }
    }
};
