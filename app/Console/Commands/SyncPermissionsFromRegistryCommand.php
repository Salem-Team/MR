<?php

namespace App\Console\Commands;

use App\Http\Middleware\HandleInertiaRequests;
use App\Services\PermissionRegistryService;
use Illuminate\Console\Command;

/**
 * Sync permissions table from config/permissions_modules.php and ensure superadmin has all.
 * Run after adding new module keys to the config (deploy hook or CI).
 */
class SyncPermissionsFromRegistryCommand extends Command
{
    protected $signature = 'permissions:sync {--no-superadmin : Only upsert rows; do not replace superadmin role permissions}';

    protected $description = 'Upsert registry permissions, then assign every active DB permission to the superadmin role';

    public function handle(): int
    {
        $defs = PermissionRegistryService::moduleDefinitions();
        if ($defs === []) {
            $this->error('config/permissions_modules.php is missing or empty.');

            return self::FAILURE;
        }

        $map = PermissionRegistryService::syncDefinitionsToPermissions();
        $this->info('Synced '.count($map).' permission rows from registry.');

        if (! $this->option('no-superadmin')) {
            PermissionRegistryService::grantSuperAdminAllRegistryPermissions($map);
            $this->info('Superadmin role now has all active permissions in the database (registry + custom).');
        }

        PermissionRegistryService::forgetPermissionCaches();
        HandleInertiaRequests::forgetAllAuthUserCaches();

        return self::SUCCESS;
    }
}
