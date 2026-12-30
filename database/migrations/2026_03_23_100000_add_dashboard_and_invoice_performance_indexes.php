<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Indexes for dashboard-heavy queries: invoices (created_at, client_id), attendances (date), payments (client_id via invoice).
     */
    public function up(): void
    {
        $this->addIndexIfNotExists('invoices', 'invoices_created_at_index', 'created_at');
        $this->addIndexIfNotExists('invoices', 'invoices_client_id_created_at_index', ['client_id', 'created_at']);
        $this->addIndexIfNotExists('attendances', 'attendances_date_index', 'date');
        $this->addIndexIfNotExists('attendances', 'attendances_user_id_date_index', ['user_id', 'date']);
        $this->addIndexIfNotExists('attendance_logs', 'attendance_logs_user_id_date_index', ['user_id', 'date']);
        $this->addIndexIfNotExists('payments', 'payments_status_payment_date_index', ['status', 'payment_date']);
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
        $this->dropIndexIfExists('invoices', 'invoices_created_at_index');
        $this->dropIndexIfExists('invoices', 'invoices_client_id_created_at_index');
        $this->dropIndexIfExists('attendances', 'attendances_date_index');
        $this->dropIndexIfExists('attendances', 'attendances_user_id_date_index');
        $this->dropIndexIfExists('attendance_logs', 'attendance_logs_user_id_date_index');
        $this->dropIndexIfExists('payments', 'payments_status_payment_date_index');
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
