<?php

namespace App\Jobs;

use App\Services\Dashboard\DashboardDailyMetricsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RebuildDashboardDailyMetricsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public ?int $tenantId = null
    ) {}

    public function handle(DashboardDailyMetricsService $metrics): void
    {
        $metrics->rebuild(null, $this->tenantId);
    }
}
