<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

/**
 * Automated verification: config/route/view cache, Redis, critical routes respond.
 * Use after deploy or in CI. Does not require login credentials.
 */
class DeployVerifyCommand extends Command
{
    protected $signature = 'deploy:verify
                            {--url= : Base URL to ping (e.g. http://127.0.0.1:8000)}
                            {--skip-http : Do not HTTP ping}';

    protected $description = 'Verify deploy: config/route/view cache, Redis, optional HTTP /ping';

    public function handle(): int
    {
        $fail = 0;

        $this->info('System verification');

        // Managed ROOTK tenants intentionally keep config uncached so branding sync stays live.
        $managedRootk = File::isFile(base_path('.rootk/tenant.env'))
            || File::isFile(base_path('.rootk/branding.json'));
        $configCached = File::isFile(base_path('bootstrap/cache/config.php'));
        if ($managedRootk && ! $configCached) {
            $this->line('  ✓ live config enabled for managed ROOTK tenant');
        } elseif (! $managedRootk && $configCached) {
            $this->line('  ✓ config cache present');
        } else {
            $this->error($managedRootk
                ? '  ✗ managed ROOTK tenant has a stale config cache (run: php artisan config:clear)'
                : '  ✗ config cache missing (run: php artisan config:cache)');
            $fail++;
        }

        // Route cache
        $routeFiles = File::glob(base_path('bootstrap/cache/routes-*.php'));
        if (! empty($routeFiles)) {
            $this->line('  ✓ route cache present');
        } else {
            $this->error('  ✗ route cache missing (run: php artisan route:cache)');
            $fail++;
        }

        // View cache dir
        if (File::isDirectory(storage_path('framework/views')) && File::isWritable(storage_path('framework/views'))) {
            $this->line('  ✓ view cache directory writable');
        } else {
            $this->error('  ✗ storage/framework/views missing or not writable');
            $fail++;
        }

        // Redis (when used)
        $cacheStore = Config::get('cache.default');
        $sessionDriver = Config::get('session.driver');
        $queueConn = Config::get('queue.default');
        $usesRedis = in_array($cacheStore, ['redis', 'redis_file_failover'], true)
            || $sessionDriver === 'redis'
            || $queueConn === 'redis';

        if ($usesRedis) {
            try {
                \Illuminate\Support\Facades\Redis::connection()->ping();
                $this->line('  ✓ Redis connection OK');
            } catch (\Throwable $e) {
                $this->error('  ✗ Redis failed: '.$e->getMessage());
                $fail++;
            }

            if (in_array($cacheStore, ['redis', 'redis_file_failover'], true)) {
                try {
                    $key = '_system_verify_'.bin2hex(random_bytes(4));
                    Cache::store('redis')->put($key, 'ok', 10);
                    $got = Cache::store('redis')->get($key);
                    Cache::store('redis')->forget($key);
                    if ($got === 'ok') {
                        $this->line('  ✓ Cache read/write OK');
                    } else {
                        $this->error('  ✗ Cache read/write failed');
                        $fail++;
                    }
                } catch (\Throwable $e) {
                    $this->error('  ✗ Cache test failed: '.$e->getMessage());
                    $fail++;
                }
            }
        }

        // HTTP ping (optional)
        if (! $this->option('skip-http') && $this->option('url')) {
            $baseUrl = rtrim($this->option('url'), '/');
            $pingUrl = $baseUrl.'/ping';
            try {
                $response = Http::timeout(5)->get($pingUrl);
                if ($response->successful()) {
                    $this->line('  ✓ GET '.$pingUrl.' → '.$response->status());
                } else {
                    $this->error('  ✗ GET '.$pingUrl.' → '.$response->status());
                    $fail++;
                }
            } catch (\Throwable $e) {
                $this->error('  ✗ HTTP ping failed: '.$e->getMessage());
                $fail++;
            }
        } elseif (! $this->option('skip-http')) {
            $this->comment('  ○ Skip HTTP (provide --url=http://... to test /ping)');
        }

        $this->newLine();
        if ($fail > 0) {
            $this->error("Verification failed: {$fail} error(s).");

            return self::FAILURE;
        }
        $this->info('All checks passed.');

        return self::SUCCESS;
    }
}
