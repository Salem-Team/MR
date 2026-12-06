<?php

namespace App\Http\Controllers;

use App\Models\ObservabilityErrorLog;
use App\Models\ObservabilitySystemAlert;
use App\Services\ObservabilityService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class ObservabilityController extends Controller
{
    private function observabilityTablesExist(): bool
    {
        return Schema::hasTable('observability_error_logs')
            && Schema::hasTable('observability_system_alerts');
    }

    /**
     * @param  array<string, mixed>  $queryParams
     */
    private function emptyPaginator(Request $request, int $perPage = 20, array $queryParams = []): LengthAwarePaginator
    {
        $page = max(1, (int) $request->input('page', 1));
        $paginator = new LengthAwarePaginator([], 0, $perPage, $page, [
            'path' => $request->url(),
            'pageName' => 'page',
        ]);
        $paginator->appends(array_merge($request->query(), $queryParams));

        return $paginator;
    }

    /**
     * System observability dashboard: errors, alerts, metrics summary.
     */
    public function dashboard(Request $request): Response
    {
        $data = ObservabilityService::getDashboardData();
        $data['metrics'] = [
            'memory_bytes' => memory_get_usage(true),
            'memory_peak_bytes' => memory_get_peak_usage(true),
        ];

        return Inertia::render('pages/apps/observability/Dashboard', $data);
    }

    /**
     * Central error log with filtering.
     */
    public function errors(Request $request): Response
    {
        if (! $this->observabilityTablesExist()) {
            return Inertia::render('pages/apps/observability/Errors', [
                'errors' => $this->emptyPaginator($request),
                'filters' => $request->only(['severity', 'resolved', 'from', 'to']),
            ]);
        }

        $query = ObservabilityErrorLog::with(['user:id,name,email'])
            ->orderByDesc('created_at');

        if ($request->filled('severity')) {
            $query->where('severity', $request->severity);
        }
        if ($request->filled('resolved')) {
            $query->where('resolved', $request->boolean('resolved'));
        }
        if ($request->filled('from')) {
            $query->where('created_at', '>=', $request->from);
        }
        if ($request->filled('to')) {
            $query->where('created_at', '<=', $request->to.' 23:59:59');
        }

        $errors = $query->paginate(20)->withQueryString();

        return Inertia::render('pages/apps/observability/Errors', [
            'errors' => $errors,
            'filters' => $request->only(['severity', 'resolved', 'from', 'to']),
        ]);
    }

    public function showError(ObservabilityErrorLog $error): Response
    {
        $error->load(['user:id,name,email', 'resolvedByUser:id,name,email']);

        return Inertia::render('pages/apps/observability/ErrorShow', ['error' => $error]);
    }

    public function resolveError(Request $request, ObservabilityErrorLog $error): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('audit_logs.view');

        if ($error->resolved) {
            return redirect()->route('observability.errors')->with('info', 'الخطأ مسجّل كمحلول مسبقاً.');
        }

        $error->update([
            'resolved' => true,
            'resolved_at' => now(),
            'resolved_by' => auth()->id(),
        ]);

        return redirect()->route('observability.errors')->with('success', 'تم حل الخطأ.');
    }

    /**
     * System alerts list and acknowledge.
     */
    public function alerts(Request $request): Response
    {
        if (! $this->observabilityTablesExist()) {
            return Inertia::render('pages/apps/observability/Alerts', [
                'alerts' => $this->emptyPaginator($request),
                'filters' => $request->only(['acknowledged']),
            ]);
        }

        $query = ObservabilitySystemAlert::orderByDesc('created_at');
        if ($request->filled('acknowledged')) {
            $query->where('acknowledged', $request->boolean('acknowledged'));
        }
        $alerts = $query->paginate(20)->withQueryString();

        return Inertia::render('pages/apps/observability/Alerts', [
            'alerts' => $alerts,
            'filters' => $request->only(['acknowledged']),
        ]);
    }

    public function acknowledgeAlert(Request $request, ObservabilitySystemAlert $alert): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('audit_logs.view');

        if ($alert->acknowledged) {
            return redirect()->back()->with('info', 'التنبيه مقرّ مسبقاً.');
        }

        $alert->update([
            'acknowledged' => true,
            'acknowledged_at' => now(),
            'acknowledged_by' => auth()->id(),
        ]);

        return redirect()->back()->with('success', 'تم إقرار التنبيه.');
    }

    /**
     * API for dashboard widgets (real-time refresh).
     */
    public function apiDashboard(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->authorize('audit_logs.view');

        $data = ObservabilityService::getDashboardData();
        $data['metrics'] = [
            'memory_bytes' => memory_get_usage(true),
            'memory_peak_bytes' => memory_get_peak_usage(true),
        ];

        return response()->json($data);
    }
}
