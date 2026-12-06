<?php

namespace App\Console\Commands;

use App\Services\AiErpBrain\AiErpBrainService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Global AI ERP Brain — Run full monitoring cycle.
 * Schedule this command (e.g. every 15 minutes) for continuous monitoring.
 */
class AiErpBrainCommand extends Command
{
    protected $signature = 'ai-erp-brain:run
                            {--no-alerts : Run checks but do not create new alerts}
                            {--dashboard : Output summary for dashboard cache}';

    protected $description = 'Run AI ERP Brain: health, module audit, accounting, data integrity, and record alerts';

    public function handle(AiErpBrainService $brain): int
    {
        $this->info('AI ERP Brain — starting full cycle...');

        $summary = $brain->run();

        if ($this->option('dashboard')) {
            Cache::put('ai_erp_brain_last_summary', $summary, now()->addHours(1));
        } else {
            Cache::put('ai_erp_brain_last_summary', $summary, now()->addMinutes(15));
        }

        if (! empty($summary['error'])) {
            $this->error('Brain run failed: '.$summary['error']);

            return self::FAILURE;
        }

        $alerts = $summary['alerts_created'] ?? 0;
        if ($alerts > 0) {
            $this->warn("Created {$alerts} alert(s). Review the AI Brain dashboard.");
        } else {
            $this->info('All checks completed. No new alerts.');
        }

        return self::SUCCESS;
    }
}
