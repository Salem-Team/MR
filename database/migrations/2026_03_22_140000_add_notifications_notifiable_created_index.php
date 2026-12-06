<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Speeds up per-user notification lists ordered by created_at (panel + history).
     */
    public function up(): void
    {
        $indexName = 'notifications_notifiable_created_at_index';
        $table = 'notifications';
        $columns = ['notifiable_type', 'notifiable_id', 'created_at'];

        if (Schema::getConnection()->getDriverName() === 'sqlite') {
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
        try {
            Schema::table('notifications', function (Blueprint $table) {
                $table->dropIndex('notifications_notifiable_created_at_index');
            });
        } catch (\Throwable) {
            //
        }
    }
};
