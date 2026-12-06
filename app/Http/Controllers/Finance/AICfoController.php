<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Services\Finance\AICfoService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class AICfoController extends Controller
{
    public function __construct(
        protected AICfoService $aiCfoService
    ) {}

    /**
     * Phase 7 — AI Financial Dashboard.
     */
    public function index(Request $request): InertiaResponse
    {
        $bypassCache = $request->boolean('refresh');
        $data = $this->aiCfoService->getDashboardData($bypassCache);

        return Inertia::render('Finance/AICfoDashboard', [
            'dashboard' => $data,
        ]);
    }

    /**
     * Alerts only (e.g. for navbar or widget).
     */
    public function alerts(): InertiaResponse
    {
        $alerts = $this->aiCfoService->evaluateAlerts();

        return Inertia::render('Finance/AICfoAlerts', [
            'alerts' => $alerts,
        ]);
    }

    /**
     * Phase 8 — Export AI CFO report (Excel or PDF).
     */
    public function export(Request $request): BinaryFileResponse|Response
    {
        $format = $request->get('format', 'xlsx');
        $analysis = $this->aiCfoService->getRealTimeAnalysis();
        $pl = $this->aiCfoService->getProfitLossAnalysis(
            now()->subMonths(11)->startOfMonth(),
            now()
        );
        $predictions = $this->aiCfoService->getPredictions(6);
        $audit = $this->aiCfoService->runAudit();

        if (strtolower($format) === 'xlsx') {
            return \Maatwebsite\Excel\Facades\Excel::download(
                new \App\Exports\AICfoReportExport([
                    'analysis' => $analysis,
                    'profit_loss' => $pl,
                    'predictions' => $predictions,
                    'audit' => $audit,
                ]),
                branding()->exportFilename('ai_cfo_financial_report_'.now()->format('Y-m-d'), 'xlsx')
            );
        }

        // PDF — الشعار واسم المكتب يُضافان تلقائياً عبر generatePdf()
        return \App\Support\Pdf\PdfExportHelper::generatePdf('reports.ai-cfo-report-pdf', [
            'analysis' => $analysis,
            'profit_loss' => $pl,
            'predictions' => $predictions,
            'audit' => $audit,
            'generated_at' => now()->format('Y-m-d H:i'),
        ])->download(
            branding()->exportFilename('ai_cfo_financial_report_'.now()->format('Y-m-d'), 'pdf')
        );
    }

    /**
     * Clear dashboard cache (e.g. after data import).
     */
    public function clearCache(): Response
    {
        $this->aiCfoService->clearDashboardCache();

        return response()->noContent();
    }
}
