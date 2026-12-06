<?php

namespace App\Jobs;

use App\Services\Dashboard\TenantWorkCounterRebuildService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RebuildTenantWorkCountersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public int $tenantId
    ) {}

    public function handle(TenantWorkCounterRebuildService $rebuild): void
    {
        if ($this->tenantId <= 0) {
            return;
        }
        $rebuild->rebuildTenant($this->tenantId);
    }
}
