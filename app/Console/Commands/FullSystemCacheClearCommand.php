<?php

namespace App\Console\Commands;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Services\RbacCacheService;
use App\Support\CacheKeyRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Full system cache clear for recovery and development.
 * Use after permission/role changes, stale UI, or before verification.
 */
class FullSystemCacheClearCommand extends Command
{
    protected $signature = 'system:cache-clear
                            {--no-config : Skip config:clear}
                            {--no-route : Skip route:clear}
                            {--no-view : Skip view:clear}
                            {--no-permission : Skip permission/gate cache}
                            {--no-auth-user : Skip per-user auth cache}
                            {--all : Clear everything (default)}';

    protected $description = 'Clear all backend caches (config, route, view, app cache, permission gates, auth user payloads). Run after role/permission changes or when UI is stale.';

    public function handle(): int
    {
        $this->info('Clearing backend caches...');

        if (! $this->option('no-config')) {
            Artisan::call('config:clear');
            $this->line('  ✓ config:clear');
        }
        if (! $this->option('no-route')) {
            Artisan::call('route:clear');
            $this->line('  ✓ route:clear');
        }
        if (! $this->option('no-view')) {
            Artisan::call('view:clear');
            $this->line('  ✓ view:clear');
        }

        Artisan::call('cache:clear');
        $this->line('  ✓ cache:clear');

        // Remove bootstrap/cache *.tmp to avoid Windows file locks and stale package lists
        $bootstrapCache = base_path('bootstrap/cache');
        if (is_dir($bootstrapCache)) {
            $count = 0;
            foreach (glob($bootstrapCache.'/*.tmp') ?: [] as $file) {
                if (@unlink($file)) {
                    $count++;
                }
            }
            if ($count > 0) {
                $this->line('  ✓ bootstrap/cache: removed '.$count.' .tmp file(s)');
            }
        }

        if (! $this->option('no-permission')) {
            Cache::forget(CacheKeyRegistry::permissionSlugs());
            Cache::forget('app_permission_slugs');
            RbacCacheService::bumpVersion();
            $this->line('  ✓ permission/gate cache cleared (app_permission_slugs + RBAC version bumped)');
        }

        if (! $this->option('no-auth-user') && Schema::hasTable('users')) {
            $ids = User::pluck('id');
            foreach ($ids as $id) {
                HandleInertiaRequests::forgetAuthUserCache($id);
                Cache::forget(CacheKeyRegistry::authUser($id));
                Cache::forget(CacheKeyRegistry::notifications($id));
            }
            $this->line('  ✓ auth user + notifications cache cleared for '.$ids->count().' user(s)');
        }

        $this->newLine();
        $this->info('Backend cache clear complete.');
        $this->line('Frontend: visit /dev/clear-storage to clear localStorage/sessionStorage/IndexedDB, then hard reload (Ctrl+Shift+R).');
        $this->line('Build: npm run clear-cache:all && npm run build if changes still not visible.');

        return self::SUCCESS;
    }
}
