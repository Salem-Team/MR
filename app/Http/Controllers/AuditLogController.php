<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class AuditLogController extends Controller
{
    /**
     * Display a paginated list of audit logs (read-only).
     * Requires audit_logs.view permission.
     */
    public function index(Request $request)
    {
        try {
            if (! \Illuminate\Support\Facades\Gate::has('audit_logs.view')) {
                abort(403, 'صلاحية سجل التدقيق غير متوفرة.');
            }
            Gate::authorize('audit_logs.view');
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('AuditLog index auth/check failed', ['error' => $e->getMessage()]);
            abort(403, 'غير مصرح.');
        }

        try {
            $query = AuditLog::query()
                ->with('user:id,name,email')
                ->orderByDesc('created_at');

            if ($request->filled('action')) {
                $query->where('action', $request->action);
            }
            if ($request->filled('model_type')) {
                $query->where('model_type', 'like', '%'.$request->model_type.'%');
            }
            if ($request->filled('user_id')) {
                $query->where('user_id', $request->user_id);
            }

            $logs = $query->paginate($this->perPage($request, 20))
                ->withQueryString();

            return Inertia::render('pages/apps/audit-logs/Index', [
                'logs' => $logs,
                'filters' => $request->only(['action', 'model_type', 'user_id']),
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('AuditLog index query failed', ['error' => $e->getMessage()]);

            return Inertia::render('pages/apps/audit-logs/Index', [
                'logs' => new \Illuminate\Pagination\LengthAwarePaginator([], 0, 20),
                'filters' => $request->only(['action', 'model_type', 'user_id']),
            ]);
        }
    }
}
