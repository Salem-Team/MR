<?php

namespace App\Jobs;

use App\Services\Dashboard\DashboardFinancialRollupService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Recomputes tenant-wide daily invoice/payment aggregates for dashboard charts (background).
 */
class RebuildDashboardFinancialRollupsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 180;

    public function __construct(
        public ?int $historyDays = null
    ) {}

    public function handle(DashboardFinancialRollupService $service): void
    {
        $service->rebuild($this->historyDays);
    }
}
