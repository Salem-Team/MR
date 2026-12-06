<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * Export changed records from local DB and push to production sync API.
 * Safe: only sends inserts/updates; production never accepts deletes.
 */
class DbSyncToProductionCommand extends Command
{
    protected $signature = 'db:sync-to-production
                            {--dry-run : Show what would be sent without sending}
                            {--since= : Only rows updated_at after this (Y-m-d H:i:s)}
                            {--tables= : Comma-separated table names (default: from config sync.allowed_tables)}';

    protected $description = 'Sync local DB changes to production via secure API (no direct DB connection).';

    private string $lastSyncFile;

    public function __construct()
    {
        parent::__construct();
        $this->lastSyncFile = storage_path('app/last_sync_time.txt');
    }

    public function handle(): int
    {
        $url = config('sync.production_url');
        $secret = config('sync.secret');

        if (empty($url) || empty($secret)) {
            $this->error('Set SYNC_PRODUCTION_URL and SYNC_SECRET (or sync.production_url and sync.secret) for the production endpoint and token.');

            return self::FAILURE;
        }

        $tables = $this->getTablesToSync();
        if (empty($tables)) {
            $this->warn('No tables allowed for sync. Set SYNC_ALLOWED_TABLES on production and use --tables here if needed.');

            return self::SUCCESS;
        }

        $since = $this->option('since') ?: $this->getLastSyncTime();
        $payload = $this->buildPayload($tables, $since);

        $totalRows = 0;
        foreach ($payload as $rows) {
            $totalRows += count($rows);
        }

        if ($totalRows === 0) {
            $this->info('No changes to sync.');

            return self::SUCCESS;
        }

        $this->info("Would send {$totalRows} row(s) across ".count($payload).' table(s).');

        if ($this->option('dry-run')) {
            $this->table(['Table', 'Rows'], collect($payload)->map(fn ($rows, $table) => [$table, count($rows)])->values()->all());

            return self::SUCCESS;
        }

        $response = Http::withHeaders([
            'X-Internal-Sync-Token' => $secret,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ])->post(rtrim($url, '/').'/api/internal/sync', [
            'dry_run' => false,
            'payload' => $payload,
        ]);

        if (! $response->successful()) {
            $this->error('Sync failed: '.$response->status().' '.$response->body());

            return self::FAILURE;
        }

        $data = $response->json();
        $this->info($data['message'] ?? 'Sync completed.');
        if (! empty($data['report']['errors'])) {
            foreach ($data['report']['errors'] as $err) {
                $this->warn($err);
            }
        }
        if (! empty($data['report']['conflicts'])) {
            foreach ($data['report']['conflicts'] as $c) {
                $this->warn('Conflict: '.json_encode($c));
            }
        }

        $this->setLastSyncTime($since ?: now()->subHour()->format('Y-m-d H:i:s'));

        return self::SUCCESS;
    }

    private function getTablesToSync(): array
    {
        $tablesOption = $this->option('tables');
        if ($tablesOption) {
            return array_filter(array_map('trim', explode(',', $tablesOption)));
        }

        return config('sync.allowed_tables', []);
    }

    private function getLastSyncTime(): ?string
    {
        if (! is_file($this->lastSyncFile)) {
            return now()->subDay()->format('Y-m-d H:i:s');
        }
        $t = trim(file_get_contents($this->lastSyncFile));

        return $t !== '' ? $t : now()->subDay()->format('Y-m-d H:i:s');
    }

    private function setLastSyncTime(string $time): void
    {
        $dir = dirname($this->lastSyncFile);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($this->lastSyncFile, $time);
    }

    private function buildPayload(array $tables, ?string $since): array
    {
        $payload = [];

        foreach ($tables as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $query = DB::table($table);
            if ($since && Schema::hasColumn($table, 'updated_at')) {
                $query->where('updated_at', '>=', $since);
            } elseif ($since && Schema::hasColumn($table, 'created_at')) {
                $query->where('created_at', '>=', $since);
            }
            $rows = $query->get()->map(fn ($row) => (array) $row)->all();
            if (! empty($rows)) {
                $payload[$table] = $rows;
            }
        }

        return $payload;
    }
}
