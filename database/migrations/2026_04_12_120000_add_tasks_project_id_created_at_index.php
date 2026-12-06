<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Speeds up {@see \App\Http\Controllers\Api\TaskApiController::index} when `project_id` is set:
     * WHERE project_id = ? ORDER BY created_at DESC (paginate / latest).
     * Distinct from tasks_project_id_status_index and tasks_tenant_id_created_at_index.
     */
    public function up(): void
    {
        $table = 'tasks';
        $indexName = 'tasks_project_id_created_at_index';
        $columns = ['project_id', 'created_at'];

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
            Schema::table($table, function (Blueprint $t) use ($columns, $indexName) {
                $t->index($columns, $indexName);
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
        $table = 'tasks';
        $indexName = 'tasks_project_id_created_at_index';
        if (! Schema::hasTable($table)) {
            return;
        }
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS "'.$indexName.'"');

            return;
        }
        try {
            Schema::table($table, function (Blueprint $t) use ($indexName) {
                $t->dropIndex($indexName);
            });
        } catch (\Throwable) {
        }
    }
};
