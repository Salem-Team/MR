<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Speeds up per-user token lists ordered by id (Sanctum prune, multi-device caps):
     * WHERE tokenable_type = ? AND tokenable_id = ? ORDER BY id DESC …
     * The default morph index is (type, id); adding id avoids sort work for users with many tokens.
     */
    public function up(): void
    {
        $table = 'personal_access_tokens';
        $indexName = 'personal_access_tokens_tokenable_type_tokenable_id_id_index';
        $columns = ['tokenable_type', 'tokenable_id', 'id'];

        if (! Schema::hasTable($table)) {
            return;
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
        $table = 'personal_access_tokens';
        $indexName = 'personal_access_tokens_tokenable_type_tokenable_id_id_index';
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
