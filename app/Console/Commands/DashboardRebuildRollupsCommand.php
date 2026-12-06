<?php

namespace App\Console\Commands;

use App\Services\Dashboard\DashboardFinancialRollupService;
use Illuminate\Console\Command;

class DashboardRebuildRollupsCommand extends Command
{
    protected $signature = 'dashboard:rebuild-rollups {--days= : Override history window (default: config dashboard.rollup_history_days)}';

    protected $description = 'Rebuild materialized dashboard_daily_rollups (invoice/payment per tenant per day)';

    public function handle(DashboardFinancialRollupService $service): int
    {
        $days = $this->option('days');
        $service->rebuild($days !== null ? (int) $days : null);
        $this->info('Dashboard financial rollups rebuilt.');

        return self::SUCCESS;
    }
}
