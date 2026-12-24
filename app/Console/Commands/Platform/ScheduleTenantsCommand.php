<?php

declare(strict_types=1);

namespace App\Console\Commands\Platform;

use App\Models\Platform\PlatformTenant;
use App\Services\Platform\TenantProvisioner;
use App\Support\Platform\Tenancy;
use Illuminate\Console\Command;

class ScheduleTenantsCommand extends Command
{
    protected $signature = 'tenants:schedule';

    protected $description = 'Run the scheduler inside every open tenant, and finish interrupted setups';

    public function handle(TenantProvisioner $provisioner): int
    {
        // A server deploy restarts PHP and cuts a setup that is running: finish it, every step can be repeated.
        PlatformTenant::query()->where('status', 'provisioning')->where('updated_at', '<', now()->subMinutes(10))->get()->each($provisioner->provision(...));

        // shortcut: one after another; run a few in parallel once the tenants no longer fit in a minute
        foreach (PlatformTenant::query()->where('status', 'active')->get()->filter(Tenancy::isOpen(...)) as $tenant) {
            try {
                $provisioner->artisan($tenant, ['schedule:run']);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return self::SUCCESS;
    }
}
