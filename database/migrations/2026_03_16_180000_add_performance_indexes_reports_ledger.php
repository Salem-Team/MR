<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * فهارس إضافية لأداء الاستعلامات: journal_entry_lines (حساب، قيود)، invoices، leaves.
     */
    public function up(): void
    {
        $this->addIndexIfNotExists('journal_entry_lines', 'journal_entry_lines_account_id_index', 'account_id');
        $this->addIndexIfNotExists('journal_entries', 'journal_entries_created_at_index', 'created_at');
        $this->addIndexIfNotExists('invoices', 'invoices_client_id_status_index', ['client_id', 'status']);
        $this->addIndexIfNotExists('invoices', 'invoices_invoice_date_index', 'invoice_date');
        if (Schema::hasTable('leaves')) {
            $this->addIndexIfNotExists('leaves', 'leaves_user_id_status_index', ['user_id', 'status']);
            $this->addIndexIfNotExists('leaves', 'leaves_start_date_end_date_index', ['start_date', 'end_date']);
        }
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
        $this->dropIndexIfExists('journal_entry_lines', 'journal_entry_lines_account_id_index', ['account_id']);
        $this->dropIndexIfExists('journal_entries', 'journal_entries_created_at_index', ['created_at']);
        $this->dropIndexIfExists('invoices', 'invoices_client_id_status_index', ['client_id', 'status']);
        $this->dropIndexIfExists('invoices', 'invoices_invoice_date_index', ['invoice_date']);
        if (Schema::hasTable('leaves')) {
            $this->dropIndexIfExists('leaves', 'leaves_user_id_status_index', ['user_id', 'status']);
            $this->dropIndexIfExists('leaves', 'leaves_start_date_end_date_index', ['start_date', 'end_date']);
        }
    }

    private function dropIndexIfExists(string $table, string $indexName, array $columns): void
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
