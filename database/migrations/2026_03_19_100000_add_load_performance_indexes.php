<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Indexes for list/sort/filter under load: clients (created_at), projects (client_id, status).
     */
    public function up(): void
    {
        $this->addIndexIfNotExists('clients', 'clients_created_at_index', 'created_at');
        $this->addIndexIfNotExists('projects', 'projects_client_id_status_index', ['client_id', 'status']);
        $this->addIndexIfNotExists('projects', 'projects_created_at_index', 'created_at');
    }

    private function addIndexIfNotExists(string $table, string $indexName, string|array $columns): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }
        $driver = Schema::getConnection()->getDriverName();
        $columns = is_array($columns) ? $columns : [$columns];

        if (in_array($driver, ['sqlite', 'pgsql'], true)) {
            $cols = implode(', ', array_map(fn ($c) => '"'.$c.'"', $columns));
            $sql = "CREATE INDEX IF NOT EXISTS \"{$indexName}\" ON \"{$table}\" ({$cols})";
            DB::statement($sql);

            return;
        }

        try {
            Schema::table($table, function (Blueprint $table) use ($columns, $indexName) {
                if (count($columns) === 1) {
                    $table->index($columns[0], $indexName);
                } else {
                    $table->index($columns, $indexName);
                }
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
        $this->dropIndexIfExists('clients', 'clients_created_at_index');
        $this->dropIndexIfExists('projects', 'projects_client_id_status_index');
        $this->dropIndexIfExists('projects', 'projects_created_at_index');
    }

    private function dropIndexIfExists(string $table, string $indexName): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }
        try {
            Schema::table($table, function (Blueprint $table) use ($indexName) {
                $table->dropIndex($indexName);
            });
        } catch (\Throwable $e) {
            if (! str_contains($e->getMessage(), "doesn't exist")) {
                throw $e;
            }
        }
    }
};
