<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use Throwable;

/**
 * Copies application data from a SQLite file (e.g. local dev) into the default MySQL connection.
 * Intended to run on the production server after uploading the .sqlite file (scp).
 */
class ImportDatabaseFromSqliteCommand extends Command
{
    protected $signature = 'db:import-from-sqlite
                            {path : Absolute path to the .sqlite file on this machine}
                            {--force : Skip confirmation (required when not interactive)}
                            {--no-backup : Skip mysqldump backup before replacing data}';

    protected $description = 'Replace MySQL data from a SQLite dump file (backup + truncate + import).';

    public function handle(): int
    {
        if (config('database.default') !== 'mysql') {
            $this->error('Default DB connection must be mysql. This command imports into MySQL only.');

            return self::FAILURE;
        }

        $path = $this->argument('path');
        if (! is_string($path) || ! is_readable($path)) {
            $this->error('SQLite file not found or not readable: '.(is_string($path) ? $path : ''));

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm(
            'This will REPLACE all MySQL data with data from the SQLite file. Continue?',
            false
        )) {
            return self::SUCCESS;
        }

        if (! $this->option('no-backup')) {
            $this->info('Creating MySQL backup (db:backup)...');
            $code = Artisan::call('db:backup', [], $this->output);
            if ($code !== 0) {
                $this->warn('db:backup did not complete cleanly; mysqldump may be missing. Continue with --no-backup if you have another backup.');
                if (! $this->option('force') && ! $this->confirm('Proceed without a fresh artisan backup?', false)) {
                    return self::FAILURE;
                }
            }
        }

        try {
            $sqlite = new PDO('sqlite:'.realpath($path));
            $sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch (Throwable $e) {
            $this->error('Cannot open SQLite: '.$e->getMessage());

            return self::FAILURE;
        }

        $sqliteTables = $this->sqliteTableNames($sqlite);
        $mysqlTables = $this->mysqlBaseTableNames();
        $tables = array_values(array_intersect($sqliteTables, $mysqlTables));
        sort($tables);

        if ($tables === []) {
            $this->error('No common tables between SQLite and MySQL. Check migrations match.');

            return self::FAILURE;
        }

        $this->info('Importing '.count($tables).' table(s) from SQLite into MySQL...');

        Schema::disableForeignKeyConstraints();
        try {
            foreach ($tables as $table) {
                DB::table($table)->truncate();
            }

            $bar = $this->output->createProgressBar(count($tables));
            $bar->start();

            foreach ($tables as $table) {
                $this->importTable($sqlite, $table);
                $bar->advance();
            }

            $bar->finish();
            $this->newLine();
        } catch (Throwable $e) {
            $this->error('Import failed: '.$e->getMessage());
            $this->line($e->getTraceAsString());

            return self::FAILURE;
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $this->info('Done. Restore from storage/app/backups/db/ if something went wrong.');
        Artisan::call('queue:restart');

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function sqliteTableNames(PDO $sqlite): array
    {
        $stmt = $sqlite->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
        if ($stmt === false) {
            return [];
        }

        return $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    }

    /**
     * @return list<string>
     */
    private function mysqlBaseTableNames(): array
    {
        $db = (string) Config::get('database.connections.mysql.database');
        $rows = DB::select(
            'SELECT TABLE_NAME AS tbl FROM information_schema.tables WHERE table_schema = ? AND table_type = ? ORDER BY TABLE_NAME',
            [$db, 'BASE TABLE']
        );

        return array_map(static fn ($r) => (string) $r->tbl, $rows);
    }

    private function importTable(PDO $sqlite, string $table): void
    {
        $mysqlCols = Schema::getColumnListing($table);
        if ($mysqlCols === []) {
            return;
        }

        $stmt = $sqlite->query('SELECT * FROM `'.str_replace('`', '``', $table).'`');
        if ($stmt === false) {
            return;
        }

        $rows = [];
        while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
            $lower = [];
            foreach ($row as $k => $v) {
                $lower[strtolower((string) $k)] = $v;
            }
            $filtered = [];
            foreach ($mysqlCols as $col) {
                $lk = strtolower($col);
                $filtered[$col] = array_key_exists($lk, $lower)
                    ? $this->normalizeValue($lower[$lk])
                    : null;
            }
            $rows[] = $filtered;
        }

        foreach (array_chunk($rows, 250) as $chunk) {
            if ($chunk !== []) {
                DB::table($table)->insert($chunk);
            }
        }
    }

    private function normalizeValue(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        return $value;
    }
}
