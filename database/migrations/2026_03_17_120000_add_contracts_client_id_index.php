<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Index for contracts list filtered by client_id (high concurrency).
     */
    public function up(): void
    {
        if (! Schema::hasTable('contracts')) {
            return;
        }
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'sqlite') {
            DB::statement('CREATE INDEX IF NOT EXISTS contracts_client_id_index ON contracts (client_id)');

            return;
        }
        try {
            Schema::table('contracts', function (Blueprint $table) {
                $table->index('client_id', 'contracts_client_id_index');
            });
        } catch (\Throwable $e) {
            if (! str_contains($e->getMessage(), 'already exists') && ! str_contains($e->getMessage(), 'Duplicate')) {
                throw $e;
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('contracts')) {
            return;
        }
        try {
            Schema::table('contracts', function (Blueprint $table) {
                $table->dropIndex('contracts_client_id_index');
            });
        } catch (\Throwable $e) {
            if (! str_contains($e->getMessage(), "doesn't exist")) {
                throw $e;
            }
        }
    }
};
