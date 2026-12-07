<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AuditLogController extends Controller
{
    /**
     * Legacy audit log UI — redirect to system log (read-only observability).
     * Requires audit_logs.view permission.
     */
    public function index(Request $request): RedirectResponse
    {
        try {
            if (! Gate::has('audit_logs.view')) {
                abort(403, 'صلاحية سجل التدقيق غير متوفرة.');
            }
            Gate::authorize('audit_logs.view');
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('AuditLog index auth/check failed', ['error' => $e->getMessage()]);
            abort(403, 'غير مصرح.');
        }

        return redirect()->route('system-log.index', $request->query());
    }
}