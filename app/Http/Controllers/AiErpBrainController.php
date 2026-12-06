<?php

namespace App\Http\Controllers;

use App\Models\AiBrainAlert;
use App\Services\AiErpBrain\AiErpBrainAlertService;
use App\Services\AiErpBrain\AiErpBrainService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Phase 11 — AI Admin Dashboard.
 * Displays system health, financial insights, performance metrics, error summaries, AI recommendations.
 */
class AiErpBrainController extends Controller
{
    public function __construct(
        protected AiErpBrainService $brain,
        protected AiErpBrainAlertService $alerts
    ) {}

    /**
     * Dashboard: system health, alerts, recommendations.
     */
    public function index(Request $request)
    {
        Gate::authorize('settings.ai_brain.view');

        $data = $this->brain->getDashboardData();

        return Inertia::render('pages/apps/ai-erp-brain/Index', [
            'projectIntelligence' => $data['project_intelligence'],
            'alertSummary' => $data['alert_summary'],
            'unresolvedAlerts' => $data['unresolved_alerts'],
            'lastRun' => $data['last_run'],
            'recommendations' => $data['recommendations'],
        ]);
    }

    /**
     * Run the brain now (manual trigger) and redirect back with summary.
     */
    public function runNow(Request $request)
    {
        Gate::authorize('settings.ai_brain.view');
        $summary = $this->brain->run();
        \Illuminate\Support\Facades\Cache::put('ai_erp_brain_last_summary', $summary, now()->addMinutes(15));

        return redirect()->route('ai-erp-brain.index')->with('success', 'تم تشغيل الفحص. عدد التنبيهات الجديدة: '.($summary['alerts_created'] ?? 0));
    }

    /**
     * Resolve an alert (mark as resolved).
     */
    public function resolve(Request $request, AiBrainAlert $alert)
    {
        Gate::authorize('settings.ai_brain.view');
        $alert->update([
            'resolved_at' => now(),
            'resolved_by' => $request->user()->id,
        ]);

        return redirect()->back()->with('success', 'تم حل التنبيه.');
    }

    /**
     * List all alerts (paginated) for a dedicated alerts page.
     */
    public function alerts(Request $request)
    {
        Gate::authorize('settings.ai_brain.view');
        $query = AiBrainAlert::query()->with('resolver:id,name')->orderByDesc('created_at');
        if ($request->filled('category')) {
            $query->byCategory($request->category);
        }
        if ($request->filled('severity')) {
            $query->bySeverity($request->severity);
        }
        if ($request->boolean('unresolved_only')) {
            $query->unresolved();
        }
        $alerts = $query->paginate($this->perPage($request, 25))->withQueryString();

        return Inertia::render('pages/apps/ai-erp-brain/Alerts', [
            'alerts' => $alerts,
            'filters' => $request->only(['category', 'severity', 'unresolved_only']),
        ]);
    }
}
