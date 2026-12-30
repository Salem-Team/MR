<?php

namespace App\Services\AutonomousSystem;

use App\Models\AuditLog;
use App\Models\AutonomousSystemInsight;
use App\Models\Finance\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Phase 10 — AI Insight Engine
 * Analyzes system data and generates usage patterns, trends, and recommendations.
 */
class InsightEngine
{
    public function run(): array
    {
        $insights = [];

        $insights[] = $this->usagePatternInsight();
        $insights[] = $this->financialTrendInsight();
        $insights[] = $this->activityTrendInsight();

        foreach (array_filter($insights) as $insight) {
            AutonomousSystemInsight::create([
                'type' => $insight['type'],
                'module' => $insight['module'] ?? null,
                'title' => $insight['title'],
                'summary' => $insight['summary'] ?? null,
                'data' => $insight['data'] ?? null,
                'priority' => $insight['priority'] ?? 'normal',
                'generated_at' => now(),
            ]);
        }

        return $insights;
    }

    protected function usagePatternInsight(): ?array
    {
        try {
            $loginsLast24h = AuditLog::where('model_type', 'auth')
                ->where('action', 'login')
                ->where('created_at', '>=', now()->subDay())
                ->count();
            $usersTotal = User::count();
            $activeRatio = $usersTotal > 0 ? round(($loginsLast24h / $usersTotal) * 100, 1) : 0;

            return [
                'type' => 'usage_pattern',
                'module' => 'auth',
                'title' => 'نشاط تسجيل الدخول (24 ساعة)',
                'summary' => "تسجيلات دخول: {$loginsLast24h}، إجمالي المستخدمين: {$usersTotal}، نسبة النشاط تقريباً: {$activeRatio}%",
                'data' => ['logins_24h' => $loginsLast24h, 'users_total' => $usersTotal, 'active_ratio' => $activeRatio],
                'priority' => 'normal',
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function financialTrendInsight(): ?array
    {
        try {
            $invoicesCount = Invoice::count();
            $totalRevenue = (float) Invoice::sum(DB::raw('total * exchange_rate'));
            $unpaid = (float) Invoice::whereNotIn('status', ['paid', 'cancelled'])->sum(DB::raw('total * exchange_rate'));

            return [
                'type' => 'trend',
                'module' => 'finance',
                'title' => 'ملخص الفواتير',
                'summary' => "عدد الفواتير: {$invoicesCount}، إجمالي الإيرادات: ".number_format($totalRevenue, 2).'، مبلغ غير مسدد: '.number_format($unpaid, 2),
                'data' => ['invoices_count' => $invoicesCount, 'total_revenue' => $totalRevenue, 'unpaid_total' => $unpaid],
                'priority' => $unpaid > $totalRevenue * 0.5 ? 'high' : 'normal',
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function activityTrendInsight(): ?array
    {
        try {
            $actionsLast24h = AuditLog::where('created_at', '>=', now()->subDay())->count();

            return [
                'type' => 'trend',
                'module' => 'audit',
                'title' => 'نشاط النظام (24 ساعة)',
                'summary' => "عدد الأحداث المسجلة: {$actionsLast24h}",
                'data' => ['audit_events_24h' => $actionsLast24h],
                'priority' => 'low',
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }
}
