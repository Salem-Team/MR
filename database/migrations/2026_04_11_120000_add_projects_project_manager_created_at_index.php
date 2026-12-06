<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Speeds up {@see \App\Http\Controllers\Api\ProjectApiController::index} for users with
     * {@see User::hasRestrictedWorkDataScope()} — filter branch uses
     * `where('project_manager_id', $user->id)` + `orderByDesc('created_at')`.
     */
    public function up(): void
    {
        $table = 'projects';
        $indexName = 'projects_project_manager_id_created_at_index';
        if (! Schema::hasTable($table)
            || ! Schema::hasColumn($table, 'project_manager_id')
            || ! Schema::hasColumn($table, 'created_at')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'sqlite') {
            DB::statement('CREATE INDEX IF NOT EXISTS "'.$indexName.'" ON "'.$table.'" ("project_manager_id", "created_at")');

            return;
        }

        try {
            Schema::table($table, function (Blueprint $blueprint) use ($indexName) {
                $blueprint->index(['project_manager_id', 'created_at'], $indexName);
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
        $table = 'projects';
        $indexName = 'projects_project_manager_id_created_at_index';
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
