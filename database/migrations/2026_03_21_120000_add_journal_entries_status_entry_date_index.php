<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Speeds reports that filter posted entries by date range (P&amp;L monthly trend, GL, audit scans).
 */
return new class extends Migration
{
    private const INDEX = 'journal_entries_status_entry_date_index';

    public function up(): void
    {
        if (! Schema::hasTable('journal_entries')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::statement(
                'CREATE INDEX IF NOT EXISTS "'.self::INDEX.'" ON "journal_entries" ("status", "entry_date")'
            );

            return;
        }

        try {
            Schema::table('journal_entries', function (Blueprint $table) {
                $table->index(['status', 'entry_date'], self::INDEX);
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
        if (! Schema::hasTable('journal_entries')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS "'.self::INDEX.'"');

            return;
        }

        try {
            Schema::table('journal_entries', function (Blueprint $table) {
                $table->dropIndex(self::INDEX);
            });
        } catch (\Throwable) {
            // ignore missing index
        }
    }
};
