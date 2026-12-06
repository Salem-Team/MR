<?php

namespace App\Services\AiErpBrain;

use Illuminate\Support\Facades\Log;

/**
 * Global AI ERP Brain — Orchestrator.
 * Runs all phases (health, module audit, accounting, employee activity, data integrity),
 * records alerts, and returns a summary for the dashboard.
 */
class AiErpBrainService
{
    protected ProjectIntelligenceService $intelligence;

    protected SystemHealthService $health;

    protected ModuleAuditService $moduleAudit;

    protected AccountingIntelligenceService $accounting;

    protected EmployeeActivityService $employeeActivity;

    protected DataIntegrityService $dataIntegrity;

    protected AiErpBrainAlertService $alerts;

    public function __construct(
        ProjectIntelligenceService $intelligence,
        SystemHealthService $health,
        ModuleAuditService $moduleAudit,
        AccountingIntelligenceService $accounting,
        EmployeeActivityService $employeeActivity,
        DataIntegrityService $dataIntegrity,
        AiErpBrainAlertService $alerts
    ) {
        $this->intelligence = $intelligence;
        $this->health = $health;
        $this->moduleAudit = $moduleAudit;
        $this->accounting = $accounting;
        $this->employeeActivity = $employeeActivity;
        $this->dataIntegrity = $dataIntegrity;
        $this->alerts = $alerts;
    }

    /**
     * Run full brain cycle: all checks and record alerts.
     */
    public function run(): array
    {
        $summary = [
            'health' => [],
            'module_audit' => [],
            'accounting' => [],
            'employee_activity' => [],
            'data_integrity' => [],
            'alerts_created' => 0,
            'ran_at' => now()->toIso8601String(),
        ];

        try {
            $healthResults = $this->health->run();
            $summary['health'] = $healthResults;
            $this->recordHealthAlerts($healthResults);

            $moduleResult = $this->moduleAudit->run();
            $summary['module_audit'] = $moduleResult;
            if (! empty($moduleResult['issues'])) {
                foreach ($moduleResult['issues'] as $issue) {
                    $this->alerts->record(
                        AiErpBrainAlertService::CATEGORY_MODULE_AUDIT,
                        AiErpBrainAlertService::SEVERITY_WARNING,
                        'Module audit: '.($issue['module'] ?? 'unknown'),
                        $issue['message'] ?? '',
                        $issue,
                        ModuleAuditService::class
                    );
                    $summary['alerts_created']++;
                }
            }

            $accountingResult = $this->accounting->run();
            $summary['accounting'] = $accountingResult;
            if (! empty($accountingResult['findings'])) {
                foreach ($accountingResult['findings'] as $f) {
                    $this->alerts->record(
                        AiErpBrainAlertService::CATEGORY_ACCOUNTING,
                        AiErpBrainAlertService::SEVERITY_ERROR,
                        'Accounting: '.($f['type'] ?? 'finding'),
                        $f['message'] ?? '',
                        $f,
                        AccountingIntelligenceService::class
                    );
                    $summary['alerts_created']++;
                }
            }

            $employeeResult = $this->employeeActivity->run();
            $summary['employee_activity'] = $employeeResult;
            foreach ($employeeResult['findings'] ?? [] as $f) {
                if (($f['type'] ?? '') === 'large_expense' || ($f['type'] ?? '') === 'large_custody') {
                    $this->alerts->record(
                        AiErpBrainAlertService::CATEGORY_EMPLOYEE_ACTIVITY,
                        $f['severity'] ?? AiErpBrainAlertService::SEVERITY_INFO,
                        $f['message'] ?? 'Large amount detected',
                        null,
                        $f['meta'] ?? null,
                        EmployeeActivityService::class
                    );
                    $summary['alerts_created']++;
                }
            }

            $integrityResult = $this->dataIntegrity->run();
            $summary['data_integrity'] = $integrityResult;
            if (! empty($integrityResult['findings'])) {
                foreach ($integrityResult['findings'] as $f) {
                    $this->alerts->record(
                        AiErpBrainAlertService::CATEGORY_DATA_INTEGRITY,
                        AiErpBrainAlertService::SEVERITY_ERROR,
                        'Data integrity: '.($f['type'] ?? 'issue'),
                        $f['message'] ?? '',
                        $f,
                        DataIntegrityService::class
                    );
                    $summary['alerts_created']++;
                }
            }
        } catch (\Throwable $e) {
            Log::error('AI ERP Brain run failed', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            $this->alerts->record(
                AiErpBrainAlertService::CATEGORY_HEALTH,
                AiErpBrainAlertService::SEVERITY_CRITICAL,
                'AI ERP Brain execution failed',
                $e->getMessage(),
                ['exception' => get_class($e)],
                self::class
            );
            $summary['error'] = $e->getMessage();
        }

        return $summary;
    }

    protected function recordHealthAlerts(array $health): void
    {
        if (! empty($health['database']['error'])) {
            $this->alerts->record(
                AiErpBrainAlertService::CATEGORY_HEALTH,
                AiErpBrainAlertService::SEVERITY_CRITICAL,
                'Database health check failed',
                $health['database']['error'],
                $health['database'],
                SystemHealthService::class
            );
        }
        if (! empty($health['cache']['error'])) {
            $this->alerts->record(
                AiErpBrainAlertService::CATEGORY_HEALTH,
                AiErpBrainAlertService::SEVERITY_WARNING,
                'Cache health check failed',
                $health['cache']['error'],
                $health['cache'],
                SystemHealthService::class
            );
        }
        if (! empty($health['storage']['error'])) {
            $this->alerts->record(
                AiErpBrainAlertService::CATEGORY_HEALTH,
                AiErpBrainAlertService::SEVERITY_WARNING,
                'Storage not writable',
                $health['storage']['error'],
                $health['storage'],
                SystemHealthService::class
            );
        }
    }

    /**
     * Get dashboard payload: intelligence model, last run summary, alerts, recommendations.
     */
    public function getDashboardData(): array
    {
        $model = $this->intelligence->getModel();
        $alertSummary = $this->alerts->getAlertSummary();
        $unresolved = $this->alerts->getUnresolvedAlerts(30);
        $lastRun = \Illuminate\Support\Facades\Cache::get('ai_erp_brain_last_summary');
        $recommendations = $this->buildRecommendations($alertSummary, $lastRun);

        return [
            'project_intelligence' => $model,
            'alert_summary' => $alertSummary,
            'unresolved_alerts' => $unresolved,
            'last_run' => $lastRun,
            'recommendations' => $recommendations,
        ];
    }

    protected function buildRecommendations(array $alertSummary, ?array $lastRun): array
    {
        $recs = [];
        if (($alertSummary['error'] ?? 0) > 0 || ($alertSummary['critical'] ?? 0) > 0) {
            $recs[] = ['type' => 'urgent', 'text' => 'عرض التنبيهات ذات الأولوية وإصلاحها من لوحة AI.'];
        }
        if (($alertSummary['warning'] ?? 0) > 0) {
            $recs[] = ['type' => 'warning', 'text' => 'مراجعة التحذيرات في قائمة التنبيهات.'];
        }
        if (empty($alertSummary) && ($lastRun['alerts_created'] ?? 0) === 0) {
            $recs[] = ['type' => 'ok', 'text' => 'لا توجد مشاكل مكتشفة. استمر في تشغيل الفحص الدوري.'];
        }

        return $recs;
    }
}
