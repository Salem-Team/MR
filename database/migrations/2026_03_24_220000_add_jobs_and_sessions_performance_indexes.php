<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Queue polling (database driver) and DB session driver listing / garbage collection.
     */
    public function up(): void
    {
        if (Schema::hasTable('jobs')) {
            try {
                Schema::table('jobs', function (Blueprint $table) {
                    $table->index(['queue', 'reserved_at'], 'jobs_queue_reserved_at_index');
                });
            } catch (\Throwable $e) {
                if (! str_contains($e->getMessage(), 'already exists') && ! str_contains($e->getMessage(), 'Duplicate')) {
                    throw $e;
                }
            }
        }

        if (Schema::hasTable('sessions')) {
            try {
                Schema::table('sessions', function (Blueprint $table) {
                    $table->index(['user_id', 'last_activity'], 'sessions_user_id_last_activity_index');
                });
            } catch (\Throwable $e) {
                if (! str_contains($e->getMessage(), 'already exists') && ! str_contains($e->getMessage(), 'Duplicate')) {
                    throw $e;
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('jobs')) {
            try {
                Schema::table('jobs', function (Blueprint $table) {
                    $table->dropIndex('jobs_queue_reserved_at_index');
                });
            } catch (\Throwable) {
            }
        }

        if (Schema::hasTable('sessions')) {
            try {
                Schema::table('sessions', function (Blueprint $table) {
                    $table->dropIndex('sessions_user_id_last_activity_index');
                });
            } catch (\Throwable) {
            }
        }
    }
};
