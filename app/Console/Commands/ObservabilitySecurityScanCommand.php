<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Services\ObservabilityService;
use Illuminate\Console\Command;

/**
 * مراقبة أمنية: كشف محاولات تسجيل دخول فاشلة متعددة وإنشاء تنبيه في Observability.
 */
class ObservabilitySecurityScanCommand extends Command
{
    protected $signature = 'observability:security-scan';

    protected $description = 'Scan for failed login spikes and create observability alerts';

    public function handle(): int
    {
        if (! config('observability.enabled', true) || ! config('observability.alerts_enabled', true)) {
            return self::SUCCESS;
        }

        $windowMinutes = (int) config('observability.failed_login_window_minutes', 15);
        $threshold = (int) config('observability.failed_login_alert_threshold', 5);

        $since = now()->subMinutes($windowMinutes);
        $total = AuditLog::where('model_type', 'auth')
            ->where('action', 'login_failed')
            ->where('created_at', '>=', $since)
            ->count();

        if ($total >= $threshold) {
            ObservabilityService::evaluateAlert(
                'security_failed_logins',
                'warning',
                'محاولات تسجيل دخول فاشلة متعددة',
                "عدد المحاولات الفاشلة خلال آخر {$windowMinutes} دقيقة: {$total} (العتبة: {$threshold})",
                ['count' => $total, 'threshold' => $threshold, 'window_minutes' => $windowMinutes]
            );
            $this->warn("Security alert created: {$total} failed logins in last {$windowMinutes} min.");
        }

        return self::SUCCESS;
    }
}
