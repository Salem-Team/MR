<?php

declare(strict_types=1);

namespace App\Console\Commands\Platform;

use App\Models\Platform\PlatformTenant;
use Illuminate\Console\Command;

class ListTenantHostsCommand extends Command
{
    protected $signature = 'tenants:hosts';

    protected $description = 'Print every host the web server must serve, one per line (used by deployment/platform/sync-domains.sh)';

    public function handle(): int
    {
        $this->line(config('platform.admin_domain'));
        PlatformTenant::query()->orderBy('id')->each(function (PlatformTenant $t): void {
            $this->line($t->slug.'.'.config('platform.apex'));
            if ($t->domain) {
                $this->line($t->domain);
                $this->line('www.'.$t->domain);
            }
        });

        return self::SUCCESS;
    }
}
