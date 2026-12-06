<?php

namespace App\Services\AutonomousSystem;

use App\Models\AuditLog;
use App\Models\AutonomousSystemAlert;

/**
 * Phase 9 — Security Monitor
 * Detects unauthorized access attempts, permission bypass attempts, suspicious API usage.
 */
class SecurityMonitorEngine
{
    public function run(): array
    {
        $findings = [];

        $findings = array_merge($findings, $this->detectFailedLogins());
        $findings = array_merge($findings, $this->detectAccessDeniedSpikes());

        foreach ($findings as $f) {
            $this->createAlert($f);
        }

        return $findings;
    }

    protected function detectFailedLogins(): array
    {
        $findings = [];
        $threshold = 10;
        $since = now()->subHours(1);

        $count = AuditLog::where('model_type', 'auth')
            ->where('action', 'login_failed')
            ->where('created_at', '>=', $since)
            ->count();

        if ($count >= $threshold) {
            $findings[] = [
                'severity' => 'warning',
                'category' => 'security',
                'title' => 'محاولات تسجيل دخول فاشلة متعددة',
                'description' => "عدد محاولات تسجيل الدخول الفاشلة خلال الساعة الماضية: {$count}",
                'context' => ['count' => $count, 'threshold' => $threshold],
            ];
        }

        return $findings;
    }

    protected function detectAccessDeniedSpikes(): array
    {
        $findings = [];
        $since = now()->subHours(1);

        $count = AuditLog::where('action', 'like', '%denied%')
            ->orWhere('action', 'access_denied')
            ->where('created_at', '>=', $since)
            ->count();

        if ($count >= 20) {
            $findings[] = [
                'severity' => 'info',
                'category' => 'security',
                'title' => 'ارتفاع في طلبات الوصول المرفوض',
                'description' => "عدد أحداث الوصول المرفوض خلال الساعة الماضية: {$count}",
                'context' => ['count' => $count],
            ];
        }

        return $findings;
    }

    protected function createAlert(array $issue): void
    {
        $exists = AutonomousSystemAlert::open()
            ->where('category', $issue['category'])
            ->where('title', $issue['title'])
            ->exists();
        if (! $exists) {
            AutonomousSystemAlert::create([
                'severity' => $issue['severity'] ?? 'info',
                'category' => $issue['category'],
                'title' => $issue['title'],
                'description' => $issue['description'] ?? null,
                'context' => $issue['context'] ?? null,
                'status' => 'open',
            ]);
        }
    }
}
