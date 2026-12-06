<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Finance\AICfoService;
use App\Services\NotificationService;
use Illuminate\Console\Command;

/**
 * Phase 6 — Smart Alerts: evaluate AI CFO alerts and notify finance users.
 * Schedule daily: php artisan schedule:run (e.g. ai-cfo:alerts every day at 8:00).
 */
class AICfoAlertsCommand extends Command
{
    protected $signature = 'ai-cfo:alerts
                            {--notify : Send database notifications to users with finance.dashboard.view}';

    protected $description = 'Evaluate AI CFO alerts and optionally notify finance users';

    public function handle(AICfoService $aiCfoService): int
    {
        $alerts = $aiCfoService->evaluateAlerts();

        if (empty($alerts)) {
            $this->info('No AI CFO alerts to report.');

            return self::SUCCESS;
        }

        $this->info('AI CFO alerts: '.count($alerts));
        foreach ($alerts as $a) {
            $this->line("  [{$a['severity']}] {$a['title']}: {$a['message']}");
        }

        if ($this->option('notify')) {
            $users = User::query()
                ->whereIn('role', ['superadmin', 'admin'])
                ->get();
            $notified = 0;
            foreach ($users as $user) {
                if (! in_array('finance.dashboard.view', $user->getPermissionSlugs(), true)) {
                    continue;
                }
                $title = 'تنبيهات الذكاء المالي — AI CFO';
                $message = count($alerts) === 1
                    ? $alerts[0]['title'].': '.$alerts[0]['message']
                    : 'يوجد '.count($alerts).' تنبيهات. راجع لوحة AI CFO.';
                $actionUrl = route('finance.ai-cfo.index');
                $actionLabel = 'لوحة AI CFO';
                NotificationService::warning($user, $title, $message, $actionUrl, $actionLabel);
                $notified++;
            }
            $this->info("Notified {$notified} user(s).");
        }

        return self::SUCCESS;
    }
}
