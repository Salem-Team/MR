<?php

namespace App\Services\ErpBrain;

use App\Models\ErpBrainAuditRun;

/**
 * Global AI ERP Brain — Orchestrator.
 * Runs all phases (health, intelligence, auditing, accounting, employee activity,
 * data integrity, testing) and records results. Used by console command and dashboard.
 */
class ErpBrainOrchestrator
{
    public function __construct(
        private ProjectIntelligenceService $intelligence,
        private SystemHealthMonitor $health,
        private ModuleAuditor $moduleAuditor,
        private AccountingIntelligence $accounting,
        private EmployeeActivityAnalyzer $employeeAnalyzer,
        private DataIntegrityGuard $dataIntegrity,
        private PerformanceOptimizer $performance,
        private AutomatedTestingEngine $testing,
        private SmartAlertService $alerts
    ) {}

    public function runFullCycle(): array
    {
        $startedAt = now();
        $results = [
            'phase1_intelligence' => $this->intelligence->getSystemModel(),
            'phase2_health' => $this->health->run(),
            'phase3_module_audit' => $this->moduleAuditor->run(),
            'phase4_accounting' => $this->accounting->run(),
            'phase5_employee_activity' => $this->employeeAnalyzer->run(),
            'phase9_data_integrity' => $this->dataIntegrity->run(),
            'phase6_performance' => $this->performance->run(),
            'phase7_testing' => $this->testing->run(),
        ];

        $checksPassed = 0;
        $checksFailed = 0;
        $this->countResults($results, $checksPassed, $checksFailed);

        $run = ErpBrainAuditRun::create([
            'type' => 'full',
            'status' => 'completed',
            'checks_passed' => $checksPassed,
            'checks_failed' => $checksFailed,
            'issues_fixed' => 0,
            'results' => $results,
            'errors' => null,
            'started_at' => $startedAt,
            'completed_at' => now(),
        ]);

        return [
            'run_id' => $run->id,
            'started_at' => $startedAt->toIso8601String(),
            'completed_at' => now()->toIso8601String(),
            'checks_passed' => $checksPassed,
            'checks_failed' => $checksFailed,
            'results' => $results,
        ];
    }

    public function runHealthOnly(): array
    {
        return $this->health->run();
    }

    public function runAccountingOnly(): array
    {
        return $this->accounting->run();
    }

    protected function countResults(array $results, int &$passed, int &$failed): void
    {
        foreach ($results as $key => $value) {
            if (! is_array($value)) {
                continue;
            }
            if (isset($value['ok'])) {
                $value['ok'] ? $passed++ : $failed++;
            }
            if (isset($value['passed'])) {
                $passed += (int) $value['passed'];
            }
            if (isset($value['failed'])) {
                $failed += (int) $value['failed'];
            }
            if (isset($value['results']) && is_array($value['results'])) {
                $this->countResults($value['results'], $passed, $failed);
            }
        }
    }
}
