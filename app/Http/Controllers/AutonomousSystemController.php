<?php

namespace App\Http\Controllers;

use App\Models\ObservabilityErrorLog;
use App\Services\AutonomousSystem\AutonomousSystemAgent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Phase 11 — Autonomous System Dashboard
 * System health, performance metrics, error summaries, financial insights, AI recommendations.
 */
class AutonomousSystemController extends Controller
{
    public function __construct(
        protected AutonomousSystemAgent $agent
    ) {}

    /**
     * Dashboard: health, alerts, insights, repair logs, last run.
     */
    public function index(Request $request)
    {
        Gate::authorize('settings.ai_brain.view');

        $data = $this->agent->getDashboardData();

        return Inertia::render('pages/apps/autonomous-system/Index', [
            'health' => $data['health'],
            'alerts' => $data['alerts'],
            'insights' => $data['insights'],
            'lastRunAt' => $data['last_run_at'],
            'repairLogs' => $data['repair_logs'],
            'recentMetrics' => $data['recent_metrics'] ?? [],
        ]);
    }

    /**
     * Run full cycle now (manual trigger).
     */
    public function runNow(Request $request)
    {
        Gate::authorize('settings.ai_brain.view');

        $runTests = $request->boolean('run_tests', false);
        $generateMockData = $request->boolean('mock_data', false) && ! app()->environment('production');

        $results = $this->agent->runFullCycle($runTests, $generateMockData);

        // إعادة توجيه بنفس الـ host (تجنب CORS: localhost ↔ 127.0.0.1)
        $redirectUrl = $request->getSchemeAndHttpHost().'/autonomous-system';

        return redirect()->to($redirectUrl)->with('success', 'تم تشغيل الوكيل. المراقبة والكشف والإصلاح والتوصيات تم تنفيذها.');
    }

    /**
     * Resolve an autonomous system alert.
     */
    public function resolveAlert(Request $request, int $alert)
    {
        Gate::authorize('settings.ai_brain.view');

        $alertModel = \App\Models\AutonomousSystemAlert::findOrFail($alert);
        $alertModel->update([
            'status' => 'resolved',
            'resolved_at' => now(),
            'resolved_by' => $request->user()->id,
        ]);

        return redirect()->back()->with('success', 'تم حل التنبيه.');
    }

    /**
     * Report frontend (console) errors for monitoring — any authenticated user.
     */
    public function reportFrontendError(Request $request)
    {
        $validated = $request->validateForm([
            'message' => 'required|string|max:1000',
            'source' => 'nullable|string|max:500',
            'line' => 'nullable|integer',
            'col' => 'nullable|integer',
            'stack' => 'nullable|string|max:2000',
        ]);

        $message = (string) ($validated['message'] ?? '');
        $stack = (string) ($validated['stack'] ?? '');
        $fullText = mb_strtolower($message.' '.$stack);

        // ضوضاء معروفة (عملاء قدامى/كاش): إشارات داخلية متوقعة ومهلات شبكة وتحذيرات متصفح — لا تدخل سجل الأخطاء.
        $noisePatterns = [
            'offline_queued',
            'timeout exceeded',
            'resizeobserver',
            'script error',
            'loading chunk',
            'dynamically imported module',
            'importing a module script failed',
        ];
        $trimmedMessage = mb_strtolower(trim($message));
        $isKnownNoise = in_array($trimmedMessage, ['', 'undefined', 'null', '[object object]', 'unhandledrejection: undefined'], true);
        if (! $isKnownNoise) {
            foreach ($noisePatterns as $pattern) {
                if (str_contains($fullText, $pattern)) {
                    $isKnownNoise = true;
                    break;
                }
            }
        }
        if (! $isKnownNoise && preg_match('/timeout of \d+ms/i', $fullText)) {
            $isKnownNoise = true;
        }
        if ($isKnownNoise) {
            return response()->json(['ok' => true, 'ignored' => true], 202);
        }

        $isSelfReportNoise = str_contains($fullText, 'network error')
            && str_contains($fullText, 'axios')
            && (str_contains($fullText, 'report-frontend-error') || str_contains($request->path(), 'report-frontend-error'));

        // Self-healing guard: ignore noisy recursive reporter failures.
        if ($isSelfReportNoise) {
            // Auto-resolve same unresolved noise entries so "Errors" page stays actionable.
            if (config('observability.enabled', true) && class_exists(ObservabilityErrorLog::class)) {
                try {
                    ObservabilityErrorLog::query()
                        ->where('error_type', 'FrontendError')
                        ->where('resolved', false)
                        ->where(function ($q) {
                            $q->where('message', 'like', '%UnhandledRejection: Network Error%')
                                ->orWhere('route', 'autonomous-system/report-frontend-error');
                        })
                        ->update([
                            'resolved' => true,
                            'resolved_at' => now(),
                            'resolved_by' => $request->user()?->id,
                        ]);
                } catch (\Throwable) {
                    // Never fail reporter path.
                }
            }

            return response()->json(['ok' => true, 'ignored' => true], 202);
        }

        \App\Models\AutonomousSystemMetric::create([
            'category' => 'frontend_errors',
            'name' => 'console_error',
            'value' => 1,
            'meta' => [
                'message' => $message,
                'source' => $validated['source'] ?? null,
                'line' => $validated['line'] ?? null,
                'col' => $validated['col'] ?? null,
                'stack' => isset($validated['stack']) ? substr($stack, 0, 2000) : null,
                'url' => $request->fullUrl(),
                'user_id' => $request->user()?->id,
            ],
            'measured_at' => now(),
        ]);

        if (config('observability.enabled', true) && class_exists(\App\Services\ObservabilityService::class)) {
            \App\Services\ObservabilityService::recordError(
                'FrontendError',
                $message,
                'error',
                $stack ?: null,
                [
                    'source' => $validated['source'] ?? null,
                    'line' => $validated['line'] ?? null,
                    'col' => $validated['col'] ?? null,
                    'url' => $request->fullUrl(),
                ]
            );
        }

        return response()->json(['ok' => true], 201);
    }

    /**
     * Sync client-side error logs (Phase 6 — when connectivity returns).
     */
    public function syncClientLogs(Request $request)
    {
        $validated = $request->validateForm([
            'logs' => 'required|array',
            'logs.*.type' => 'required|string|max:100',
            'logs.*.message' => 'required|string|max:2000',
            'logs.*.timestamp' => 'nullable|numeric',
            'logs.*.userActionContext' => 'nullable|string|max:500',
            'logs.*.networkState' => 'nullable|string|max:50',
        ]);

        foreach ($validated['logs'] as $entry) {
            \App\Models\AutonomousSystemMetric::create([
                'category' => 'client_logs',
                'name' => $entry['type'],
                'value' => 1,
                'meta' => [
                    'message' => $entry['message'],
                    'timestamp' => $entry['timestamp'] ?? null,
                    'userActionContext' => $entry['userActionContext'] ?? null,
                    'networkState' => $entry['networkState'] ?? null,
                    'url' => $request->fullUrl(),
                    'user_id' => $request->user()?->id,
                ],
                'measured_at' => now(),
            ]);
        }

        return response()->json(['ok' => true, 'count' => count($validated['logs'])], 201);
    }
}
