<?php

namespace App\Services\AutonomousSystem;

use Illuminate\Support\Facades\Artisan;

/**
 * Phase 3 — Automated Test Runner (orchestrates existing test suite)
 * Runs PHPUnit tests for API, CRUD, accounting, permissions. Does not generate new test files by default.
 */
class TestGeneratorEngine
{
    public function run(array $options = []): array
    {
        $filter = $options['filter'] ?? null;
        $result = ['passed' => 0, 'failed' => 0, 'output' => '', 'success' => false];

        try {
            $args = ['--no-interaction' => true];
            if ($filter) {
                $args['--filter'] = $filter;
            }
            $exitCode = Artisan::call('test', $args);
            $output = Artisan::output();
            $result['output'] = $output;
            $result['success'] = $exitCode === 0;
            // Parse basic counts from output if possible
            if (preg_match('/(\d+) passed/', $output, $m)) {
                $result['passed'] = (int) $m[1];
            }
            if (preg_match('/(\d+) failed/', $output, $m)) {
                $result['failed'] = (int) $m[1];
            }
        } catch (\Throwable $e) {
            $result['output'] = $e->getMessage();
            $result['success'] = false;
        }

        return $result;
    }

    /** Run a quick smoke test subset. */
    public function runSmokeTests(): array
    {
        return $this->run(['filter' => 'ExampleTest|LoginTest|LoginFlowTest']);
    }
}
