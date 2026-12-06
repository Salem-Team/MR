<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tenant-scoped list pages ordered by newest first (matches API `latest()` / `orderByDesc('created_at')`).
     */
    public function up(): void
    {
        $this->addCompositeIndexIfMissing('projects', 'projects_tenant_id_created_at_index', ['tenant_id', 'created_at']);
        $this->addCompositeIndexIfMissing('tasks', 'tasks_tenant_id_created_at_index', ['tenant_id', 'created_at']);
        $this->addCompositeIndexIfMissing('branches', 'branches_tenant_id_created_at_index', ['tenant_id', 'created_at']);
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        $pairs = [
            ['projects', 'projects_tenant_id_created_at_index'],
            ['tasks', 'tasks_tenant_id_created_at_index'],
            ['branches', 'branches_tenant_id_created_at_index'],
        ];
        foreach ($pairs as [$tbl, $indexName]) {
            if (! Schema::hasTable($tbl)) {
                continue;
            }
            if ($driver === 'sqlite') {
                DB::statement('DROP INDEX IF EXISTS "'.$indexName.'"');

                continue;
            }
            try {
                Schema::table($tbl, function (Blueprint $blueprint) use ($indexName) {
                    $blueprint->dropIndex($indexName);
                });
            } catch (\Throwable) {
            }
        }
    }

    /**
     * @param  array<int, string>  $columns
     */
    private function addCompositeIndexIfMissing(string $table, string $indexName, array $columns): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }
        foreach ($columns as $col) {
            if (! Schema::hasColumn($table, $col)) {
                return;
            }
        }

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'sqlite') {
            $cols = implode(', ', array_map(fn ($c) => '"'.$c.'"', $columns));
            DB::statement("CREATE INDEX IF NOT EXISTS \"{$indexName}\" ON \"{$table}\" ({$cols})");

            return;
        }

        try {
            Schema::table($table, function (Blueprint $blueprint) use ($columns, $indexName) {
                $blueprint->index($columns, $indexName);
            });
        } catch (\Throwable $e) {
            if (str_contains($e->getMessage(), 'already exists') || str_contains($e->getMessage(), 'Duplicate')) {
                return;
            }
            throw $e;
        }
    }
};
