<?php

namespace App\Services\AutonomousSystem;

use App\Models\AutonomousSystemConfig;

/**
 * Phase 12 — AI Autonomous System Agent (Orchestrator)
 * Coordinates monitoring, testing, mock data, error detection, repair, optimization,
 * accounting intelligence, security, and insights. Run via artisan or scheduler.
 */
class AutonomousSystemAgent
{
    protected MonitoringEngine $monitor;

    protected ErrorDetectionEngine $errorDetection;

    protected AccountingIntelligenceEngine $accounting;

    protected SecurityMonitorEngine $security;

    protected InsightEngine $insight;

    protected AutoRepairEngine $repair;

    protected PerformanceOptimizationEngine $performance;

    protected TestGeneratorEngine $testRunner;

    protected MockDataEngine $mockData;

    public function __construct(
        MonitoringEngine $monitor,
        ErrorDetectionEngine $errorDetection,
        AccountingIntelligenceEngine $accounting,
        SecurityMonitorEngine $security,
        InsightEngine $insight,
        AutoRepairEngine $repair,
        PerformanceOptimizationEngine $performance,
        TestGeneratorEngine $testRunner,
        MockDataEngine $mockData
    ) {
        $this->monitor = $monitor;
        $this->errorDetection = $errorDetection;
        $this->accounting = $accounting;
        $this->security = $security;
        $this->insight = $insight;
        $this->repair = $repair;
        $this->performance = $performance;
        $this->testRunner = $testRunner;
        $this->mockData = $mockData;
    }

    /**
     * Full cycle: monitor → detect → repair (safe) → optimize → insights.
     */
    public function runFullCycle(bool $runTests = false, bool $generateMockData = false): array
    {
        $results = [
            'monitoring' => [],
            'error_detection' => [],
            'accounting' => [],
            'security' => [],
            'repair' => [],
            'performance' => [],
            'insights' => [],
            'tests' => [],
            'mock_data' => [],
        ];

        $results['monitoring'] = $this->monitor->collect();
        $results['error_detection'] = $this->errorDetection->run();
        $results['accounting'] = $this->accounting->run();
        $results['security'] = $this->security->run();
        $results['repair'] = $this->repair->run();
        $results['performance'] = $this->performance->run();
        $results['insights'] = $this->insight->run();

        if ($runTests) {
            $results['tests'] = $this->testRunner->runSmokeTests();
        }
        if ($generateMockData && ! app()->environment('production')) {
            $results['mock_data'] = $this->mockData->generate(['counts' => ['clients' => 2, 'invoices' => 3]]);
        }

        AutonomousSystemConfig::setValue('last_run_at', now()->toIso8601String(), [
            'results_keys' => array_keys($results),
        ]);

        return $results;
    }

    /**
     * Monitoring-only cycle (lightweight, for frequent scheduler runs).
     */
    public function runMonitorOnly(): array
    {
        return ['monitoring' => $this->monitor->collect()];
    }

    /**
     * Get dashboard data (health, alerts, insights, last run).
     */
    public function getDashboardData(): array
    {
        $health = $this->monitor->getHealthSummary();
        $alerts = \App\Models\AutonomousSystemAlert::open()
            ->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'warning' THEN 2 ELSE 3 END")
            ->limit(20)
            ->get()
            ->toArray();
        $insights = \App\Models\AutonomousSystemInsight::orderByDesc('generated_at')->limit(10)->get()->toArray();
        $lastRun = AutonomousSystemConfig::getValue('last_run_at');
        $repairLogs = \App\Models\AutonomousSystemRepairLog::orderByDesc('created_at')->limit(10)->get()->toArray();
        $recentMetrics = \App\Models\AutonomousSystemMetric::where('measured_at', '>=', now()->subHours(1))
            ->orderByDesc('measured_at')
            ->limit(15)
            ->get()
            ->map(fn ($m) => [
                'category' => $m->category,
                'name' => $m->name,
                'value' => (float) $m->value,
                'measured_at' => $m->measured_at?->toIso8601String(),
            ])
            ->toArray();

        return [
            'health' => $health,
            'alerts' => $alerts,
            'insights' => $insights,
            'last_run_at' => $lastRun,
            'repair_logs' => $repairLogs,
            'recent_metrics' => $recentMetrics,
        ];
    }
}
