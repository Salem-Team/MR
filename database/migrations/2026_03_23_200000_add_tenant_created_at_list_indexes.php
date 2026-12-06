<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Speeds up paginated lists scoped by tenant + ORDER BY created_at DESC (API / Inertia index pages).
     */
    public function up(): void
    {
        $this->addCompositeIndexIfMissing('contracts', 'contracts_tenant_id_created_at_index', ['tenant_id', 'created_at']);
        $this->addCompositeIndexIfMissing('clients', 'clients_tenant_id_created_at_index', ['tenant_id', 'created_at']);
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        $pairs = [
            ['contracts', 'contracts_tenant_id_created_at_index'],
            ['clients', 'clients_tenant_id_created_at_index'],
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
            Schema::table($table, function (Blueprint $table) use ($columns, $indexName) {
                $table->index($columns, $indexName);
            });
        } catch (\Throwable $e) {
            if (str_contains($e->getMessage(), 'already exists') || str_contains($e->getMessage(), 'Duplicate')) {
                return;
            }
            throw $e;
        }
    }
};
