<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Paginated finance lists: tenant scope + newest first.
     */
    public function up(): void
    {
        $this->addIndex('invoices', 'invoices_tenant_id_created_at_index');
        $this->addIndex('expenses', 'expenses_tenant_id_created_at_index');
    }

    public function down(): void
    {
        $this->dropIndex('invoices', 'invoices_tenant_id_created_at_index');
        $this->dropIndex('expenses', 'expenses_tenant_id_created_at_index');
    }

    private function addIndex(string $table, string $indexName): void
    {
        if (! Schema::hasTable($table)
            || ! Schema::hasColumn($table, 'tenant_id')
            || ! Schema::hasColumn($table, 'created_at')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'sqlite') {
            DB::statement('CREATE INDEX IF NOT EXISTS "'.$indexName.'" ON "'.$table.'" ("tenant_id", "created_at")');

            return;
        }

        try {
            Schema::table($table, function (Blueprint $blueprint) use ($indexName) {
                $blueprint->index(['tenant_id', 'created_at'], $indexName);
            });
        } catch (\Throwable $e) {
            if (str_contains($e->getMessage(), 'already exists') || str_contains($e->getMessage(), 'Duplicate')) {
                return;
            }
            throw $e;
        }
    }

    private function dropIndex(string $table, string $indexName): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS "'.$indexName.'"');

            return;
        }
        try {
            Schema::table($table, function (Blueprint $blueprint) use ($indexName) {
                $blueprint->dropIndex($indexName);
            });
        } catch (\Throwable) {
        }
    }
};
