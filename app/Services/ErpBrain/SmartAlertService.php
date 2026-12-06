<?php

namespace App\Services\ErpBrain;

use App\Models\ErpBrainAlert;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Log;

/**
 * Phase 10 — Smart Alert System.
 * Records alerts in erp_brain_alerts and notifies administrators.
 */
class SmartAlertService
{
    public const CATEGORY_SYSTEM = 'system';

    public const CATEGORY_FINANCIAL = 'financial';

    public const CATEGORY_PERFORMANCE = 'performance';

    public const CATEGORY_SECURITY = 'security';

    public const CATEGORY_DATA_INTEGRITY = 'data_integrity';

    public const CATEGORY_MODULE = 'module';

    public const CATEGORY_UI = 'ui';

    public const SEVERITY_INFO = 'info';

    public const SEVERITY_WARNING = 'warning';

    public const SEVERITY_ERROR = 'error';

    public const SEVERITY_CRITICAL = 'critical';

    public function raise(
        string $severity,
        string $category,
        string $title,
        ?string $message = null,
        ?string $source = null,
        ?array $context = null,
        ?string $actionUrl = null
    ): ErpBrainAlert {
        $alert = ErpBrainAlert::create([
            'severity' => $severity,
            'category' => $category,
            'title' => $title,
            'message' => $message,
            'source' => $source,
            'context' => $context,
            'action_url' => $actionUrl,
        ]);

        $this->notifyAdmins($alert);

        return $alert;
    }

    public function notifyAdmins(ErpBrainAlert $alert): void
    {
        try {
            $admins = $this->getAdminUsersForAlerts();
            foreach ($admins as $user) {
                if (! $user instanceof User) {
                    continue;
                }
                $type = $this->notificationTypeForSeverity($alert->severity);
                NotificationService::notify(
                    $user,
                    $type,
                    'AI ERP Brain: '.$alert->title,
                    $alert->message ?? $alert->title,
                    $alert->action_url ?: (function () {
                        try {
                            return route('ai-erp-brain.index');
                        } catch (\Throwable $e) {
                            return url('/ai-erp-brain');
                        }
                    })(),
                    'عرض لوحة الذكاء',
                    ['alert_id' => $alert->id, 'category' => $alert->category]
                );
            }
        } catch (\Throwable $e) {
            Log::warning('ErpBrain: failed to notify admins', ['alert_id' => $alert->id, 'error' => $e->getMessage()]);
        }
    }

    protected function getAdminUsersForAlerts(): \Illuminate\Support\Collection
    {
        return User::query()
            ->whereNull('deleted_at')
            ->where('status', 'active')
            ->get()
            ->filter(fn (User $u) => $u->hasPermission('settings.ai_brain.view') || $u->isSuperAdmin());
    }

    protected function notificationTypeForSeverity(string $severity): string
    {
        return match ($severity) {
            self::SEVERITY_CRITICAL, self::SEVERITY_ERROR => 'error',
            self::SEVERITY_WARNING => 'warning',
            default => 'info',
        };
    }

    public function resolve(int $alertId, ?int $userId = null): bool
    {
        $alert = ErpBrainAlert::find($alertId);
        if (! $alert) {
            return false;
        }
        $alert->update([
            'resolved' => true,
            'resolved_at' => now(),
            'resolved_by' => $userId ?? auth()->id(),
        ]);

        return true;
    }
}
