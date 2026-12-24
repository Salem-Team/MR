<?php

declare(strict_types=1);

namespace App\Console\Commands\Platform;

use App\Models\Platform\PlatformAdmin;
use App\Services\Platform\TenantProvisioner;
use App\Support\Platform\Tenancy;
use Illuminate\Console\Command;

class InstallPlatformCommand extends Command
{
    protected $signature = 'platform:install {--email=admin@crm.com} {--password=password}';

    protected $description = 'Create the tenant registry and the first admin of the panel';

    public function handle(TenantProvisioner $provisioner): int
    {
        if (! Tenancy::enabled()) {
            $this->error('Set PLATFORM_ADMIN_DOMAIN and PLATFORM_APEX in .env first.');

            return self::FAILURE;
        }

        $provisioner->createDatabase((string) config('database.connections.platform.database'));
        $this->call('tenants:update');

        $admin = PlatformAdmin::query()->firstOrCreate(['email' => $this->option('email')], [
            'name' => 'مدير المنصة',
            'password' => $this->option('password'),
            // This panel opens every customer's system: a password known outside it only survives the first login.
            'must_change_password' => ! app()->isLocal(),
        ]);
        $this->info($admin->wasRecentlyCreated ? "Admin {$admin->email} created." : "Admin {$admin->email} already exists; password unchanged.");
        $this->line('Panel: '.config('platform.url_scheme').'://'.config('platform.admin_domain').(config('platform.url_port') ? ':'.config('platform.url_port') : ''));

        return self::SUCCESS;
    }
}
