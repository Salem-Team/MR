<?php

declare(strict_types=1);

namespace App\Console\Commands\Platform;

use App\Models\Platform\PlatformTenant;
use App\Services\Platform\TenantProvisioner;
use App\Support\Platform\Tenancy;
use Illuminate\Console\Command;

/** Deploy step: the code is shared, so this brings every tenant's database up to it, whatever its plan or status. */
class UpdateTenantsCommand extends Command
{
    protected $signature = 'tenants:update';

    protected $description = 'Migrate the platform registry and every tenant database to the deployed release';

    public function handle(TenantProvisioner $provisioner): int
    {
        if (! Tenancy::enabled()) {
            $this->info('Platform is off (PLATFORM_ADMIN_DOMAIN / PLATFORM_APEX empty); nothing to update.');

            return self::SUCCESS;
        }

        $this->call('migrate', ['--database' => 'platform', '--path' => 'database/migrations/platform', '--force' => true]);

        $failed = [];
        foreach (PlatformTenant::query()->whereIn('status', ['active', 'suspended'])->cursor() as $tenant) {
            try {
                foreach ([['migrate', '--force'], ['permissions:sync'], ['cache:clear']] as $command) {
                    $provisioner->artisan($tenant, $command);
                }
                $this->info("✓ {$tenant->slug}");
            } catch (\Throwable $e) {
                // one broken tenant must not keep the others on the old schema
                $failed[] = $tenant->slug;
                $this->error("✗ {$tenant->slug}: ".$e->getMessage());
            }
        }

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }
}
