<?php

namespace App\Console\Commands;

use App\Services\ErpBrain\ErpBrainOrchestrator;
use Illuminate\Console\Command;

/**
 * Global AI ERP Brain — run full cycle (health, audit, accounting, integrity, testing).
 */
class ErpBrainRunCommand extends Command
{
    protected $signature = 'erp-brain:run
                            {--health-only : Run only health monitoring}
                            {--accounting-only : Run only accounting intelligence}';

    protected $description = 'Run the Global AI ERP Brain (monitor, audit, and validate the platform)';

    public function handle(ErpBrainOrchestrator $orchestrator): int
    {
        if ($this->option('health-only')) {
            $this->info('Running health check only...');
            $result = $orchestrator->runHealthOnly();
            $this->table(
                ['Key', 'Value'],
                collect($result)->map(fn ($v, $k) => [$k, is_array($v) ? json_encode($v) : $v])->toArray()
            );

            return self::SUCCESS;
        }

        if ($this->option('accounting-only')) {
            $this->info('Running accounting intelligence only...');
            $result = $orchestrator->runAccountingOnly();
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $this->info('Global AI ERP Brain — starting full cycle...');
        $result = $orchestrator->runFullCycle();
        $this->info('Cycle completed. Run ID: '.($result['run_id'] ?? 'N/A'));
        $this->info('Checks passed: '.($result['checks_passed'] ?? 0).', failed: '.($result['checks_failed'] ?? 0));

        return ($result['checks_failed'] ?? 0) > 0 ? self::FAILURE : self::SUCCESS;
    }
}
