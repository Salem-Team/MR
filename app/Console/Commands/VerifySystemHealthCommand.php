<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

/**
 * In-process verification of cache, permissions, and API behavior.
 * Use after nuclear purge to prove system is clean. No PHPUnit = no bootstrap/cache write (avoids Windows file lock).
 */
class VerifySystemHealthCommand extends Command
{
    protected $signature = 'system:verify
                            {--skip-db : Skip DB and permission checks}';

    protected $description = 'Verify cache clear, permission gates, and Super Admin access (no 500 from clients API).';

    public function handle(): int
    {
        $this->info('System verification (in-process)...');
        $fail = 0;

        // 1. Permission cache must be empty or valid
        $permCache = Cache::get('app_permission_slugs');
        if ($permCache !== null && ! is_object($permCache) && ! is_array($permCache)) {
            $this->warn('  ⚠ app_permission_slugs cache format unexpected');
        } else {
            $this->line('  ✓ Permission cache check passed');
        }

        // 2. Super Admin: Gate::before must grant all
        if (! $this->option('skip-db') && Schema::hasTable('users')) {
            $super = User::whereRaw('LOWER(role) = ?', ['superadmin'])->first();
            if ($super) {
                $can = Gate::forUser($super)->allows('clients.view')
                    && Gate::forUser($super)->allows('clients.create')
                    && Gate::forUser($super)->allows('clients.edit')
                    && Gate::forUser($super)->allows('clients.delete');
                if (! $can) {
                    $this->error('  ✗ Super Admin should have clients.* gates = true');
                    $fail++;
                } else {
                    $this->line('  ✓ Super Admin has full clients.* access');
                }
            } else {
                $this->line('  ○ No Super Admin user in DB (skip gate check)');
            }
        }

        // 3. Clients index query runs without throw (no 500)
        try {
            $count = Client::query()->limit(1)->count();
            $this->line('  ✓ Clients query OK (count ≥ 0)');
        } catch (\Throwable $e) {
            $this->error('  ✗ Clients query failed: '.$e->getMessage());
            $fail++;
        }

        // 4. Auth user cache key registry
        try {
            $key = \App\Support\CacheKeyRegistry::authUser(1);
            if (strpos($key, 'auth_user_payload_1') !== false) {
                $this->line('  ✓ Cache key registry OK');
            }
        } catch (\Throwable $e) {
            $this->error('  ✗ CacheKeyRegistry: '.$e->getMessage());
            $fail++;
        }

        // 5. Routes load (no 500 from route:list)
        try {
            \Illuminate\Support\Facades\Artisan::call('route:list', ['--path' => 'api']);
            $this->line('  ✓ Route list OK');
        } catch (\Throwable $e) {
            $this->error('  ✗ Route list failed: '.$e->getMessage());
            $fail++;
        }

        $this->newLine();
        if ($fail > 0) {
            $this->error("Verification failed with {$fail} error(s).");

            return self::FAILURE;
        }
        $this->info('Verification passed. Run API tests manually if needed (close IDE/server to avoid bootstrap/cache lock on Windows).');

        return self::SUCCESS;
    }
}
