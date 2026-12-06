<?php

namespace App\Services\ErpBrain;

use Illuminate\Support\Facades\Artisan;

/**
 * Phase 7 — Automated Testing Engine.
 * Runs PHPUnit and finance:audit to simulate validation and detect failures.
 */
class AutomatedTestingEngine
{
    public function run(): array
    {
        $results = [
            'finance_audit' => $this->runFinanceAudit(),
            'phpunit' => $this->runPhpUnit(),
        ];

        return $results;
    }

    protected function runFinanceAudit(): array
    {
        try {
            Artisan::call('finance:audit', ['--report' => true]);
            $output = trim(Artisan::output());
            $exitCode = Artisan::call('finance:audit');

            return [
                'ok' => $exitCode === 0,
                'output' => $output,
                'exit_code' => $exitCode,
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    protected function runPhpUnit(): array
    {
        try {
            // Run a subset of tests to avoid long runs; full suite can be run manually
            $exitCode = Artisan::call('test', [
                '--testsuite' => 'Feature',
                '--filter' => 'AccountingWorkflow|FinanceEndpoints|RbacRouteProtection',
            ]);
            $output = trim(Artisan::output());

            return [
                'ok' => $exitCode === 0,
                'output' => strlen($output) > 500 ? substr($output, 0, 500).'...' : $output,
                'exit_code' => $exitCode,
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }
}
