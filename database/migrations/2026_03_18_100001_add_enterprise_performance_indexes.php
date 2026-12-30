<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Enterprise indexes for high-traffic list/filter queries (tasks, payments, journal entries, etc.).
     */
    public function up(): void
    {
        $this->addIndexIfNotExists('tasks', 'tasks_project_id_status_index', ['project_id', 'status']);
        $this->addIndexIfNotExists('tasks', 'tasks_status_updated_at_index', ['status', 'updated_at']);
        $this->addIndexIfNotExists('payments', 'payments_payment_date_index', 'payment_date');
        $this->addIndexIfNotExists('payments', 'payments_fiscal_period_id_index', 'fiscal_period_id');
        $this->addIndexIfNotExists('journal_entries', 'journal_entries_fiscal_period_id_status_index', ['fiscal_period_id', 'status']);
        $this->addIndexIfNotExists('journal_entries', 'journal_entries_entry_date_index', 'entry_date');
        $this->addIndexIfNotExists('expenses', 'expenses_expense_date_index', 'expense_date');
        $this->addIndexIfNotExists('expenses', 'expenses_fiscal_period_id_index', 'fiscal_period_id');
        $this->addIndexIfNotExists('contracts', 'contracts_status_index', 'status');
        $this->addIndexIfNotExists('projects', 'projects_status_index', 'status');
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
        if (Schema::hasTable('tasks')) {
            Schema::table('tasks', function (Blueprint $table) {
                $table->dropIndex(['project_id', 'status']);
                $table->dropIndex(['status', 'updated_at']);
            });
        }
        if (Schema::hasTable('payments')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropIndex(['payment_date']);
                $table->dropIndex(['fiscal_period_id']);
            });
        }
        if (Schema::hasTable('journal_entries')) {
            Schema::table('journal_entries', function (Blueprint $table) {
                $table->dropIndex(['fiscal_period_id', 'status']);
                $table->dropIndex(['entry_date']);
            });
        }
        if (Schema::hasTable('expenses')) {
            Schema::table('expenses', function (Blueprint $table) {
                $table->dropIndex(['expense_date']);
                $table->dropIndex(['fiscal_period_id']);
            });
        }
        if (Schema::hasTable('contracts')) {
            Schema::table('contracts', function (Blueprint $table) {
                $table->dropIndex(['status']);
            });
        }
        if (Schema::hasTable('projects')) {
            Schema::table('projects', function (Blueprint $table) {
                $table->dropIndex(['status']);
            });
        }
    }
};
