<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * إضافة فهارس لتحسين أداء الاستعلامات على العملاء والإشعارات.
     * يتخطى الفهارس الموجودة مسبقاً (idempotent).
     */
    public function up(): void
    {
        $this->addIndexIfNotExists('clients', 'clients_status_index', 'status');
        $this->addIndexIfNotExists('notifications', 'notifications_notifiable_type_notifiable_id_index', ['notifiable_type', 'notifiable_id']);
        $this->addIndexIfNotExists('notifications', 'notifications_read_at_index', 'read_at');
    }

    private function addIndexIfNotExists(string $table, string $indexName, string|array $columns): void
    {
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

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropIndex(['status']);
        });

        Schema::table('notifications', function (Blueprint $table) {
            $table->dropIndex(['notifiable_type', 'notifiable_id']);
            $table->dropIndex(['read_at']);
        });
    }
};
