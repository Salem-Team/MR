<?php

namespace App\Services\AiErpBrain;

use App\Models\AiBrainAlert;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Cache;

/**
 * Phase 10 — Smart Alert System.
 * Records alerts in ai_brain_alerts and notifies administrators for critical issues.
 */
class AiErpBrainAlertService
{
    public const CATEGORY_HEALTH = 'health';

    public const CATEGORY_ACCOUNTING = 'accounting';

    public const CATEGORY_MODULE_AUDIT = 'module_audit';

    public const CATEGORY_DATA_INTEGRITY = 'data_integrity';

    public const CATEGORY_EMPLOYEE_ACTIVITY = 'employee_activity';

    public const CATEGORY_PERFORMANCE = 'performance';

    public const CATEGORY_SECURITY = 'security';

    public const SEVERITY_INFO = 'info';

    public const SEVERITY_WARNING = 'warning';

    public const SEVERITY_ERROR = 'error';

    public const SEVERITY_CRITICAL = 'critical';

    /**
     * Record an alert and optionally notify admins for error/critical.
     */
    public function record(
        string $category,
        string $severity,
        string $title,
        ?string $message = null,
        ?array $meta = null,
        ?string $source = null
    ): AiBrainAlert {
        $alert = AiBrainAlert::create([
            'category' => $category,
            'severity' => $severity,
            'title' => $title,
            'message' => $message,
            'meta' => $meta,
            'source' => $source ?? 'AiErpBrain',
        ]);

        if (in_array($severity, [self::SEVERITY_ERROR, self::SEVERITY_CRITICAL], true)) {
            $this->notifyAdmins($alert);
        }

        return $alert;
    }

    /**
     * Notify admin users (superadmin, admin) about the alert.
     */
    protected function notifyAdmins(AiBrainAlert $alert): void
    {
        $users = $this->getAdminUsers();
        $actionUrl = route('ai-erp-brain.index');
        $actionLabel = 'عرض لوحة AI';
        foreach ($users as $user) {
            NotificationService::warning(
                $user,
                '[AI ERP Brain] '.$alert->title,
                $alert->message ?? $alert->title,
                $actionUrl,
                $actionLabel
            );
        }
    }

    /**
     * Users who can see the AI Brain dashboard (superadmin, admin).
     */
    public function getAdminUsers(): \Illuminate\Database\Eloquent\Collection
    {
        $cacheKey = 'ai_brain_admin_users';

        return \Illuminate\Support\Facades\Cache::remember($cacheKey, 300, function () {
            return User::whereNull('deleted_at')
                ->where('status', 'active')
                ->get()
                ->filter(fn (User $u) => $u->hasPermission('settings.ai_brain.view') || $u->isSuperAdmin())
                ->values();
        });
    }

    public static function forgetAdminUsersCache(): void
    {
        Cache::forget('ai_brain_admin_users');
    }

    /**
     * Get unresolved alerts for dashboard.
     */
    public function getUnresolvedAlerts(int $limit = 50): \Illuminate\Database\Eloquent\Collection
    {
        return AiBrainAlert::unresolved()->orderByDesc('created_at')->limit($limit)->get();
    }

    /**
     * Get summary counts by severity for dashboard.
     */
    public function getAlertSummary(): array
    {
        return AiBrainAlert::unresolved()
            ->selectRaw('severity, count(*) as cnt')
            ->groupBy('severity')
            ->pluck('cnt', 'severity')
            ->all();
    }
}
