<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\SidebarNavHttpVerifier;
use App\Support\SidebarNavRouteVerifier;
use App\Support\WebPush\WebPushVapidBootstrap;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Redis;

/**
 * Strict production verification: config/route/view cache, Redis, drivers, permissions.
 * Run on server after deployment. Exit 0 only when all checks pass.
 */
class ProductionVerifyCommand extends Command
{
    protected $signature = 'production:verify
                            {--skip-redis : Do not fail if Redis unreachable}
                            {--strict-drivers : Fail when cache/session/queue are not redis in production}
                            {--sidebar-http : Force sidebar HTTP+Inertia check (needs SIDEBAR_VERIFY_USER_EMAIL)}
                            {--skip-sidebar-http : Skip sidebar HTTP+Inertia (including production auto-run when email is set)}';

    protected $description = 'Verify production readiness: caches, Redis, drivers, sidebar routes, optional full sidebar HTTP+Inertia';

    public function handle(): int
    {
        $this->info('Production verification (strict mode)');
        $fail = 0;

        // 1. Managed ROOTK tenants intentionally keep config uncached for live branding sync.
        $configPath = base_path('bootstrap/cache/config.php');
        $managedRootk = File::isFile(base_path('.rootk/tenant.env'))
            || File::isFile(base_path('.rootk/branding.json'));
        $configCached = File::isFile($configPath) && File::isReadable($configPath);
        if ($managedRootk && ! $configCached) {
            $this->line('  ✓ live config enabled for managed ROOTK tenant');
        } elseif (! $managedRootk && $configCached) {
            $this->line('  ✓ config:cache applied');
        } else {
            $this->error($managedRootk
                ? '  ✗ managed ROOTK tenant has stale config cache; run config:clear'
                : '  ✗ config:cache not applied (missing or unreadable bootstrap/cache/config.php)');
            $fail++;
        }

        // 2. Route cache (Laravel writes routes-v*.php)
        $bootstrapCache = base_path('bootstrap/cache');
        $routeFiles = File::glob($bootstrapCache.'/routes-*.php');
        if (! empty($routeFiles)) {
            $this->line('  ✓ route:cache applied');
        } else {
            $this->error('  ✗ route:cache not applied (no routes-*.php in bootstrap/cache)');
            $fail++;
        }

        // 3. View cache directory
        $viewPath = storage_path('framework/views');
        if (File::isDirectory($viewPath) && File::isWritable($viewPath)) {
            $this->line('  ✓ view cache directory writable');
        } else {
            $this->error('  ✗ storage/framework/views missing or not writable');
            $fail++;
        }

        // 4. Bootstrap cache writable
        if (File::isDirectory($bootstrapCache) && File::isWritable($bootstrapCache)) {
            $this->line('  ✓ bootstrap/cache writable');
        } else {
            $this->error('  ✗ bootstrap/cache not writable');
            $fail++;
        }

        // 4a. Frontend build artifacts + service worker
        $manifestPath = public_path('build/manifest.json');
        if (File::isFile($manifestPath) && File::isReadable($manifestPath)) {
            $this->line('  ✓ public/build/manifest.json exists');
        } else {
            $this->error('  ✗ public/build/manifest.json missing or unreadable (run npm run build)');
            $fail++;
        }
        $hotPath = public_path('hot');
        if (File::isFile($hotPath)) {
            $this->error('  ✗ public/hot exists — Laravel may load Vite dev server instead of build (blank UI). Delete hot and deploy public/build.');
            $fail++;
        } else {
            $this->line('  ✓ no public/hot (using Vite build)');
        }
        $swOfflinePath = public_path('sw-offline.js');
        if (File::isFile($swOfflinePath) && File::isReadable($swOfflinePath)) {
            $swBody = File::get($swOfflinePath);
            if (str_contains($swBody, 'build-assets-passthrough') || (str_contains($swBody, '/build/') && str_contains($swBody, 'pathname.startsWith'))) {
                $this->line('  ✓ sw-offline.js: /build/ passthrough (Vite chunks not cached by SW)');
            } else {
                $this->line('  ○ sw-offline.js found (policy markers not detected)');
            }
        } else {
            $this->line('  ○ sw-offline.js not found (offline mode disabled)');
        }

        // 4b. APP_ENV and APP_DEBUG (production must have env=production, debug=false)
        $appEnv = Config::get('app.env');
        $appDebug = Config::get('app.debug');
        $appUrl = (string) Config::get('app.url', '');
        $sessionSecure = Config::get('session.secure');
        $sanctumStateful = (string) env('SANCTUM_STATEFUL_DOMAINS', '');
        if ($appEnv === 'production') {
            if ($appDebug === true) {
                $this->error('  ✗ APP_DEBUG must be false in production');
                $fail++;
            } else {
                $this->line('  ✓ APP_DEBUG=false');
            }
            if ($appUrl === '' || ! str_starts_with($appUrl, 'https://')) {
                $this->error('  ✗ APP_URL must be https://... in production');
                $fail++;
            } else {
                $this->line("  ✓ APP_URL={$appUrl}");
            }
            if ($sessionSecure !== true) {
                $this->error('  ✗ SESSION_SECURE_COOKIE should resolve to true in production');
                $fail++;
            } else {
                $this->line('  ✓ SESSION_SECURE_COOKIE=true');
            }
            if ($appUrl !== '') {
                $host = (string) parse_url($appUrl, PHP_URL_HOST);
                if ($host !== '' && $sanctumStateful !== '' && ! str_contains($sanctumStateful, $host)) {
                    $this->error("  ✗ SANCTUM_STATEFUL_DOMAINS does not include APP_URL host ({$host})");
                    $fail++;
                } else {
                    $this->line('  ✓ SANCTUM_STATEFUL_DOMAINS includes app host');
                }
            }
            $this->line('  ✓ APP_ENV=production');
        } else {
            $this->line("  ○ APP_ENV={$appEnv} (strict production checks skipped)");
        }

        // Web Push / VAPID (إشعارات المتصفح) — تحذير فقط (لا يفشل التحقق)
        $vapidPub = (string) Config::get('webpush.vapid.public_key', '');
        if ($vapidPub === '') {
            $jsonPath = WebPushVapidBootstrap::storagePath();
            $hasFile = File::isReadable($jsonPath);
            $this->warn('  ○ Web Push: لا يوجد مفتاح VAPID عام بعد الدمج — نفّذ على الخادم: php artisan webpush:generate-vapid-keys ثم config:clear');
            if (! $hasFile) {
                $this->line('    (لا يوجد ملف '.$jsonPath.')');
            }
        } else {
            $this->line('  ✓ Web Push: VAPID configured (env أو storage/app/private/webpush_vapid.json)');
        }

        // 5. Cache driver (production: must not be file when strict; redis or redis_file_failover OK)
        $cacheStore = Config::get('cache.default');
        $cacheOk = in_array($cacheStore, ['redis', 'redis_file_failover'], true);
        if ($this->option('strict-drivers') && config('app.env') === 'production' && ! $cacheOk) {
            $this->error('  ✗ CACHE_STORE must be redis or redis_file_failover in production (current: '.$cacheStore.')');
            $fail++;
        } else {
            $this->line("  ✓ cache store = {$cacheStore}");
        }

        // 6. Session driver
        $sessionDriver = Config::get('session.driver');
        if ($this->option('strict-drivers') && config('app.env') === 'production' && $sessionDriver === 'file') {
            $this->error('  ✗ SESSION_DRIVER=file in production (use redis)');
            $fail++;
        } else {
            $this->line("  ✓ session driver = {$sessionDriver}");
        }

        // 7. Queue connection
        $queueConn = Config::get('queue.default');
        if ($this->option('strict-drivers') && config('app.env') === 'production' && $queueConn === 'sync') {
            $this->error('  ✗ QUEUE_CONNECTION=sync in production (use redis)');
            $fail++;
        } else {
            $this->line("  ✓ queue connection = {$queueConn}");
        }

        // 8. Redis connection (when cache or session or queue use redis)
        $usesRedis = in_array($cacheStore, ['redis', 'redis_file_failover'], true)
            || in_array($sessionDriver, ['redis'], true)
            || in_array($queueConn, ['redis'], true);
        if ($usesRedis && ! $this->option('skip-redis')) {
            try {
                Redis::connection()->ping();
                $this->line('  ✓ Redis connection OK');
            } catch (\Throwable $e) {
                $this->error('  ✗ Redis connection failed: '.$e->getMessage());
                $fail++;
            }
        } elseif ($usesRedis && $this->option('skip-redis')) {
            $this->line('  ○ Redis check skipped (--skip-redis)');
        } else {
            $this->line('  ○ Redis not required by current drivers');
        }

        // 9. Cache read/write (when using redis; use 'redis' for actual read/write if store is redis_file_failover)
        if ($usesRedis && ! $this->option('skip-redis')) {
            try {
                $key = '_production_verify_'.bin2hex(random_bytes(4));
                $storeForTest = in_array($cacheStore, ['redis', 'redis_file_failover'], true) ? 'redis' : $cacheStore;
                Cache::store($storeForTest)->put($key, 'ok', 10);
                $got = Cache::store($storeForTest)->get($key);
                Cache::store($storeForTest)->forget($key);
                if ($got === 'ok') {
                    $this->line('  ✓ Cache read/write OK');
                } else {
                    $this->error('  ✗ Cache read/write failed');
                    $fail++;
                }
            } catch (\Throwable $e) {
                $this->error('  ✗ Cache read/write failed: '.$e->getMessage());
                $fail++;
            }
        }

        // 10. Sidebar GET URIs → registered routes (aligns with config/sidebar_nav_paths.php)
        $sidebarFails = SidebarNavRouteVerifier::unresolvedUris(app(Router::class));
        if ($sidebarFails !== []) {
            foreach ($sidebarFails as $line) {
                $this->error('  ✗ sidebar route: '.$line);
            }
            $fail++;
        } else {
            $count = count(config('sidebar_nav_paths.get_uris', []));
            $this->line("  ✓ sidebar GET URIs ({$count}) match registered routes");
        }

        $sidebarVerifyEmail = (string) config('sidebar_nav_paths.verify_user_email', '');
        $wantSidebarHttp = $this->option('sidebar-http')
            || (
                app()->environment('production')
                && $sidebarVerifyEmail !== ''
                && ! $this->option('skip-sidebar-http')
            );

        if ($wantSidebarHttp) {
            if ($sidebarVerifyEmail === '') {
                $this->error('  ✗ Sidebar HTTP requires SIDEBAR_VERIFY_USER_EMAIL in .env (superadmin). Use --skip-sidebar-http to skip.');
                $fail++;
            } else {
                $user = User::where('email', $sidebarVerifyEmail)->first();
                if ($user === null) {
                    $this->error("  ✗ Sidebar HTTP: no user with email {$sidebarVerifyEmail}");
                    $fail++;
                } else {
                    $n = count(config('sidebar_nav_paths.get_uris', []));
                    $this->line("  Sidebar HTTP + Inertia ({$n} URIs, {$sidebarVerifyEmail})…");
                    $httpFails = SidebarNavHttpVerifier::failedFullStackResponses(app(Kernel::class), $user);
                    if ($httpFails !== []) {
                        foreach ($httpFails as $line) {
                            $this->error('  ✗ sidebar http: '.$line);
                        }
                        $fail++;
                    } else {
                        $this->line('  ✓ sidebar HTTP 200 + Inertia shell for all URIs');
                    }
                }
            }
        } elseif (app()->environment('production') && ! $this->option('skip-sidebar-http')) {
            $this->line('  ○ sidebar HTTP+Inertia skipped (set SIDEBAR_VERIFY_USER_EMAIL for full stack check on deploy)');
        }

        $this->newLine();
        if ($fail > 0) {
            $this->error("Verification FAILED: {$fail} error(s). Fix and re-run.");

            return self::FAILURE;
        }
        $this->info('All production checks passed.');
        if (config('app.env') === 'production' && $queueConn === 'redis') {
            $this->line('  Reminder: ensure queue workers are running (e.g. <comment>php artisan queue:work redis --queue=default,notifications,low --tries=3</comment>).');
        }

        return self::SUCCESS;
    }
}
