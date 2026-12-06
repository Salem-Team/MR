<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Speeds up {@see \Illuminate\Notifications\DatabaseNotification} unread counts:
     * WHERE notifiable_type = ? AND notifiable_id = ? AND read_at IS NULL
     * (navbar cache closure in HandleInertiaRequests + mark-as-read flows).
     */
    public function up(): void
    {
        $table = 'notifications';
        $indexName = 'notifications_notifiable_read_at_index';
        $columns = ['notifiable_type', 'notifiable_id', 'read_at'];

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
        $table = 'notifications';
        $indexName = 'notifications_notifiable_read_at_index';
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
