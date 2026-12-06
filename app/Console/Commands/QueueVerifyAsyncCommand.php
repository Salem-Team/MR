<?php

namespace App\Console\Commands;

use App\Jobs\QueueVerifyTestJob;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Phase 2: Verify queue is async — dispatch a test job and confirm it is queued (not run in request).
 * Run: php artisan queue:verify-async
 * Then run worker: php artisan queue:work redis --once (to process the job and set cache).
 * If connection is sync, job runs in same process; if redis/database, job is queued.
 */
class QueueVerifyAsyncCommand extends Command
{
    protected $signature = 'queue:verify-async
                            {--wait=0 : Seconds to wait for worker to process (0 = only check connection)}';

    protected $description = 'Verify jobs are queued (not executed in request); optional wait for worker';

    public function handle(): int
    {
        $driver = config('queue.default');

        if ($driver === 'sync') {
            $this->error('QUEUE_CONNECTION is "sync". Jobs run in the same request. Set to "redis" or "database" for async.');

            return self::FAILURE;
        }

        $this->info("Queue connection: {$driver} (async driver)");

        $token = Str::random(8);
        $cacheKey = 'queue_verify_async_'.$token;

        Cache::forget($cacheKey);
        QueueVerifyTestJob::dispatch($token);

        $this->line("Dispatched QueueVerifyTestJob (token: {$token}).");

        $wait = (int) $this->option('wait');
        if ($wait > 0) {
            $this->line("Waiting {$wait}s for worker to process...");
            $deadline = time() + $wait;
            while (time() < $deadline) {
                if (Cache::get($cacheKey)) {
                    $this->info('Worker processed the job (cache key set). Queue is async.');
                    Cache::forget($cacheKey);

                    return self::SUCCESS;
                }
                sleep(1);
            }
            $this->warn('Worker did not process job within timeout. Ensure: php artisan queue:work redis');

            return self::FAILURE;
        }

        $this->info('Job was dispatched to queue (not run in this request). To confirm worker processing:');
        $this->line('  1. Run: php artisan queue:work redis --once');
        $this->line('  2. Re-run: php artisan queue:verify-async --wait=5');

        return self::SUCCESS;
    }
}
