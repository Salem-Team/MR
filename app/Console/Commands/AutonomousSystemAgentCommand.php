<?php

namespace App\Console\Commands;

use App\Services\AutonomousSystem\AutonomousSystemAgent;
use Illuminate\Console\Command;

/**
 * Phase 12 — Run the AI Autonomous System Agent (full cycle or monitor-only).
 */
class AutonomousSystemAgentCommand extends Command
{
    protected $signature = 'autonomous-system:run
                            {--monitor-only : Only collect metrics, do not run detection/repair/insights}
                            {--tests : Run smoke tests after cycle}
                            {--mock-data : Generate mock data (non-production only)}';

    protected $description = 'Run the Autonomous System Agent: monitor, detect, repair, optimize, insights.';

    public function handle(AutonomousSystemAgent $agent): int
    {
        if ($this->option('monitor-only')) {
            $results = $agent->runMonitorOnly();
            $this->info('Monitoring completed. Metrics collected: '.count($results['monitoring'] ?? []));

            return self::SUCCESS;
        }

        $runTests = $this->option('tests');
        $mockData = $this->option('mock-data') && ! app()->environment('production');

        $this->info('Running full autonomous cycle...');
        $results = $agent->runFullCycle($runTests, $mockData);

        $this->table(
            ['Component', 'Status'],
            [
                ['Monitoring', count($results['monitoring'] ?? []).' metrics'],
                ['Error detection', count($results['error_detection'] ?? []).' issues'],
                ['Accounting', isset($results['accounting']['journal_balance_ok']) ? ($results['accounting']['journal_balance_ok'] ? 'OK' : 'Anomalies') : '—'],
                ['Security', count($results['security'] ?? []).' findings'],
                ['Repair', count($results['repair'] ?? []).' applied'],
                ['Performance', count($results['performance'] ?? []).' actions'],
                ['Insights', count($results['insights'] ?? []).' generated'],
            ]
        );

        if ($runTests && isset($results['tests']['success'])) {
            $this->line('Tests: '.($results['tests']['success'] ? 'PASSED' : 'FAILED'));
        }

        $this->info('Autonomous cycle completed.');

        return self::SUCCESS;
    }
}
