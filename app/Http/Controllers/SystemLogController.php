<?php

namespace App\Http\Controllers;

use App\Models\AuthAuditLog;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ClientActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class SystemLogController extends Controller
{
    /**
     * سجل النظام الموحد: نشاط العملاء + سجل المراجعة (مالية، صلاحيات، دخول/خروج، وطلبات ويب POST/PUT/DELETE…).
     * يتطلب صلاحية audit_logs.view.
     */
    public function index(Request $request): InertiaResponse
    {
        Gate::authorize('audit_logs.view');

        $clientId = $request->filled('client_id') ? $request->integer('client_id') : null;
        $tab = $request->get('tab', 'activity');
        $perPage = $this->perPage($request, 20);

        // سجل النشاط (العملاء)
        $activityQuery = ClientActivity::query()
            ->with(['user:id,name', 'client:id,name,company'])
            ->orderByDesc('created_at');

        if ($clientId) {
            $activityQuery->where('client_id', $clientId);
        }

        $activities = $activityQuery->paginate($perPage, ['*'], 'activity_page')
            ->withQueryString();

        $activities->getCollection()->transform(function ($a) {
            return [
                'id' => $a->id,
                'client_id' => $a->client_id,
                'client' => $a->client ? [
                    'id' => $a->client->id,
                    'name' => $a->client->name,
                    'company' => $a->client->company,
                ] : null,
                'action' => $a->action,
                'description' => $a->description,
                'user' => $a->user ? ['id' => $a->user->id, 'name' => $a->user->name] : null,
                'subject_type' => $a->subject_type,
                'subject_id' => $a->subject_id,
                'created_at' => $a->created_at?->toIso8601String(),
            ];
        });

        // سجل المراجعة المالي
        $auditQuery = AuditLog::query()
            ->with('user:id,name,email')
            ->orderByDesc('created_at');

        if ($request->filled('audit_action')) {
            $auditQuery->where('action', $request->audit_action);
        }
        if ($request->filled('audit_model_type')) {
            $auditQuery->where('model_type', 'like', '%'.$request->audit_model_type.'%');
        }

        $auditLogs = $auditQuery->paginate($perPage, ['*'], 'audit_page')
            ->withQueryString();

        $authAuditQuery = AuthAuditLog::query()
            ->with('user:id,name,email')
            ->orderByDesc('created_at');

        if ($request->filled('auth_action')) {
            $authAuditQuery->where('action', (string) $request->get('auth_action'));
        }

        $authAuditLogs = $authAuditQuery->paginate($perPage, ['*'], 'auth_page')
            ->withQueryString();

        $since = now()->subDays(7);
        $securityDashboard = [
            'adaptive_high_7d' => AuthAuditLog::query()->where('created_at', '>=', $since)->where('risk_level', 'high')->count(),
            'adaptive_medium_7d' => AuthAuditLog::query()->where('created_at', '>=', $since)->where('risk_level', 'medium')->count(),
            'replay_7d' => AuthAuditLog::query()->where('created_at', '>=', $since)->where('action', 'refresh_token_replay')->count(),
            'fingerprint_mismatch_7d' => AuthAuditLog::query()->where('created_at', '>=', $since)->where('action', 'fingerprint_mismatch')->count(),
        ];

        $clients = Client::select('id', 'name', 'company', 'sort_order')->registryOrdered()->get();

        return Inertia::render('pages/apps/system-log/Index', [
            'activities' => $activities,
            'auditLogs' => $auditLogs,
            'authAuditLogs' => $authAuditLogs,
            'securityDashboard' => $securityDashboard,
            'clients' => $clients,
            'filters' => [
                'client_id' => $clientId,
                'tab' => $tab,
                'audit_action' => $request->get('audit_action'),
                'audit_model_type' => $request->get('audit_model_type'),
                'auth_action' => $request->get('auth_action'),
            ],
        ]);
    }
}
