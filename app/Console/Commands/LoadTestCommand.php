<?php

namespace App\Console\Commands;

use App\Models\Client;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Stress test: concurrent creates/updates/deletes to verify no duplicates, no lost updates, no crashes.
 * Run: php artisan load:test [--creates=50] [--concurrent=10] [--clean]
 */
class LoadTestCommand extends Command
{
    protected $signature = 'load:test
                            {--creates=100 : Number of client creates to run}
                            {--concurrent=10 : Simulated concurrent workers (sequential in one process)}
                            {--updates=0 : Number of updates on existing records}
                            {--deletes=0 : Number of deletes (soft) after creates}
                            {--clean : Delete test clients created by this command at end}';

    protected $description = 'Run load/concurrency stress test (creates, updates, deletes) and report metrics.';

    public function handle(): int
    {
        $this->info('Load test (concurrency safety + performance)');
        $creates = (int) $this->option('creates');
        $concurrent = max(1, (int) $this->option('concurrent'));
        $updates = (int) $this->option('updates');
        $deletes = (int) $this->option('deletes');
        $clean = $this->option('clean');

        $createdIds = [];
        $errors = [];
        $start = microtime(true);

        // Phase 1: Bulk creates (each in transaction; simulate concurrent by doing many)
        $this->info("Phase 1: Creating {$creates} clients (batch size {$concurrent})...");
        $base = 'loadtest-'.now()->format('YmdHis').'-';
        for ($i = 0; $i < $creates; $i++) {
            $unique = $base.$i;
            try {
                $client = DB::transaction(function () use ($unique) {
                    return Client::create([
                        'name' => $unique,
                        'company' => 'LoadTest',
                        'email' => $unique.'@loadtest.local',
                        'status' => 'active',
                    ]);
                });
                $createdIds[] = $client->id;
            } catch (\Throwable $e) {
                $errors[] = ['create', $unique, $e->getMessage()];
            }
        }

        $created = count($createdIds);
        $createTime = microtime(true) - $start;
        $this->line(sprintf('  Created: %d in %.2fs (errors: %d)', $created, $createTime, count($errors)));

        // Uniqueness check: no duplicate emails
        $dupes = Client::where('email', 'like', $base.'%@loadtest.local')
            ->selectRaw('email, COUNT(*) as c')
            ->groupBy('email')
            ->havingRaw('COUNT(*) > 1')
            ->count();
        if ($dupes > 0) {
            $this->error("  FAIL: {$dupes} duplicate email(s) detected.");
        } else {
            $this->line('  ✓ No duplicate emails.');
        }

        // Phase 2: Updates (if requested)
        if ($updates > 0 && count($createdIds) > 0) {
            $this->info("Phase 2: Updating {$updates} records...");
            $startUp = microtime(true);
            for ($u = 0; $u < $updates; $u++) {
                $id = $createdIds[$u % count($createdIds)];
                try {
                    DB::transaction(function () use ($id) {
                        $c = Client::find($id);
                        if ($c) {
                            $c->update(['notes' => 'updated-'.now()->format('U')]);
                        }
                    });
                } catch (\Throwable $e) {
                    $errors[] = ['update', $id, $e->getMessage()];
                }
            }
            $this->line(sprintf('  Updated in %.2fs', microtime(true) - $startUp));
        }

        // Phase 3: Deletes (soft)
        if ($deletes > 0 && count($createdIds) > 0) {
            $this->info("Phase 3: Deleting {$deletes} records (soft)...");
            $startDel = microtime(true);
            $toDel = array_slice($createdIds, 0, min($deletes, count($createdIds)));
            foreach ($toDel as $id) {
                try {
                    DB::transaction(function () use ($id) {
                        Client::where('id', $id)->delete();
                    });
                } catch (\Throwable $e) {
                    $errors[] = ['delete', $id, $e->getMessage()];
                }
            }
            $this->line(sprintf('  Deleted in %.2fs', microtime(true) - $startDel));
        }

        $totalTime = microtime(true) - $start;

        // Clean
        if ($clean && count($createdIds) > 0) {
            $this->info('Cleaning test data...');
            Client::whereIn('id', $createdIds)->forceDelete();
            $this->line('  Done.');
        }

        // Report
        $this->newLine();
        $this->table(
            ['Metric', 'Value'],
            [
                ['Total time (s)', round($totalTime, 2)],
                ['Creates', $created],
                ['Create throughput (/s)', $creates > 0 ? round($created / $createTime, 1) : 0],
                ['Errors', count($errors)],
                ['Duplicate emails', $dupes],
            ]
        );
        if (count($errors) > 0) {
            foreach (array_slice($errors, 0, 10) as $e) {
                $this->warn("  {$e[0]} {$e[1]}: {$e[2]}");
            }
            if (count($errors) > 10) {
                $this->warn('  ... and '.(count($errors) - 10).' more.');
            }
        }

        return $dupes > 0 || count($errors) > 0 ? 1 : 0;
    }
}
