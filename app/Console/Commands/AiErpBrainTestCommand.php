<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * Phase 7 & 12 — Automated Testing Engine & Post-Change Validation.
 * Runs feature tests, financial audit, and optional route checks.
 * Use after deployments or manually to verify system health.
 */
class AiErpBrainTestCommand extends Command
{
    protected $signature = 'ai-erp-brain:test
                            {--skip-phpunit : Do not run PHPUnit feature tests}
                            {--only-finance : Only run finance:audit}';

    protected $description = 'Run automated tests and financial audit (post-change validation)';

    public function handle(): int
    {
        $this->info('AI ERP Brain — Post-Change Validation...');

        $failures = 0;

        if (! $this->option('only-finance')) {
            if (! $this->option('skip-phpunit')) {
                $this->info('Running PHPUnit tests...');
                $exit = $this->getApplication()->find('test')->run(
                    new \Symfony\Component\Console\Input\ArrayInput(['--parallel' => false]),
                    $this->getOutput()
                );
                if ($exit !== 0) {
                    $failures++;
                    $this->error('PHPUnit reported failures.');
                }
            }
        }

        $this->info('Running financial audit (finance:audit)...');
        $exit = Artisan::call('finance:audit');
        if ($exit !== 0) {
            $failures++;
            $this->error('Financial audit failed.');
        }

        if ($failures > 0) {
            $this->error("Validation finished with {$failures} failure(s).");

            return self::FAILURE;
        }

        $this->info('All validations passed.');

        return self::SUCCESS;
    }
}
